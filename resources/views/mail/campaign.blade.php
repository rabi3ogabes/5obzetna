<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;background:#f2f3f5;font-family:Tahoma,Arial,sans-serif;color:#1d2330">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f3f5;padding:24px 0">
<tr><td align="center">
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden">
        <tr><td style="background:#0b0d12;padding:20px 24px;color:#fff;font-size:22px;font-weight:bold">
            <a href="{{ url('/') }}" style="color:#fff;text-decoration:none"><span style="color:#e11d48">▶</span> {{ $siteName }}</a>
        </td></tr>
        <tr><td style="padding:24px;font-size:16px;line-height:1.7">{!! $body !!}</td></tr>
        <tr><td style="padding:16px 24px;background:#fafafa;color:#6b7280;font-size:12px;text-align:center">
            {{ __('You receive this email because you subscribed on :site.', ['site' => $siteName]) }}<br>
            <a href="{{ $unsubscribeUrl }}" style="color:#6b7280">{{ __('Unsubscribe') }}</a>
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
