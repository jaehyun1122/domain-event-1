<?php

declare(strict_types=1);

require_once __DIR__ . '/app/event.php';

$result = verify_event_token((string) ($_GET['token'] ?? ''));
$success = in_array($result, ['verified', 'already'], true);
$title = $success ? '이메일 인증 완료' : '인증 링크 오류';
$message = $success
    ? 'domain.com 도메인 양도 이벤트 참여가 정상적으로 완료되었습니다.'
    : '유효하지 않거나 만료된 인증 링크입니다.';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
require __DIR__ . '/html/verify.php';

