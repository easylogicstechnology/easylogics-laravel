{{-- ELT Society app download link e-mail (13-12-2026). Tables + inline styles so it looks right in Gmail / Outlook / phone mail apps. --}}
@php
    $qrSrc = (empty($preview) && isset($message) && is_file($qrPath)) ? $message->embed($qrPath) : $qrUrl;
    $first = trim(preg_replace('/^(mr|mrs|ms|dr|shri|smt)\.?\s+/i', '', $memberName)) ?: 'Member';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ELT Society App</title>
</head>
<body style="margin:0;padding:0;background:#EEF2F8;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">Download the free ELT Society app: bills, receipts, Pay Now, visitors and gate pass.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#EEF2F8" style="background:#EEF2F8;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;">

    {{-- header --}}
    <tr><td bgcolor="#0A2A6E" style="background:#0A2A6E;background-image:linear-gradient(150deg,#1B4C9A 0%,#0A2A6E 50%,#070F22 100%);border-radius:22px 22px 0 0;padding:30px 28px 26px;text-align:center;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center"><tr>
            <td bgcolor="#FFFFFF" style="background:#ffffff;border-radius:16px;padding:8px 14px;border-bottom:4px solid #F5A300;">
                <img src="{{ $logoUrl }}" width="72" alt="ELT" style="display:block;width:72px;height:auto;border:0;">
            </td>
        </tr></table>
        <div style="color:#FFC61E;font-size:12px;font-weight:700;letter-spacing:2px;text-transform:uppercase;margin-top:18px;">ELT Society App &middot; Android</div>
        <div style="color:#ffffff;font-size:28px;line-height:1.2;font-weight:800;margin-top:8px;">Your society in your pocket</div>
        @if($societyName)
            <div style="color:#C9D6F0;font-size:14px;margin-top:8px;">{{ $societyName }}</div>
        @endif
    </td></tr>

    {{-- body --}}
    <tr><td bgcolor="#FFFFFF" style="background:#ffffff;padding:28px 28px 8px;">
        <p style="margin:0 0 12px;font-size:16px;color:#0F1B33;">Dear {{ $first }},{{ $flatNo !== '' ? ' (Flat ' . $flatNo . ')' : '' }}</p>
        <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#33475B;">
            Your society now has the free <b>ELT Society app</b>. See your bills and receipts, pay maintenance online with <b>Pay Now</b>,
            read notices, raise complaints and approve visitors at the gate &mdash; right from your phone.
        </p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td align="center" style="padding:6px 0 22px;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                        <td bgcolor="#F7941D" style="background:#F7941D;background-image:linear-gradient(135deg,#FFC61E,#F7941D 60%,#EA6A25);border-radius:14px;border-bottom:5px solid #9A4E00;">
                            <a href="{{ $pageUrl }}" target="_blank" style="display:inline-block;padding:16px 34px;font-size:18px;font-weight:800;color:#2A1600;text-decoration:none;">&#11015;&nbsp; Download the app</a>
                        </td>
                    </tr></table>
                    <div style="font-size:12px;color:#6B7C8F;margin-top:10px;">Free &middot; Android &middot; no Play Store needed</div>
                </td>
            </tr>
        </table>

        {{-- QR --}}
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F3F7FD" style="background:#F3F7FD;border-radius:18px;">
            <tr>
                <td width="190" align="center" valign="middle" style="padding:18px 8px 18px 18px;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                        <td bgcolor="#FFFFFF" style="background:#ffffff;border-radius:16px;padding:10px;border:1px solid #DCE4F1;border-bottom:6px solid #B4C1DB;">
                            <img src="{{ $qrSrc }}" width="150" height="150" alt="QR code to download the ELT Society app" style="display:block;width:150px;height:150px;border:0;">
                        </td>
                    </tr></table>
                </td>
                <td valign="middle" style="padding:18px 18px 18px 8px;">
                    <div style="font-size:15px;font-weight:800;color:#0A2A6E;margin-bottom:6px;">Reading this on a computer?</div>
                    <div style="font-size:14px;line-height:1.55;color:#33475B;">Open the <b>camera</b> on your phone and point it at this QR code. Tap the link that appears to download the app.</div>
                </td>
            </tr>
        </table>

        {{-- steps --}}
        <div style="font-size:15px;font-weight:800;color:#031A52;margin:24px 0 10px;">Install in 3 easy steps</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            @foreach ([
                ['#F7941D', 'Tap <b>Download the app</b> (or scan the QR code). If Chrome asks, tap <b>Download anyway</b>.'],
                ['#D21774', 'Open the file <b>ELT-Society.apk</b> and tap <b>Install</b>. If asked, allow <b>Install unknown apps</b>. If Play Protect shows a message, tap <b>More details &rarr; Install anyway</b>.'],
                ['#2C6CD6', 'Open the app &rarr; <b>Member Login</b> &rarr; enter your <b>mobile number or e-mail</b> registered with the society &rarr; type the 6-digit code you receive.'],
            ] as $i => [$col, $txt])
            <tr>
                <td width="40" valign="top" style="padding:0 0 12px;">
                    <div style="width:30px;height:30px;line-height:30px;border-radius:10px;background:{{ $col }};color:#ffffff;font-weight:800;font-size:14px;text-align:center;">{{ $i + 1 }}</div>
                </td>
                <td valign="top" style="padding:4px 0 12px;font-size:14px;line-height:1.55;color:#33475B;">{!! $txt !!}</td>
            </tr>
            @endforeach
        </table>

        <p style="margin:8px 0 22px;font-size:13px;line-height:1.55;color:#6B7C8F;">
            This is the official app of Easy Logics Technology for your housing society. It is not on the Play Store yet, so Android shows a warning for any app
            installed from a website &mdash; that is normal. If the button does not work, copy this link into your phone browser:<br>
            <a href="{{ $pageUrl }}" style="color:#0A33A0;word-break:break-all;">{{ $pageUrl }}</a>
        </p>
    </td></tr>

    {{-- footer --}}
    <tr><td bgcolor="#F7F9FD" style="background:#F7F9FD;border-radius:0 0 22px 22px;padding:16px 28px 20px;text-align:center;border-top:1px solid #E3E9F3;">
        <div style="font-size:12px;color:#6B7C8F;line-height:1.6;">
            Sent by {{ $societyName ?: 'your society' }} through ELT Society &middot; Easy Logics Technology<br>
            You get this e-mail because this address is registered for your flat with the society.
        </div>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
