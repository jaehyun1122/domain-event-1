<?php if (!defined('domain_APP')) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $adminView === 'login' ? '관리자 로그인' : '이벤트 관리' ?> · domain.com</title>
    <link rel="stylesheet" href="<?= h(app_path('assets/style.css')) ?>">
</head>
<?php if ($adminView === 'login'): ?>
<body class="admin-login-page">
<main class="admin-login-card">
    <a class="wordmark" href="<?= h(app_path()) ?>">domain<span>.top</span></a>
    <p class="eyebrow">ADMIN CONSOLE</p>
    <h1>관리자 로그인</h1>
    <p class="muted">이벤트 참여 현황과 추첨 결과를 관리합니다.</p>
    <?php if ($flash): ?>
        <div class="alert <?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="login">
        <label class="field-label" for="password">관리자 비밀번호</label>
        <div class="email-field">
            <input id="password" type="password" name="password" autocomplete="current-password" required autofocus>
        </div>
        <button class="button primary admin-login-button" type="submit">로그인 <span>→</span></button>
    </form>
</main>
</body>
<?php else: ?>
<body class="admin-page">
<header class="admin-header">
    <a class="wordmark" href="<?= h(app_path()) ?>">domain<span>.top</span></a>
    <div>
        <a class="button small secondary" href="<?= h(app_path()) ?>" target="_blank" rel="noopener">사이트 보기</a>
        <form method="post" class="inline-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="logout">
            <button class="button small secondary" type="submit">로그아웃</button>
        </form>
    </div>
</header>

<main class="admin-shell">
    <div class="admin-title">
        <div><p class="eyebrow">EVENT OVERVIEW</p><h1>이벤트 현황</h1></div>
        <span class="status-pill <?= $ended ? 'closed' : 'open' ?>"><?= $ended ? '이벤트 종료' : '진행 중' ?></span>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
    <?php endif; ?>

    <section class="stats-grid" aria-label="참여 통계">
        <article><span>전체 등록</span><strong><?= number_format((int) ($stats['total'] ?? 0)) ?></strong></article>
        <article><span>인증 완료</span><strong><?= number_format((int) ($stats['verified'] ?? 0)) ?></strong></article>
        <article><span>미인증</span><strong><?= number_format((int) ($stats['unverified'] ?? 0)) ?></strong></article>
        <article><span>오늘 등록</span><strong><?= number_format((int) ($stats['today'] ?? 0)) ?></strong></article>
    </section>

    <section class="winner-panel">
        <div>
            <p class="eyebrow">WINNER</p>
            <?php if ($winner): ?>
                <h2><?= h($showFullEmails ? $winner['email'] : mask_email((string) $winner['email'])) ?></h2>
                <p>인증 완료 참여자 중 최종 당첨자입니다.</p>
            <?php else: ?>
                <h2>아직 당첨자가 없습니다.</h2>
                <p><?= $ended ? '인증 완료 참여자를 대상으로 추첨할 수 있습니다.' : '이벤트 종료 후 추첨 버튼이 활성화됩니다.' ?></p>
            <?php endif; ?>
        </div>
        <?php if (!$winner): ?>
            <form method="post" onsubmit="return confirm('당첨자를 확정하면 다시 추첨할 수 없습니다. 계속할까요?')">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="draw">
                <button class="button primary" type="submit" <?= $ended ? '' : 'disabled' ?>>당첨자 1명 추첨 <span>↗</span></button>
            </form>
        <?php endif; ?>
    </section>

    <section class="entries-panel">
        <div class="panel-head">
            <div><p class="eyebrow">PARTICIPANTS</p><h2>최근 참여자</h2></div>
            <div class="panel-actions">
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="toggle_emails">
                    <button class="button small secondary" type="submit"><?= $showFullEmails ? '이메일 가리기' : '전체 이메일 보기' ?></button>
                </form>
                <a class="button small secondary" href="<?= h(app_path('status.php?action=csv')) ?>">CSV 다운로드</a>
                <form method="post" class="inline-form" onsubmit="return confirm('만료된 미인증 참여자를 삭제할까요?')">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="cleanup">
                    <button class="button small danger" type="submit">만료 항목 정리</button>
                </form>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>번호</th><th>이메일</th><th>상태</th><th>등록 시각</th><th>인증 시각</th><th><span class="sr-only">관리</span></th></tr>
                </thead>
                <tbody>
                <?php if ($entries === []): ?>
                    <tr><td colspan="6" class="empty-cell">아직 등록된 참여자가 없습니다.</td></tr>
                <?php endif; ?>
                <?php foreach ($entries as $entry): ?>
                    <tr>
                        <td><?= number_format((int) $entry['id']) ?></td>
                        <td class="email-cell">
                            <?= h($showFullEmails ? $entry['email'] : mask_email((string) $entry['email'])) ?>
                            <?php if ((int) $entry['is_winner'] === 1): ?><span class="winner-tag">당첨</span><?php endif; ?>
                        </td>
                        <td><span class="entry-status <?= $entry['verified_at'] !== null ? 'verified' : 'pending' ?>"><?= $entry['verified_at'] !== null ? '인증 완료' : '미인증' ?></span></td>
                        <td><?= h($entry['created_at']) ?></td>
                        <td><?= h($entry['verified_at'] ?? '-') ?></td>
                        <td>
                            <?php if ((int) $entry['is_winner'] !== 1): ?>
                                <form method="post" onsubmit="return confirm('이 참여자를 삭제할까요?')">
                                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $entry['id'] ?>">
                                    <button class="text-button" type="submit">삭제</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="참여자 목록 페이지">
                <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">이전</a><?php endif; ?>
                <span><?= $page ?> / <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?><a href="?page=<?= $page + 1 ?>">다음</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</main>
</body>
<?php endif; ?>
</html>
