<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function event_has_ended(): bool
{
    $endsAt = new DateTimeImmutable((string) config('event.ends_at'), new DateTimeZone((string) config('timezone')));

    return now() > $endsAt;
}

function request_ip_address(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

function rate_limit_retry_after(?string $oldest, DateTimeImmutable $current, int $window): int
{
    if ($oldest === null) {
        return $window;
    }

    $oldestTime = new DateTimeImmutable($oldest, new DateTimeZone((string) config('timezone')));
    $elapsed = max(0, $current->getTimestamp() - $oldestTime->getTimestamp());

    return max(1, $window - $elapsed);
}

function reserve_mail_send(PDO $pdo, string $email, DateTimeImmutable $current): int
{
    $settings = (array) config('security.join_rate_limit');
    $burstMax = max(1, (int) ($settings['burst_max'] ?? 5));
    $burstWindow = max(1, (int) ($settings['burst_window'] ?? 60));
    $distinctMax = max(1, (int) ($settings['hourly_distinct_emails'] ?? 3));
    $dailyMax = max(1, (int) ($settings['daily_max'] ?? 10));
    $ipHash = hash_hmac('sha256', request_ip_address(), (string) config('security.ip_hash_key'));
    $emailHash = hash('sha256', $email);
    $currentText = db_time($current);

    $cleanup = $pdo->prepare('DELETE FROM mail_events WHERE created_at < :cutoff');
    $cleanup->execute(['cutoff' => db_time($current->modify('-2 days'))]);

    $burstStart = db_time($current->modify("-{$burstWindow} seconds"));
    $statement = $pdo->prepare(
        'SELECT COUNT(*) AS total, MIN(created_at) AS oldest
         FROM mail_events
         WHERE ip_hash = :ip_hash AND created_at >= :since'
    );
    $statement->execute(['ip_hash' => $ipHash, 'since' => $burstStart]);
    $burst = $statement->fetch();
    if ((int) $burst['total'] >= $burstMax) {
        throw new ApiProblem(
            429,
            'IP_RATE_LIMITED',
            '같은 네트워크에서 이메일 요청이 너무 많습니다. 잠시 후 다시 시도해 주세요.',
            ['retry_after' => rate_limit_retry_after($burst['oldest'], $current, $burstWindow)],
        );
    }

    $dayWindow = 86400;
    $dayStart = db_time($current->modify("-{$dayWindow} seconds"));
    $statement->execute(['ip_hash' => $ipHash, 'since' => $dayStart]);
    $daily = $statement->fetch();
    if ((int) $daily['total'] >= $dailyMax) {
        throw new ApiProblem(
            429,
            'IP_DAILY_LIMITED',
            '오늘 이 네트워크에서 발송할 수 있는 이메일 수를 초과했습니다.',
            ['retry_after' => rate_limit_retry_after($daily['oldest'], $current, $dayWindow)],
        );
    }

    $hourWindow = 3600;
    $hourStart = db_time($current->modify("-{$hourWindow} seconds"));
    $statement = $pdo->prepare(
        'SELECT
            COUNT(DISTINCT email_hash) AS distinct_total,
            MIN(created_at) AS oldest,
            SUM(CASE WHEN email_hash = :email_hash THEN 1 ELSE 0 END) AS same_email
         FROM mail_events
         WHERE ip_hash = :ip_hash AND created_at >= :since'
    );
    $statement->execute([
        'email_hash' => $emailHash,
        'ip_hash' => $ipHash,
        'since' => $hourStart,
    ]);
    $hourly = $statement->fetch();
    if ((int) $hourly['same_email'] === 0 && (int) $hourly['distinct_total'] >= $distinctMax) {
        throw new ApiProblem(
            429,
            'IP_DISTINCT_EMAIL_LIMITED',
            '같은 네트워크에서 너무 많은 이메일 주소로 요청했습니다. 잠시 후 다시 시도해 주세요.',
            ['retry_after' => rate_limit_retry_after($hourly['oldest'], $current, $hourWindow)],
        );
    }

    $statement = $pdo->prepare(
        'INSERT INTO mail_events (ip_hash, email_hash, created_at)
         VALUES (:ip_hash, :email_hash, :created_at)'
    );
    $statement->execute([
        'ip_hash' => $ipHash,
        'email_hash' => $emailHash,
        'created_at' => $currentText,
    ]);

    return (int) $pdo->lastInsertId();
}

function join_event(string $rawEmail, mixed $agreement): array
{
    $email = mb_strtolower(trim($rawEmail), 'UTF-8');
    if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new ApiProblem(400, 'INVALID_EMAIL', '올바른 이메일 주소를 입력해 주세요.');
    }
    if ((string) $agreement !== '1') {
        throw new ApiProblem(400, 'AGREEMENT_REQUIRED', '개인정보 수집에 동의해 주세요.');
    }
    if (event_has_ended()) {
        throw new ApiProblem(409, 'EVENT_ENDED', '이벤트가 종료되었습니다.');
    }

    $pdo = db();
    $current = now();
    $currentText = db_time($current);
    $expiresAt = db_time($current->modify('+' . (int) config('event.verify_ttl') . ' seconds'));
    $cooldown = (int) config('event.resend_cooldown');
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $existing = null;
    $isResend = false;
    $mailEventId = null;

    try {
        begin_immediate($pdo);
        $statement = $pdo->prepare('SELECT * FROM entries WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $existing = $statement->fetch() ?: null;

        if ($existing !== null && $existing['verified_at'] !== null) {
            rollback_transaction($pdo);
            throw new ApiProblem(409, 'ALREADY_VERIFIED', '이미 이벤트 참여가 완료된 이메일입니다.');
        }

        if ($existing !== null && $existing['last_sent_at'] !== null) {
            $lastSent = new DateTimeImmutable((string) $existing['last_sent_at'], new DateTimeZone((string) config('timezone')));
            $elapsed = $current->getTimestamp() - $lastSent->getTimestamp();
            if ($elapsed < $cooldown) {
                $retryAfter = $cooldown - max(0, $elapsed);
                rollback_transaction($pdo);
                throw new ApiProblem(
                    429,
                    'RESEND_TOO_SOON',
                    '인증 이메일은 5분 후에 다시 요청할 수 있습니다.',
                    ['retry_after' => $retryAfter],
                );
            }
        }

        $mailEventId = reserve_mail_send($pdo, $email, $current);

        if ($existing === null) {
            $statement = $pdo->prepare(
                'INSERT INTO entries (
                    email, verify_token_hash, verify_expires_at, last_sent_at, created_at
                ) VALUES (
                    :email, :token_hash, :expires_at, :last_sent_at, :created_at
                )'
            );
            $statement->execute([
                'email' => $email,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
                'last_sent_at' => $currentText,
                'created_at' => $currentText,
            ]);
        } else {
            $isResend = true;
            $statement = $pdo->prepare(
                'UPDATE entries
                 SET verify_token_hash = :token_hash,
                     verify_expires_at = :expires_at,
                     last_sent_at = :last_sent_at
                 WHERE id = :id AND verified_at IS NULL'
            );
            $statement->execute([
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
                'last_sent_at' => $currentText,
                'id' => $existing['id'],
            ]);
        }
        commit_transaction($pdo);
    } catch (ApiProblem $problem) {
        rollback_transaction($pdo);
        throw $problem;
    } catch (Throwable $error) {
        rollback_transaction($pdo);
        throw $error;
    }

    try {
        send_verification_email($email, $token);
    } catch (Throwable $error) {
        error_log('Verification email failed: ' . $error->getMessage());
        restore_join_after_mail_failure($pdo, $email, $tokenHash, $existing, $mailEventId);
        throw new ApiProblem(500, 'MAIL_SEND_FAILED', '인증 이메일을 발송하지 못했습니다. 잠시 후 다시 시도해 주세요.');
    }

    return [
        'masked_email' => mask_email($email),
        'verification_sent' => true,
        'resent' => $isResend,
    ];
}

function restore_join_after_mail_failure(
    PDO $pdo,
    string $email,
    string $failedTokenHash,
    ?array $existing,
    ?int $mailEventId,
): void
{
    try {
        begin_immediate($pdo);
        if ($existing === null) {
            $statement = $pdo->prepare(
                'UPDATE entries
                 SET verify_token_hash = NULL, verify_expires_at = NULL, last_sent_at = NULL
                 WHERE email = :email AND verify_token_hash = :failed_hash AND verified_at IS NULL'
            );
            $statement->execute(['email' => $email, 'failed_hash' => $failedTokenHash]);
        } else {
            $statement = $pdo->prepare(
                'UPDATE entries
                 SET verify_token_hash = :old_hash,
                     verify_expires_at = :old_expires,
                     last_sent_at = :old_sent
                 WHERE id = :id AND verify_token_hash = :failed_hash AND verified_at IS NULL'
            );
            $statement->execute([
                'old_hash' => $existing['verify_token_hash'],
                'old_expires' => $existing['verify_expires_at'],
                'old_sent' => $existing['last_sent_at'],
                'id' => $existing['id'],
                'failed_hash' => $failedTokenHash,
            ]);
        }
        if ($mailEventId !== null) {
            $statement = $pdo->prepare('DELETE FROM mail_events WHERE id = :id');
            $statement->execute(['id' => $mailEventId]);
        }
        commit_transaction($pdo);
    } catch (Throwable $error) {
        rollback_transaction($pdo);
        error_log('Failed to restore verification token: ' . $error->getMessage());
    }
}

function verify_event_token(string $token): string
{
    if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        return 'invalid';
    }

    $pdo = db();
    $hash = hash('sha256', $token);
    $statement = $pdo->prepare(
        'SELECT id, verify_expires_at, verified_at
         FROM entries WHERE verify_token_hash = :token_hash LIMIT 1'
    );
    $statement->execute(['token_hash' => $hash]);
    $entry = $statement->fetch();
    if (!$entry) {
        return 'invalid';
    }
    if ($entry['verified_at'] !== null) {
        return 'already';
    }
    if ($entry['verify_expires_at'] === null || (string) $entry['verify_expires_at'] < db_time()) {
        return 'invalid';
    }

    $statement = $pdo->prepare(
        'UPDATE entries
         SET verified_at = :verified_at
         WHERE id = :id
           AND verified_at IS NULL
           AND verify_token_hash = :token_hash
           AND verify_expires_at >= :verified_at'
    );
    $statement->execute([
        'verified_at' => db_time(),
        'id' => $entry['id'],
        'token_hash' => $hash,
    ]);

    if ($statement->rowCount() === 1) {
        return 'verified';
    }

    $statement = $pdo->prepare('SELECT verified_at FROM entries WHERE id = :id');
    $statement->execute(['id' => $entry['id']]);
    $verifiedAt = $statement->fetchColumn();

    return $verifiedAt !== false && $verifiedAt !== null ? 'already' : 'invalid';
}

function draw_winner(): array
{
    if (!event_has_ended()) {
        throw new RuntimeException('이벤트가 종료된 후에만 추첨할 수 있습니다.');
    }

    $pdo = db();
    try {
        begin_immediate($pdo);
        $winner = $pdo->query(
            'SELECT id, email, verified_at FROM entries WHERE is_winner = 1 LIMIT 1'
        )->fetch();
        if ($winner) {
            rollback_transaction($pdo);
            throw new RuntimeException('이미 당첨자가 결정되어 다시 추첨할 수 없습니다.');
        }

        $entries = $pdo->query(
            'SELECT id, email
             FROM entries
             WHERE verified_at IS NOT NULL AND is_winner = 0
             ORDER BY id ASC'
        )->fetchAll();
        if ($entries === []) {
            rollback_transaction($pdo);
            throw new RuntimeException('추첨할 인증 완료 참여자가 없습니다.');
        }

        $winner = $entries[random_int(0, count($entries) - 1)];
        $statement = $pdo->prepare('UPDATE entries SET is_winner = 1 WHERE id = :id');
        $statement->execute(['id' => $winner['id']]);
        commit_transaction($pdo);

        return $winner;
    } catch (Throwable $error) {
        rollback_transaction($pdo);
        throw $error;
    }
}
