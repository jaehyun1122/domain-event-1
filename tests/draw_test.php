<?php

declare(strict_types=1);

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'domain-draw-test-' . bin2hex(random_bytes(5));
mkdir($directory, 0770, true);
$configPath = $directory . DIRECTORY_SEPARATOR . 'config.php';
$configuration = [
    'app_url' => 'https://domain.test',
    'timezone' => 'Asia/Seoul',
    'database' => $directory . DIRECTORY_SEPARATOR . 'test.sqlite',
    'event' => [
        'title' => 'test',
        'description' => 'test',
        'ends_at' => '2000-01-01 00:00:00',
        'verify_ttl' => 86400,
        'resend_cooldown' => 300,
        'organizer_name' => 'svsvo.com',
        'organizer_url' => 'https://svsvo.com',
        'promotion_name' => 'DevChat',
        'promotion_url' => 'https://chat.svsvo.com/svsvo',
    ],
    'mail' => [
        'host' => 'localhost', 'port' => 1025, 'encryption' => '',
        'username' => '', 'password' => '',
        'from_email' => 'event@domain.test', 'from_name' => 'test',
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

$statement = db()->prepare(
    'INSERT INTO entries (email, verified_at, created_at) VALUES (:email, :verified, :created)'
);
foreach (['one@example.com', 'two@example.com'] as $email) {
    $statement->execute(['email' => $email, 'verified' => db_time(), 'created' => db_time()]);
}

$winner = draw_winner();
if (!in_array($winner['email'], ['one@example.com', 'two@example.com'], true)) {
    throw new RuntimeException('FAIL: 인증 참여자가 당첨되지 않음');
}
if ((int) db()->query('SELECT COUNT(*) FROM entries WHERE is_winner = 1')->fetchColumn() !== 1) {
    throw new RuntimeException('FAIL: 당첨자 수가 1명이 아님');
}

try {
    draw_winner();
    throw new RuntimeException('FAIL: 재추첨이 허용됨');
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), '이미 당첨자')) {
        throw $error;
    }
}

echo "PASS: 종료 후 단일 당첨자 추첨 및 재추첨 차단\n";
