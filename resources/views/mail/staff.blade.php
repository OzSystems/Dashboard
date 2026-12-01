<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $email->subject }}</title>
    <style>
        .content p { margin: 0 0 16px; }
        .content h1, .content h2, .content h3 { margin: 24px 0 12px; line-height: 1.3; color: #0a0f1c; }
        .content a { color: #0a8a68; }
        .content ul, .content ol { margin: 0 0 16px; padding-left: 24px; }
        .content img { max-width: 100%; }
    </style>
</head>
<body style="margin:0;padding:0;background:#eef2fb;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2fb;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden;font-family:Inter,Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1b2438;">
                <tr>
                    <td style="background:#060a13;">
                        <img src="{{ $preview ? asset('img/brand/email-banner.png') : $message->embed(public_path('img/brand/email-banner.png')) }}" width="600" alt="OzSystems" style="display:block;width:100%;height:auto;color:#eef2fb;">
                    </td>
                </tr>
                <tr>
                    <td class="content" style="padding:32px;">
                        <p style="margin:0 0 16px;">Hello {{ $firstName }},</p>
                        {{ $html }}
                    </td>
                </tr>
            </table>
            <p style="margin:16px 0 0;font-family:Inter,Arial,Helvetica,sans-serif;font-size:13px;color:#677490;">
                OzSystems @if ($unsubscribeUrl) &middot; <a href="{{ $unsubscribeUrl }}" style="color:#677490;">Unsubscribe</a> @endif
            </p>
        </td>
    </tr>
</table>
</body>
</html>
