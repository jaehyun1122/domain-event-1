<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/event.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    json_response(2, 'POST 요청만 허용됩니다.', ['code' => 'METHOD_NOT_ALLOWED'], 405);
}

try {
    $result = join_event((string) ($_POST['email'] ?? ''), $_POST['agree'] ?? null);
    $message = $result['resent']
        ? '인증 이메일을 다시 발송했습니다.'
        : '인증 이메일을 발송했습니다.';
    json_response(1, $message, $result);
} catch (ApiProblem $problem) {
    json_response(
        2,
        $problem->getMessage(),
        array_merge(['code' => $problem->errorCode], $problem->details),
        $problem->httpStatus,
    );
} catch (Throwable $error) {
    error_log('Join API error: ' . $error->getMessage());
    json_response(2, '오류가 발생하였습니다.', ['code' => 'INTERNAL_ERROR'], 500);
}
