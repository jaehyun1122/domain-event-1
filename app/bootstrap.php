<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

defined('domain_APP') || define('domain_APP', true);

final class ApiProblem extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}

function config(?string $key = null): mixed
{
    static $values = null;

    if ($values === null) {
        $path = getenv('domain_CONFIG') ?: dirname(__DIR__) . '/config.php';
        if (!is_file($path)) {
            throw new RuntimeException('config.php 파일이 없습니다. config.example.php를 복사해 설정하세요.');
        }

        $loaded = require $path;
        if (!is_array($loaded)) {
            throw new RuntimeException('설정 파일은 배열을 반환해야 합니다.');
        }

        $values = $loaded;
        date_default_timezone_set((string) ($values['timezone'] ?? 'Asia/Seoul'));
    }

    if ($key === null) {
        return $values;
    }

    $value = $values;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            throw new RuntimeException("필수 설정이 없습니다: {$key}");
        }
        $value = $value[$segment];
    }

    return $value;
}

function app_base_path(): string
{
    $configured = config()['base_path'] ?? null;
    if (is_string($configured) && $configured !== '') {
        return '/' . trim($configured, '/');
    }
    if ($configured === '') {
        return '';
    }

    $configuredPath = (string) (parse_url((string) config('app_url'), PHP_URL_PATH) ?? '');
    if ($configuredPath !== '' && $configuredPath !== '/') {
        return '/' . trim($configuredPath, '/');
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    foreach (['/api/join.php', '/index.php', '/verify.php', '/status.php'] as $entryPoint) {
        if ($scriptName === $entryPoint || str_ends_with($scriptName, $entryPoint)) {
            $base = substr($scriptName, 0, -strlen($entryPoint));
            return $base === '' ? '' : '/' . trim($base, '/');
        }
    }

    return '';
}

function app_path(string $path = ''): string
{
    $base = app_base_path();
    $relative = ltrim($path, '/');

    return $relative === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $relative;
}

function absolute_app_url(string $path = ''): string
{
    $base = rtrim((string) config('app_url'), '/');
    $relative = ltrim($path, '/');

    return $relative === '' ? $base . '/' : $base . '/' . $relative;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = (string) config('database');
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('데이터 디렉터리를 생성할 수 없습니다.');
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');

    initialize_schema($pdo);

    return $pdo;
}

function initialize_schema(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            verify_token_hash TEXT,
            verify_expires_at DATETIME,
            verified_at DATETIME,
            is_winner INTEGER NOT NULL DEFAULT 0 CHECK (is_winner IN (0, 1)),
            last_sent_at DATETIME,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $columns = $pdo->query('PRAGMA table_info(entries)')->fetchAll();
    $names = array_column($columns, 'name');
    if (!in_array('last_sent_at', $names, true)) {
        $pdo->exec('ALTER TABLE entries ADD COLUMN last_sent_at DATETIME');
    }

    $pdo->exec(
        'CREATE UNIQUE INDEX IF NOT EXISTS entries_one_winner
         ON entries (is_winner) WHERE is_winner = 1'
    );
    $pdo->exec('CREATE INDEX IF NOT EXISTS entries_verified_at ON entries (verified_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS entries_created_at ON entries (created_at)');

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS mail_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ip_hash TEXT NOT NULL,
            email_hash TEXT NOT NULL,
            created_at DATETIME NOT NULL
        )'
    );
    $pdo->exec(
        'CREATE INDEX IF NOT EXISTS mail_events_ip_created
         ON mail_events (ip_hash, created_at)'
    );
}

function now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone((string) config('timezone')));
}

function db_time(?DateTimeInterface $date = null): string
{
    return ($date ?? now())->format('Y-m-d H:i:s');
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

    return $visible . '***@' . $domain;
}

function json_response(int $status, string $message, array $result = [], int $httpStatus = 200): never
{
    http_response_code($httpStatus);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'status' => $status,
        'msg' => $message,
        'time' => db_time(),
        'result' => (object) $result,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function begin_immediate(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
}

function commit_transaction(PDO $pdo): void
{
    $pdo->exec('COMMIT');
}

function rollback_transaction(PDO $pdo): void
{
    if ($pdo->inTransaction()) {
        $pdo->exec('ROLLBACK');
    }
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionPath = dirname((string) config('database')) . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath) && !mkdir($sessionPath, 0770, true) && !is_dir($sessionPath)) {
        throw new RuntimeException('세션 디렉터리를 생성할 수 없습니다.');
    }

    session_name('domain_admin');
    session_save_path($sessionPath);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals(csrf_token(), $token)) {
        throw new RuntimeException('요청이 만료되었습니다. 페이지를 새로고침해 다시 시도해 주세요.');
    }
}

function render_verification_email(string $verifyUrl): string
{
    $eventTitle = (string) config('event.title');
    $expiresHours = max(1, (int) ceil((int) config('event.verify_ttl') / 3600));
    ob_start();
    require dirname(__DIR__) . '/html/email-verification.php';
    $html = ob_get_clean();
    if ($html === false) {
        throw new RuntimeException('이메일 HTML 템플릿을 생성할 수 없습니다.');
    }

    return $html;
}

function send_verification_email(string $email, string $token): void
{
    if (isset($GLOBALS['domain_mailer']) && is_callable($GLOBALS['domain_mailer'])) {
        ($GLOBALS['domain_mailer'])($email, $token);
        return;
    }

    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('PHPMailer가 설치되지 않았습니다.');
    }
    require_once $autoload;

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string) config('mail.host');
    $mail->Port = (int) config('mail.port');
    $mail->SMTPAuth = (string) config('mail.username') !== '';
    $mail->Username = (string) config('mail.username');
    $mail->Password = (string) config('mail.password');
    $encryption = strtolower((string) config('mail.encryption'));
    if ($encryption === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } elseif ($encryption === 'ssl' || $encryption === 'smtps') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } else {
        $mail->SMTPSecure = '';
        $mail->SMTPAutoTLS = false;
    }

    $mail->CharSet = 'UTF-8';
    $mail->setFrom((string) config('mail.from_email'), (string) config('mail.from_name'));
    $mail->addAddress($email);
    $mail->Subject = 'domain.com 이벤트 이메일 인증';
    $verifyUrl = absolute_app_url('verify.php?token=' . rawurlencode($token));
    $plainBody = "domain.com 도메인 양도 이벤트에 참여해 주셔서 감사합니다.\n\n"
        . "아래 링크를 눌러 이메일 인증을 완료해 주세요.\n\n"
        . $verifyUrl . "\n\n"
        . "인증 링크는 24시간 동안 유효합니다.\n"
        . "본인이 신청하지 않았다면 이 이메일을 무시해 주세요.";

    $mail->isHTML(true);
    $mail->Body = render_verification_email($verifyUrl);
    $mail->AltBody = $plainBody;
    $mail->send();
}

// 설정을 초기에 검증하고 시간대를 적용합니다.
config();
