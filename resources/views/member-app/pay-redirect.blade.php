<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
{{-- TrustPe needs a Referer header ("https://societynew.in/"); the server sends Referrer-Policy: same-origin, which stops the browser sending it --}}
<meta name="referrer" content="origin">
<title>Opening TrustPe…</title>
<style>body{font-family:system-ui,Arial,sans-serif;background:#13294B;color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;text-align:center}
.b{padding:24px}.s{width:42px;height:42px;border:4px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:r 1s linear infinite;margin:0 auto 16px}
@keyframes r{to{transform:rotate(360deg)}}button{margin-top:18px;padding:12px 22px;border:0;border-radius:10px;background:#B0175E;color:#fff;font-size:15px}</style></head>
<body><div class="b"><div class="s"></div>
<div style="font-size:18px;font-weight:700">Opening secure payment</div>
<div style="opacity:.8;margin-top:6px">Rs. {{ number_format($amount, 2) }} · TrustPe</div>
<form method="post" name="payment" action="{{ $form['action'] }}">
    <input type="hidden" name="encryptReq" value="{{ $form['encryptReq'] }}">
    <input type="hidden" name="checkSum" value="{{ $form['checkSum'] }}">
    <input type="hidden" name="mid" value="{{ $form['mid'] }}">
    <noscript><button type="submit">Continue to payment</button></noscript>
</form></div>
<script>document.payment.submit();</script>
</body></html>
