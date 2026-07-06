<?php if (!defined('domain_APP')) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h(config('event.description')) ?>">
    <title><?= h(config('event.title')) ?></title>
    <link rel="stylesheet" href="<?= h(app_path('assets/style.css')) ?>">
    <script src="<?= h(app_path('assets/app.js')) ?>" defer></script>
</head>
<body>
<main class="landing">
    <nav class="nav" aria-label="주요 메뉴">
        <a class="wordmark" href="<?= h(app_path()) ?>">domain<span>.top</span></a>
        <span class="nav-badge"><?= $ended ? '이벤트 종료' : '도메인 양도 이벤트' ?></span>
    </nav>

    <section class="hero">
        <div class="hero-copy">
            <p class="eyebrow">A DOMAIN FOR A NEW BEGINNING</p>
            <h1>좋은 이름에는<br><em>좋은 다음</em>이 필요하니까.</h1>
            <p class="lead"><?= h(config('event.description')) ?></p>

            <dl class="event-meta">
                <div>
                    <dt>마감</dt>
                    <dd><?= h($endsAt->format('Y. m. d. H:i')) ?> KST</dd>
                </div>
                <div>
                    <dt>참여</dt>
                    <dd>이메일 인증 완료 <?= number_format($participantCount) ?>명</dd>
                </div>
            </dl>
        </div>

        <div class="form-card">
            <div class="form-card-head">
                <span class="step">01</span>
                <div>
                    <p class="eyebrow"><?= $ended ? 'CLOSED' : 'JOIN THE EVENT' ?></p>
                    <h2><?= $ended ? '이벤트가 종료되었습니다' : '추첨에 참여하세요' ?></h2>
                </div>
            </div>

            <?php if (!$ended): ?>
                <form id="joinForm" action="<?= h(app_path('api/join.php')) ?>" method="post" novalidate>
                    <label class="field-label" for="email">이메일 주소</label>
                    <div class="email-field">
                        <input
                            id="email"
                            type="email"
                            name="email"
                            placeholder="example@email.com"
                            autocomplete="email"
                            maxlength="254"
                            required
                        >
                        <span aria-hidden="true">→</span>
                    </div>

                    <label class="agreement">
                        <input type="checkbox" name="agree" value="1" required>
                        <span>이벤트 참여를 위한 이메일 수집에 동의합니다.</span>
                    </label>

                    <details class="privacy">
                        <summary>개인정보 수집 안내 보기</summary>
                        <dl>
                            <div><dt>수집 항목</dt><dd>이메일 주소</dd></div>
                            <div><dt>수집 목적</dt><dd>이벤트 참여 확인 및 당첨자 안내</dd></div>
                            <div><dt>보관 기간</dt><dd>이벤트 종료 및 도메인 양도 완료 후 30일 이내 삭제</dd></div>
                        </dl>
                    </details>

                    <button class="button primary" type="submit">
                        <span>이벤트 참여하기</span>
                        <span aria-hidden="true">↗</span>
                    </button>
                    <div id="formMessage" class="form-message" role="status" aria-live="polite"></div>
                </form>
            <?php else: ?>
                <p class="closed-copy">참여해 주신 모든 분께 감사드립니다. 당첨 결과는 등록한 이메일로 안내됩니다.</p>
            <?php endif; ?>
        </div>
    </section>

    <footer>
        <p>© <?= date('Y') ?> domain.com</p>
        <a
            class="organizer-badge"
            href="<?= h(config('event.organizer_url')) ?>"
            target="_blank"
            rel="noopener noreferrer"
        >
            <span>HOSTED BY</span>
            <strong><?= h(config('event.organizer_name')) ?></strong>
            <i aria-hidden="true">↗</i>
        </a>
    </footer>
</main>
</body>
</html>
