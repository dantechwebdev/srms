<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset your {{ $schoolName }} password</title>
</head>
<body style="margin:0;padding:0;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8fafc;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:32px;">
                    <tr>
                        <td>
                            @if (!empty($logoUrl))
                                <img src="{{ $logoUrl }}" alt="{{ $schoolName }}" style="max-height:48px;margin-bottom:16px;">
                            @endif
                            <h1 style="margin:0 0 8px;font-size:20px;font-weight:600;">Reset your password</h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">
                                Hello {{ $recipientName }}, we received a request to reset the password
                                for your {{ $schoolName }} account. Choose a new password using the button below.
                            </p>
                            <p style="margin:0 0 24px;">
                                <a href="{{ $resetUrl }}"
                                   style="display:inline-block;background-color:#1d4ed8;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 24px;border-radius:8px;">
                                    Reset password
                                </a>
                            </p>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">
                                This link expires in {{ $expireMinutes }} minutes and can be used once.
                                If you did not request a password reset, you can ignore this email —
                                your password will not change.
                            </p>
                            <p style="margin:0;font-size:12px;line-height:1.6;color:#94a3b8;word-break:break-all;">
                                If the button does not work, copy this link into your browser:<br>
                                {{ $resetUrl }}
                            </p>
                        </td>
                    </tr>
                </table>
                <p style="margin:16px 0 0;font-size:12px;color:#94a3b8;">{{ $schoolName }}</p>
            </td>
        </tr>
    </table>
</body>
</html>
