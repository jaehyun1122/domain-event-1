<?php

declare(strict_types=1);

require_once __DIR__ . '/event.php';

start_secure_session();

function admin_redirect(): never
{
    header('Location: ' . app_path('status.php'), true, 303);
    exit;
}

function admin_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function admin_csv_cell(string $value): string
{
    return preg_match('/\A[=+\-@]/', $value) ? "'" . $value : $value;
}

$isLoggedIn = ($_SESSION['admin_authenticated'] ?? false) === true;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        require_csrf();
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'login') {
            $attempts = array_values(array_filter(
                (array) ($_SESSION['login_attempts'] ?? []),
                static fn (int $timestamp): bool => $timestamp > time() - 900,
            ));
            if (count($attempts) >= 5) {
                throw new RuntimeException('로그인 시도가 너무 많습니다. 15분 후 다시 시도해 주세요.');
            }

            $configuredPassword = (string) config('admin.password');
            $submittedPassword = (string) ($_POST['password'] ?? '');
            if ($configuredPassword === '') {
                throw new RuntimeException('관리자 비밀번호가 설정되지 않았습니다.');
            }
            if (!hash_equals($configuredPassword, $submittedPassword)) {
                $attempts[] = time();
                $_SESSION['login_attempts'] = $attempts;
                throw new RuntimeException('비밀번호가 올바르지 않습니다.');
            }

            session_regenerate_id(true);
            $_SESSION['admin_authenticated'] = true;
            $_SESSION['login_attempts'] = [];
            $_SESSION['show_full_emails'] = false;
            admin_flash('success', '관리자 로그인이 완료되었습니다.');
            admin_redirect();
        }

        if (!$isLoggedIn) {
            throw new RuntimeException('관리자 로그인이 필요합니다.');
        }

        if ($action === 'logout') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], true);
            }
            session_destroy();
            admin_redirect();
        }

        if ($action === 'toggle_emails') {
            $_SESSION['show_full_emails'] = !($_SESSION['show_full_emails'] ?? false);
            admin_flash(
                'success',
                $_SESSION['show_full_emails'] ? '전체 이메일 표시를 켰습니다.' : '이메일 마스킹을 적용했습니다.',
            );
            admin_redirect();
        }

        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id === null) {
                throw new RuntimeException('잘못된 참여자 번호입니다.');
            }

            $statement = db()->prepare('DELETE FROM entries WHERE id = :id AND is_winner = 0');
            $statement->execute(['id' => $id]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('참여자를 찾을 수 없거나 당첨자는 삭제할 수 없습니다.');
            }
            admin_flash('success', '참여자를 삭제했습니다.');
            admin_redirect();
        }

        if ($action === 'cleanup') {
            $statement = db()->prepare(
                'DELETE FROM entries
                 WHERE verified_at IS NULL
                   AND verify_expires_at IS NOT NULL
                   AND verify_expires_at < :now'
            );
            $statement->execute(['now' => db_time()]);
            admin_flash('success', '만료된 미인증 참여자 ' . number_format($statement->rowCount()) . '명을 정리했습니다.');
            admin_redirect();
        }

        if ($action === 'draw') {
            $winner = draw_winner();
            admin_flash('success', mask_email((string) $winner['email']) . ' 님이 당첨자로 선정되었습니다.');
            admin_redirect();
        }

        throw new RuntimeException('지원하지 않는 관리 작업입니다.');
    } catch (Throwable $error) {
        admin_flash('error', $error->getMessage());
        admin_redirect();
    }
}

if ($isLoggedIn && (string) ($_GET['action'] ?? '') === 'csv') {
    $entries = db()->query(
        'SELECT id, email, verified_at, is_winner, created_at FROM entries ORDER BY id ASC'
    )->fetchAll();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="domain-event-entries-' . now()->format('Ymd-His') . '.csv"');
    header('Cache-Control: no-store');
    $stream = fopen('php://output', 'wb');
    if ($stream === false) {
        throw new RuntimeException('CSV 출력을 열 수 없습니다.');
    }
    fwrite($stream, "\xEF\xBB\xBF");
    fputcsv($stream, ['번호', '이메일', '인증 상태', '당첨 여부', '등록 시각', '인증 시각']);
    foreach ($entries as $entry) {
        fputcsv($stream, [
            $entry['id'],
            admin_csv_cell((string) $entry['email']),
            $entry['verified_at'] !== null ? '인증 완료' : '미인증',
            (int) $entry['is_winner'] === 1 ? '당첨' : '',
            $entry['created_at'],
            $entry['verified_at'] ?? '',
        ]);
    }
    fclose($stream);
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

if (!$isLoggedIn) {
    $adminView = 'login';
    require dirname(__DIR__) . '/html/admin.php';
    exit;
}

$pdo = db();
$today = now()->setTime(0, 0);
$statement = $pdo->prepare(
    'SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN verified_at IS NOT NULL THEN 1 ELSE 0 END) AS verified,
        SUM(CASE WHEN verified_at IS NULL THEN 1 ELSE 0 END) AS unverified,
        SUM(CASE WHEN created_at >= :today THEN 1 ELSE 0 END) AS today
     FROM entries'
);
$statement->execute(['today' => db_time($today)]);
$stats = $statement->fetch();
$winner = $pdo->query(
    'SELECT id, email, verified_at, created_at FROM entries WHERE is_winner = 1 LIMIT 1'
)->fetch() ?: null;

$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$total = (int) ($stats['total'] ?? 0);
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);
$statement = $pdo->prepare(
    'SELECT id, email, verify_expires_at, verified_at, is_winner, created_at
     FROM entries ORDER BY id DESC LIMIT :limit OFFSET :offset'
);
$statement->bindValue('limit', $perPage, PDO::PARAM_INT);
$statement->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
$statement->execute();
$entries = $statement->fetchAll();
$showFullEmails = ($_SESSION['show_full_emails'] ?? false) === true;
$ended = event_has_ended();
$adminView = 'dashboard';

require dirname(__DIR__) . '/html/admin.php';
