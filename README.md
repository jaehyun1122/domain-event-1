# domain.com 도메인 양도 이벤트

PHP 8.3, SQLite, PHPMailer로 동작하는 이메일 인증형 이벤트 사이트입니다.

## 폴더 구조

```text
/
├── app/                    # DB, 이벤트, 관리자 로직
│   ├── bootstrap.php
│   ├── event.php
│   └── admin.php
├── html/                   # 화면 및 이메일 HTML 템플릿
│   ├── index.php
│   ├── verify.php
│   ├── admin.php
│   └── email-verification.php
├── api/
│   └── join.php
├── assets/                 # CSS, AJAX JavaScript
├── data/                   # SQLite와 관리자 세션
├── deploy/                 # Nginx 설정 예시
├── index.php               # 공개 진입점
├── verify.php
├── status.php
└── config.php
```

## 설치

```bash
composer install --no-dev --optimize-autoloader
cp config.example.php config.php
```

`config.php`에서 다음 값을 운영 환경에 맞게 변경합니다.

- `app_url` — 하위 폴더에 설치하면 `https://site.test/domain-event-1`처럼 전체 경로를 포함
- `base_path` — 기본값 `null`은 `/domain-event-1` 같은 실행 경로를 자동 감지하며, 서버 환경상 감지가 안 될 때만 직접 지정
- SMTP 호스트, 포트, 암호화 방식, 계정과 발신자
- `admin.password` 평문 관리자 비밀번호
- `security.ip_hash_key` — IP 발송 제한 기록을 익명화하는 임의의 긴 문자열

## 이메일 발송 제한

같은 IP에서 발생하는 무작위 이메일 발송을 다음 기본값으로 제한합니다.

- 1분 동안 최대 5회
- 1시간 동안 서로 다른 이메일 최대 3개
- 24시간 동안 최대 10회

값은 `config.php`의 `security.join_rate_limit`에서 조정할 수 있습니다. IP 원문은 저장하지 않고 HMAC 해시만 48시간 보관하며, SMTP 발송 실패는 제한 횟수에서 자동으로 제외됩니다. 리버스 프록시나 CDN을 사용한다면 웹서버에서 신뢰할 수 있는 실제 클라이언트 IP가 `REMOTE_ADDR`에 설정되도록 구성하세요.

PHP-FPM 사용자가 `data/` 디렉터리에 쓰기 권한을 가져야 합니다. 첫 요청에서 SQLite 테이블과 인덱스가 자동 생성됩니다.

## Nginx

[`deploy/nginx-domain.conf`](deploy/nginx-domain.conf)를 서버 환경에 맞게 적용합니다. `app/`, `html/`, `data/`, `vendor/`, `config.php`는 외부에서 직접 접근할 수 없어야 합니다.

## 운영 경로

- `/` — AJAX 이벤트 참여
- `/api/join.php` — 참여 API
- `/verify.php?token=...` — 이메일 인증
- `/status.php` — 관리자 로그인 및 이벤트 관리

하위 폴더 설치 시에도 위 경로 앞에 설치 경로가 자동으로 붙습니다. 예: `/domain-event-1/status.php`.

## 검사

```bash
php tests/event_test.php
php tests/draw_test.php
```

운영 전 실제 SMTP 계정으로 HTML 이메일의 버튼과 텍스트 대체 본문을 모두 확인하세요.
