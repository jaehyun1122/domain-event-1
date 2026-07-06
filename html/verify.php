<?php if (!defined('domain_APP')) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?> · domain.com</title>
    <link rel="stylesheet" href="<?= h(app_path('assets/style.css')) ?>">
</head>
<body class="result-page">
<main class="result-card">
    <a class="wordmark" href="<?= h(app_path()) ?>">domain<span>.top</span></a>
    <div class="result-icon <?= $success ? 'success' : 'error' ?>" aria-hidden="true">
        <?= $success ? '✓' : '!' ?>
    </div>
    <p class="eyebrow"><?= $success ? 'VERIFIED' : 'INVALID LINK' ?></p>
    <h1><?= h($title) ?></h1>
    <p><?= h($message) ?></p>
    <?php if ($success): ?>
        <p class="muted">추첨 결과는 등록한 이메일로 안내됩니다.</p>
        <aside class="promotion-card">
            <span class="promotion-label">MEET THE COMMUNITY</span>
            <strong><?= h(config('event.promotion_name')) ?></strong>
            <p>개발 이야기를 나누고 새로운 사람들과 연결되는 커뮤니티에 참여해 보세요.</p>
            <a
                href="<?= h(config('event.promotion_url')) ?>"
                target="_blank"
                rel="noopener noreferrer"
            >DevChat 방문하기 <span aria-hidden="true">↗</span></a>
        </aside>
    <?php else: ?>
        <p class="muted">인증 링크가 만료되었다면 이벤트 페이지에서 같은 이메일로 다시 신청해 주세요.</p>
    <?php endif; ?>
    <a class="button secondary" href="<?= h(app_path()) ?>">이벤트 페이지로 돌아가기</a>
    <a
        class="organizer-credit"
        href="<?= h(config('event.organizer_url')) ?>"
        target="_blank"
        rel="noopener noreferrer"
    >
        <span>HOSTED BY</span>
        <strong><?= h(config('event.organizer_name')) ?></strong>
        <i aria-hidden="true">↗</i>
    </a>
</main>
</body>
</html>
