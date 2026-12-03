<?php
/**
 * Password reset email (HTML).
 *
 * @var string $siteName
 * @var string $userName
 * @var string $resetUrl
 * @var int    $minutes
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Reset your <?= esc($siteName) ?> password</title>
</head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">
        <tr>
            <td style="padding:32px;">
                <p style="margin:0 0 16px;font-size:18px;font-weight:bold;"><?= esc($siteName) ?></p>
                <p style="margin:0 0 16px;font-size:15px;line-height:1.6;">Hello <?= esc($userName) ?>,</p>
                <p style="margin:0 0 24px;font-size:15px;line-height:1.6;">
                    We received a request to reset your password. Click the button below to choose a new one.
                    This link expires in <?= esc((string) $minutes) ?> minutes and can be used once.
                </p>
                <p style="margin:0 0 24px;">
                    <a href="<?= esc($resetUrl, 'attr') ?>" style="display:inline-block;padding:12px 20px;background:#002970;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;">Reset password</a>
                </p>
                <p style="margin:0 0 8px;font-size:13px;color:#475569;">If the button does not work, copy this link into your browser:</p>
                <p style="margin:0 0 24px;font-size:13px;word-break:break-all;"><?= esc($resetUrl) ?></p>
                <p style="margin:0;font-size:13px;color:#64748b;">If you did not request a password reset, you can safely ignore this email.</p>
            </td>
        </tr>
    </table>
</body>
</html>
