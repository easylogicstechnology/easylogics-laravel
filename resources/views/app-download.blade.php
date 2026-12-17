<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Download ELT Society App - Easy Logics Technology</title>
    <meta name="description" content="Download the free ELT Society Android app: bills, receipts, Pay Now, notices, complaints, visitors and gate pass for your housing society.">
    <meta property="og:title" content="ELT Society App - free download">
    <meta property="og:description" content="Bills, receipts, Pay Now, visitors and gate pass for your housing society.">
    <meta property="og:image" content="{{ $app['qrPng'] }}">
    <meta name="theme-color" content="#0A2A6E">
    <link rel="icon" type="image/png" href="{{ asset('images/elt-app-icon.png') }}">
    <link href="//maxcdn.bootstrapcdn.com/font-awesome/4.2.0/css/font-awesome.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@600;700;800&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:Inter,-apple-system,'Segoe UI',Roboto,sans-serif;color:#0F1B33;min-height:100vh;
            background:radial-gradient(1000px 500px at 50% -10%,rgba(158,221,242,.45),transparent 60%),linear-gradient(180deg,#EEF4FC,#FFFFFF 60%)}
        .dl-wrap{max-width:1120px;margin:0 auto;padding:22px 20px 60px}
        .dl-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:22px}
        .dl-brand{display:inline-flex;align-items:center;gap:10px;text-decoration:none;background:#fff;border-radius:14px;padding:5px 14px 5px 6px;box-shadow:0 4px 0 #F5A300,0 12px 22px -12px rgba(3,26,82,.4)}
        .dl-brand img{height:34px;width:auto}
        .dl-brand span{font:800 16px Poppins,sans-serif;color:#0A2A6E}
        .dl-home{font:600 14px Inter,sans-serif;color:#0A33A0;text-decoration:none}
        .dl-help{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px;margin-top:34px}
        .dl-box{background:#fff;border-radius:22px;padding:22px;box-shadow:0 6px 0 #D3DCEC,0 18px 34px rgba(3,26,82,.08)}
        .dl-box h2{font:700 15px Poppins,sans-serif;color:#031A52;margin-bottom:10px;display:flex;align-items:center;gap:10px}
        .dl-box h2 i{width:32px;height:32px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;background:#FFF1D6;color:#A35F00;box-shadow:0 3px 0 #F3D9A8}
        .dl-box ol,.dl-box ul{padding-left:20px;font-size:14px;line-height:1.7;color:#33475b}
        .dl-box p{font-size:14px;line-height:1.6;color:#33475b}
        .dl-box a{color:#0A33A0;font-weight:600}
        .dl-wait{margin-top:18px;background:#FFF7E0;border:1px solid #F0DC9C;color:#7A5800;padding:12px 16px;border-radius:14px;font-size:14px;text-align:center}
        .dl-foot{text-align:center;color:#6b7c8f;font-size:12px;margin-top:30px}
    </style>
</head>
<body>
<div class="dl-wrap">
    <div class="dl-top">
        <a class="dl-brand" href="{{ url('/') }}"><img src="{{ asset('images/elt-app-logo.png') }}" alt="ELT"><span>ELT Society</span></a>
        <a class="dl-home" href="{{ url('/') }}"><i class="fa fa-arrow-left"></i> Home</a>
    </div>

    @include('partials.app-qr-card', ['aqHeading' => 'h1'])

    @unless($app['ready'])
        <div class="dl-wait"><i class="fa fa-clock-o"></i> The app file will be available here shortly. Meanwhile you can use the <a href="{{ url('/elt-app/') }}">ELT Society web app</a> in your phone browser.</div>
    @endunless

    <div class="dl-help">
        <section class="dl-box">
            <h2><i class="fa fa-list-ol"></i>How to install</h2>
            <ol>
                <li>Tap <b>Download for Android</b>. If Chrome asks, tap <b>Download anyway</b>.</li>
                <li>Open the downloaded file <b>ELT-Society.apk</b>.</li>
                <li>If the phone asks, allow <b>Install unknown apps</b> for Chrome / Files.</li>
                <li>If Play Protect shows a message, tap <b>More details &rarr; Install anyway</b>.</li>
                <li>Open the app and log in with your mobile number or e-mail.</li>
            </ol>
        </section>
        <section class="dl-box">
            <h2><i class="fa fa-key"></i>How to log in</h2>
            <ul>
                <li><b>Member:</b> your mobile number or e-mail registered with the society &rarr; enter the 6-digit code you receive.</li>
                <li><b>Security guard / committee:</b> use the login given by your society office.</li>
                <li>No code? Ask your society office to check your mobile number or e-mail.</li>
            </ul>
        </section>
        <section class="dl-box">
            <h2><i class="fa fa-shield"></i>Is it safe?</h2>
            <p>Yes. This is the official app of Easy Logics Technology for your housing society. It is not on the Play Store yet, so Android shows a warning for any app installed from a website &mdash; that is normal.</p>
            @if($app['old'])
                <p style="margin-top:10px">Very old phone and the app does not install? <a href="{{ $app['apkUrl'] }}?old=1">Download the 32-bit version</a>.</p>
            @endif
        </section>
    </div>
    <p class="dl-foot">&copy; {{ date('Y') }} Easy Logics Technology &middot; ELT Society App</p>
</div>
</body>
</html>
