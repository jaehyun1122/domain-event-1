<?php

declare(strict_types=1);

return [
    'app_url' => 'https://domain.com',
    // null이면 현재 실행 경로에서 자동 감지합니다. 필요하면 '/domain-event-1'처럼 지정하세요.
    'base_path' => null,
    'timezone' => 'Asia/Seoul',

    'database' => __DIR__ . '/data/database.sqlite',

    'event' => [
        'title' => 'domain.com 도메인 양도 이벤트',
        'description' => '기억하기 좋은 도메인 domain.com의 새 주인을 찾습니다. 이메일 인증을 완료하면 추첨 대상에 등록됩니다.',
        'ends_at' => '2026-07-31 23:59:59',
        'verify_ttl' => 86400,
        'resend_cooldown' => 300,
        'organizer_name' => 'svsvo.com',
        'organizer_url' => 'https://svsvo.com',
        'promotion_name' => 'DevChat',
        'promotion_url' => 'https://chat.svsvo.com/svsvo',
    ],

    'mail' => [
        'host' => 'smtp.example.com',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '',
        'password' => '',
        'from_email' => 'event@domain.com',
        'from_name' => 'domain.com 이벤트',
    ],

    'admin' => [
        // 운영 전에 반드시 변경하세요.
        'password' => 'change-me',
    ],

    'security' => [
        // IP 원문은 저장하지 않고 이 키로 HMAC 해시합니다. 운영 전에 임의의 긴 문자열로 변경하세요.
        'ip_hash_key' => 'change-this-to-a-random-long-string',
        'join_rate_limit' => [
            'burst_max' => 5,
            'burst_window' => 60,
            'hourly_distinct_emails' => 3,
            'daily_max' => 10,
        ],
    ],
];
