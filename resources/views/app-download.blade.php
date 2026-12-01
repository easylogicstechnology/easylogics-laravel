<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Download ELT Society App - Easy Logics Technology</title>
    <link rel="icon" type="image/png" href="{{ asset('images/fvcon.png') }}">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Inter, -apple-system, 'Segoe UI', Roboto, sans-serif; background: #eef2f7; color: #1f2d3d; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #fff; max-width: 440px; width: 100%; border-radius: 16px; box-shadow: 0 10px 30px rgba(20,40,80,.12); overflow: hidden; }
        .head { background: #13294B; color: #fff; padding: 26px 24px; text-align: center; }
        .head img { width: 72px; height: 72px; border-radius: 16px; background: #fff; padding: 6px; }
        .head h1 { font-size: 22px; margin-top: 12px; }
        .head p { opacity: .8; font-size: 14px; margin-top: 4px; }
        .body { padding: 22px 24px 26px; }
        .btn { display: block; text-align: center; background: #0f9d58; color: #fff; text-decoration: none; font-weight: 700; font-size: 17px; padding: 15px; border-radius: 12px; }
        .meta { text-align: center; color: #6b7c8f; font-size: 13px; margin-top: 8px; }
        .wait { background: #fff7e0; border: 1px solid #f0dc9c; color: #7a5800; padding: 12px; border-radius: 10px; font-size: 14px; text-align: center; }
        h2 { font-size: 15px; margin: 22px 0 8px; }
        ol { padding-left: 20px; font-size: 14px; line-height: 1.6; color: #33475b; }
        .note { font-size: 12px; color: #6b7c8f; margin-top: 14px; line-height: 1.5; }
    </style>
</head>
<body>
<div class="card">
    <div class="head">
        <img src="{{ asset('images/fvcon.png') }}" alt="ELT">
        <h1>ELT Society App</h1>
        <p>Bills · Ledger · Receipts · Visitors · Complaints</p>
    </div>
    <div class="body">
        @if ($ready)
            <a class="btn" href="{{ route('app.download.apk') }}">&#11015; Download for Android</a>
            <div class="meta">{{ $sizeMb }} MB · updated {{ $updated }}</div>
        @else
            <div class="wait">The app will be available here shortly.</div>
        @endif

        <h2>How to install</h2>
        <ol>
            <li>Tap <b>Download for Android</b>. If Chrome asks, tap <b>Download anyway</b>.</li>
            <li>Open the downloaded file <b>ELT-Society.apk</b>.</li>
            <li>If the phone asks, allow <b>Install unknown apps</b> for Chrome.</li>
            <li>If Play Protect shows a message, tap <b>More details &rarr; Install anyway</b>.</li>
            <li>Open the app and log in with your mobile number or e-mail.</li>
        </ol>
        <p class="note">This is the official app of Easy Logics Technology for your housing society. It is not on the Play Store yet, so Android shows a warning for any app installed from a website - that is normal.</p>
    </div>
</div>
</body>
</html>
