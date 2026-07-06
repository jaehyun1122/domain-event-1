<?php

declare(strict_types=1);

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'domain-event-test-' . bin2hex(random_bytes(5));
mkdir($directory, 0770, true);
$database = $directory . DIRECTORY_SEPARATOR . 'test.sqlite';
$configPath = $directory . DIRECTORY_SEPARATOR . 'config.php';
$configuration = [
    'app_url' => 'https://domain.test',
    'timezone' => 'Asia/Seoul',
    'database' => $database,
    'event' => [
        'title' => 'test',
        'description' => 'test',
        'ends_at' => '2099-12-31 23:59:59',
        'verify_ttl' => 86400,
        'resend_cooldown' => 300,
        'organizer_name' => 'svsvo.com',
        'organizer_url' => 'https://svsvo.com',
        'promotion_name' => 'DevChat',
        'promotion_url' => 'https://chat.svsvo.com/svsvo',
    ],
    'mail' => [
        'host' => 'localhost',
        'port' => 1025,
        'encryption' => '',
        'username' => '',
        'password' => '',
        'from_email' => 'event@domain.test',
        'from_name' => 'test',
    ],
    'admin' => ['password' => 'test'],
    'security' => [
        'ip_hash_key' => 'test-ip-hash-key',
        'join_rate_limit' => [
            'burst_max' => 5,
            'burst_window' => 60,
            'hourly_distinct_emails' => 3,
            'daily_max' => 10,
        ],
    ],
];
file_put_contents($configPath, '<?php return ' . var_export($configuration, true) . ';');
putenv('domain_CONFIG=' . $configPath);

require dirname(__DIR__) . '/app/event.php';

$passed = 0;
function check(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $passed++;
    echo "PASS: {$message}\n";
}

function expect_problem(string $code, callable $callback): void
{
    try {
        $callback();
    } catch (ApiProblem $problem) {
        check($problem->errorCode === $code, "오류 코드 {$code}");
        return;
    }
    throw new RuntimeException("FAIL: {$code} 오류가 발생하지 않음");
}

$originalScriptName = $_SERVER['SCRIPT_NAME'] ?? null;
$_SERVER['SCRIPT_NAME'] = '/domain-event-1/index.php';
check(app_path('assets/style.css') === '/domain-event-1/assets/style.css', '하위 경로 CSS URL');
check(app_path() === '/domain-event-1/', '하위 경로 홈 URL');
$_SERVER['SCRIPT_NAME'] = '/domain-event-1/api/join.php';
check(app_path('status.php?action=csv') === '/domain-event-1/status.php?action=csv', 'API 진입점 하위 경로 URL');
if ($originalScriptName === null) {
    unset($_SERVER['SCRIPT_NAME']);
} else {
    $_SERVER['SCRIPT_NAME'] = $originalScriptName;
}

$tokens = [];
$_SERVER['REMOTE_ADDR'] = '198.51.100.10';
$GLOBALS['domain_mailer'] = static function (string $email, string $token) use (&$tokens): void {
    $tokens[$email] = $token;
};

$emailHtml = render_verification_email('https://domain.test/verify.php?token=abc');
check(str_contains($emailHtml, '이메일 인증 완료하기'), 'HTML 이메일 버튼 렌더링');
check(str_contains($emailHtml, 'https://domain.test/verify.php?token=abc'), 'HTML 이메일 인증 주소 렌더링');
check(str_contains($emailHtml, 'https://svsvo.com'), 'HTML 이메일 주최자 링크 렌더링');

$success = true;
$title = '이메일 인증 완료';
$message = '참여가 완료되었습니다.';
ob_start();
require dirname(__DIR__) . '/html/verify.php';
$verifyHtml = ob_get_clean();
check(is_string($verifyHtml) && str_contains($verifyHtml, 'https://chat.svsvo.com/svsvo'), '참여 완료 DevChat 홍보 링크');

expect_problem('INVALID_EMAIL', static fn () => join_event('wrong', '1'));
expect_problem('AGREEMENT_REQUIRED', static fn () => join_event('first@example.com', '0'));

$joined = join_event(' First@Example.com ', '1');
check($joined['resent'] === false, '신규 참여');
check($joined['masked_email'] === 'fi***@example.com', '이메일 정규화 및 마스킹');
check(isset($tokens['first@example.com']), '인증 메일 콜백');

expect_problem('RESEND_TOO_SOON', static fn () => join_event('first@example.com', '1'));
check(verify_event_token($tokens['first@example.com']) === 'verified', '정상 토큰 인증');
check(verify_event_token($tokens['first@example.com']) === 'already', '인증 링크 재사용은 완료 상태');
expect_problem('ALREADY_VERIFIED', static fn () => join_event('first@example.com', '1'));

$GLOBALS['domain_mailer'] = static function (): void {
    throw new RuntimeException('fake smtp failure');
};
expect_problem('MAIL_SEND_FAILED', static fn () => join_event('retry@example.com', '1'));
$statement = db()->prepare('SELECT verify_token_hash, last_sent_at FROM entries WHERE email = :email');
$statement->execute(['email' => 'retry@example.com']);
$failedEntry = $statement->fetch();
check($failedEntry['verify_token_hash'] === null && $failedEntry['last_sent_at'] === null, 'SMTP 실패 상태 복원');
$statement = db()->prepare('SELECT COUNT(*) FROM mail_events WHERE email_hash = :email_hash');
$statement->execute(['email_hash' => hash('sha256', 'retry@example.com')]);
check((int) $statement->fetchColumn() === 0, 'SMTP 실패 시 IP 제한 횟수 복원');

$GLOBALS['domain_mailer'] = static function (string $email, string $token) use (&$tokens): void {
    $tokens[$email] = $token;
};
check(join_event('retry@example.com', '1')['resent'] === true, 'SMTP 실패 후 즉시 재시도');

join_event('expired@example.com', '1');
$statement = db()->prepare(
    'UPDATE entries SET verify_expires_at = :expired WHERE email = :email'
);
$statement->execute(['expired' => '2000-01-01 00:00:00', 'email' => 'expired@example.com']);
check(verify_event_token($tokens['expired@example.com']) === 'invalid', '만료 토큰 거부');

$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
$insertEvent = db()->prepare(
    'INSERT INTO mail_events (ip_hash, email_hash, created_at) VALUES (:ip_hash, :email_hash, :created_at)'
);
$burstIpHash = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'], 'test-ip-hash-key');
for ($index = 1; $index <= 5; $index++) {
    $insertEvent->execute([
        'ip_hash' => $burstIpHash,
        'email_hash' => hash('sha256', 'same-burst@example.com'),
        'created_at' => db_time(),
    ]);
}
expect_problem('IP_RATE_LIMITED', static fn () => join_event('burst6@example.com', '1'));
check(
    (int) db()->query('SELECT COUNT(*) FROM mail_events')->fetchColumn() === 8,
    '차단된 요청은 메일 발송 이력에 추가되지 않음',
);

$_SERVER['REMOTE_ADDR'] = '198.51.100.30';
$distinctIpHash = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'], 'test-ip-hash-key');
for ($index = 1; $index <= 3; $index++) {
    $insertEvent->execute([
        'ip_hash' => $distinctIpHash,
        'email_hash' => hash('sha256', "distinct{$index}@example.com"),
        'created_at' => db_time(now()->modify('-2 minutes')),
    ]);
}
expect_problem(
    'IP_DISTINCT_EMAIL_LIMITED',
    static fn () => join_event('distinct4@example.com', '1'),
);

$_SERVER['REMOTE_ADDR'] = '198.51.100.40';
$dailyIpHash = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'], 'test-ip-hash-key');
for ($index = 1; $index <= 10; $index++) {
    $insertEvent->execute([
        'ip_hash' => $dailyIpHash,
        'email_hash' => hash('sha256', "daily{$index}@example.com"),
        'created_at' => db_time(now()->modify('-2 hours')),
    ]);
}
expect_problem('IP_DAILY_LIMITED', static fn () => join_event('daily11@example.com', '1'));

try {
    draw_winner();
    throw new RuntimeException('FAIL: 종료 전 추첨이 허용됨');
} catch (RuntimeException $error) {
    check(str_contains($error->getMessage(), '종료'), '종료 전 추첨 차단');
}

echo "OK: {$passed} assertions\n";
