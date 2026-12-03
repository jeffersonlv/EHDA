@php
    $tones = ['danger' => '#b42318', 'warning' => '#b54708', 'neutral' => '#475467'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('digest.mail.subject', ['date' => $digest['date']->format('d/m/Y')]) }}</title></head>
<body style="margin:0;padding:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1d2939;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;">
<tr><td style="padding:24px 24px 8px 24px;">
    <p style="margin:0 0 12px 0;font-size:16px;">{{ __('digest.mail.greeting', ['name' => $name]) }}</p>
    <p style="margin:0;font-size:14px;color:#475467;">{{ __('digest.mail.intro', ['date' => $digest['date']->format('d/m/Y')]) }}</p>
</td></tr>
@if ($digest['summary'] !== [])
<tr><td style="padding:16px 24px 0 24px;">
    <h2 style="margin:0 0 8px 0;font-size:15px;">{{ __('digest.mail.summary') }}</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        @foreach ($digest['summary'] as $row)
            <tr>
                <td style="padding:6px 0;border-top:1px solid #eaecf0;font-size:14px;">{{ $row['label'] }}@if ($row['hint'])<br><span style="font-size:12px;color:#667085;">{{ $row['hint'] }}</span>@endif</td>
                <td align="right" style="padding:6px 0 6px 12px;border-top:1px solid #eaecf0;font-size:16px;font-weight:bold;white-space:nowrap;">{{ $row['value'] }}</td>
            </tr>
        @endforeach
    </table>
</td></tr>
@endif
@if ($digest['alerts'] !== [])
<tr><td style="padding:16px 24px 0 24px;">
    <h2 style="margin:0 0 8px 0;font-size:15px;">{{ __('digest.mail.attention') }}</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        @foreach ($digest['alerts'] as $alert)
            <tr><td style="padding:8px 0;border-top:1px solid #eaecf0;font-size:14px;">
                <span style="font-size:11px;font-weight:bold;text-transform:uppercase;color:{{ $tones[$alert['tone']] ?? $tones['neutral'] }};">{{ $alert['tag'] }}</span><br>
                <a href="{{ $alert['href'] }}" style="color:#1d2939;font-weight:bold;text-decoration:underline;">{{ $alert['title'] }}</a>
                @if ($alert['detail'] !== '')<br><span style="font-size:13px;color:#475467;">{{ $alert['detail'] }}</span>@endif
            </td></tr>
        @endforeach
    </table>
</td></tr>
@endif
<tr><td style="padding:24px;">
    <p style="margin:0 0 12px 0;font-size:12px;line-height:1.5;color:#667085;">{{ __('digest.mail.why') }}</p>
    <p style="margin:0;font-size:12px;"><a href="{{ $digest['preferences'] }}" style="color:#475467;">{{ __('digest.mail.preferences') }}</a> &middot; <a href="{{ $digest['unsubscribe'] }}" style="color:#475467;">{{ __('digest.mail.unsubscribe') }}</a></p>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
