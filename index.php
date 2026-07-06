<?php

declare(strict_types=1);

require_once __DIR__ . '/app/event.php';

$endsAt = new DateTimeImmutable(
    (string) config('event.ends_at'),
    new DateTimeZone((string) config('timezone')),
);
$ended = event_has_ended();
$participantCount = (int) db()->query(
    'SELECT COUNT(*) FROM entries WHERE verified_at IS NOT NULL'
)->fetchColumn();

header('Content-Type: text/html; charset=UTF-8');
require __DIR__ . '/html/index.php';

