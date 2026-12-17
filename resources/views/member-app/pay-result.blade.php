<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<style>body{font-family:system-ui,Arial,sans-serif;background:#F4F6FA;color:#1B2330;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;text-align:center}
.c{background:#fff;border-radius:20px;padding:28px 22px;max-width:360px;margin:16px;box-shadow:0 12px 40px rgba(19,41,75,.12)}
.i{width:64px;height:64px;border-radius:50%;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;font-size:34px;color:#fff}
h1{font-size:20px;margin:6px 0}p{color:#5B6474;line-height:1.5}</style></head>
<body><div class="c">
<img src="{{ asset('images/elt-app-logo.png') }}" alt="ELT" style="height:54px;width:auto;margin:0 auto 14px;display:block">
<div class="i" style="background:{{ $ok ? '#15803D' : '#B45309' }}">{!! $ok ? '&#10003;' : '!' !!}</div>
<h1>{{ $title }}</h1><p>{{ $text }}</p>
<p style="font-size:13px">You can close this page and go back to the ELT Society app.</p>
</div></body></html>
