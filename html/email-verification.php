<?php if (!defined('domain_APP')) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($eventTitle) ?> 이메일 인증</title>
</head>
<body style="margin:0;padding:0;background:#f3f0e8;color:#17221c;font-family:Arial,'Noto Sans KR',sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f3f0e8;">
    <tr>
        <td align="center" style="padding:40px 16px;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background:#fffdf8;border:1px solid #d9d7cf;">
                <tr>
                    <td style="padding:28px 36px;border-bottom:1px solid #e4e1d9;">
                        <span style="font-size:24px;font-weight:700;letter-spacing:-1px;">domain<span style="color:#ff5b35;">.top</span></span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:48px 36px 24px;">
                        <p style="margin:0 0 14px;color:#ff5b35;font-size:12px;font-weight:700;letter-spacing:1.4px;">EMAIL VERIFICATION</p>
                        <h1 style="margin:0 0 22px;font-size:30px;line-height:1.35;letter-spacing:-1.5px;">이메일 인증을<br>완료해 주세요.</h1>
                        <p style="margin:0;color:#69736d;font-size:15px;line-height:1.8;">
                            <?= h($eventTitle) ?>에 참여해 주셔서 감사합니다.<br>
                            아래 버튼을 누르면 추첨 대상 등록이 완료됩니다.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:8px 36px 30px;">
                        <a href="<?= h($verifyUrl) ?>" target="_blank" style="display:block;padding:17px 22px;background:#ff5b35;color:#ffffff;text-align:center;text-decoration:none;font-size:15px;font-weight:700;">
                            이메일 인증 완료하기&nbsp;&nbsp;↗
                        </a>
                    </td>
                </tr>
                <tr>
                    <td style="padding:0 36px 42px;">
                        <div style="padding:18px;background:#f3f0e8;color:#69736d;font-size:12px;line-height:1.7;">
                            인증 링크는 <?= (int) $expiresHours ?>시간 동안 유효합니다.<br>
                            버튼이 열리지 않으면 아래 주소를 브라우저에 붙여 넣어 주세요.
                            <p style="margin:9px 0 0;word-break:break-all;color:#17221c;"><?= h($verifyUrl) ?></p>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:26px 36px;background:#17221c;color:#b9c2bc;font-size:11px;line-height:1.7;">
                        <span style="display:block;margin-bottom:5px;color:#ff5b35;font-size:10px;font-weight:700;letter-spacing:1.2px;">HOSTED BY</span>
                        <a href="<?= h(config('event.organizer_url')) ?>" style="display:inline-block;margin-bottom:14px;color:#ffffff;text-decoration:none;font-size:19px;font-weight:700;letter-spacing:-0.5px;">
                            <?= h(config('event.organizer_name')) ?>&nbsp;↗
                        </a>
                        <br>
                        본인이 신청하지 않았다면 이 이메일을 무시해 주세요.<br>
                        © <?= date('Y') ?> domain.com
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
