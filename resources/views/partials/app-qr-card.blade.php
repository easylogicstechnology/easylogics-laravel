{{--
    ELT Society app: 3D download card with QR code (13-12-2026).
    Used on the public home page, the society and member dashboards and /download-app.
    @include('partials.app-qr-card', ['aqInvite' => url|null, 'aqCompact' => bool, 'aqHeading' => 'h2'|'h3'])
    The QR (public/images/elt-app-qr.svg) opens https://societynew.in/download-app - checked with a QR decoder.
--}}
@php
    $aq = \App\Support\AppDownload::info();
    $aqTag = $aqHeading ?? 'h2';
    $aqId = 'aq' . substr(md5(uniqid('', true)), 0, 6);
    $aqHref = $aq['ready'] ? $aq['apkUrl'] : $aq['pageUrl'];
    $aqWa = 'https://wa.me/?text=' . rawurlencode("Download the ELT Society app for our society (bills, receipts, Pay Now, visitors and gate pass):\n" . $aq['pageUrl']);
@endphp
@once
<style>
/* ===== ELT app QR card - scoped to .aq ===== */
.aq{--aq-navy:#0A2A6E;--aq-deep:#070F22;--aq-or:#F7941D;--aq-yl:#FFC61E;--aq-mg:#D21774;position:relative;isolation:isolate;overflow:hidden;border-radius:30px;color:#fff;
  font-family:Inter,-apple-system,'Segoe UI',Roboto,sans-serif;display:grid;grid-template-columns:minmax(0,1.08fr) minmax(0,.92fr);gap:30px;align-items:center;padding:44px 48px;text-align:left;
  background:radial-gradient(700px 420px at 78% 40%,rgba(255,198,30,.20),transparent 60%),radial-gradient(900px 520px at 20% -10%,#2C4F86,transparent 60%),linear-gradient(150deg,#123A78 0%,#0A2A6E 45%,#070F22 100%);
  box-shadow:0 10px 0 #041235,0 30px 60px -20px rgba(3,18,60,.65)}
.aq *{box-sizing:border-box}
.aq::before{content:"";position:absolute;inset:0;z-index:-1;background-image:radial-gradient(rgba(255,255,255,.5) 1px,transparent 1.4px);background-size:26px 26px;opacity:.10;
  -webkit-mask-image:linear-gradient(90deg,#000,transparent 70%);mask-image:linear-gradient(90deg,#000,transparent 70%)}
.aq-dot{position:absolute;border-radius:50%;z-index:-1;animation:aqDrift 5s ease-in-out infinite}
.aq-dot.d1{width:9px;height:9px;left:6%;top:14%;background:var(--aq-yl);box-shadow:0 0 16px var(--aq-yl)}
.aq-dot.d2{width:7px;height:7px;right:7%;top:12%;background:var(--aq-or);animation-delay:-1.6s}
.aq-dot.d3{width:6px;height:6px;left:44%;bottom:10%;background:#9FB8E8;animation-delay:-3s}
.aq-dot.d4{width:8px;height:8px;right:12%;bottom:14%;background:#fff;opacity:.7;animation-delay:-2.2s}
.aq-eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--aq-yl);
  background:rgba(255,198,30,.12);border:1px solid rgba(255,198,30,.35);padding:6px 12px;border-radius:999px}
.aq-eyebrow i{font-size:15px}
.aq .aq-title{font-family:Poppins,Inter,sans-serif;font-size:clamp(26px,3.2vw,40px);line-height:1.12;font-weight:800;margin:16px 0 10px;color:#fff;letter-spacing:-.02em}
.aq .aq-title span{background:linear-gradient(90deg,var(--aq-yl),var(--aq-or) 55%,#FF6A3D);-webkit-background-clip:text;background-clip:text;color:transparent}
.aq-lead{font-size:16px;line-height:1.6;color:rgba(255,255,255,.82);margin:0 0 22px;max-width:520px}
.aq-actions{display:flex;flex-wrap:wrap;align-items:center;gap:12px 16px}
.aq-btn{position:relative;display:inline-flex;align-items:center;gap:10px;height:56px;padding:0 26px;border-radius:16px;font:800 17px Inter,sans-serif;text-decoration:none;cursor:pointer;border:0;
  color:#2A1600;background:linear-gradient(135deg,var(--aq-yl),var(--aq-or) 60%,#EA6A25);box-shadow:0 6px 0 #9A4E00,0 18px 30px -10px rgba(247,148,29,.7);transition:transform .15s,box-shadow .15s}
.aq-btn:hover{transform:translateY(-2px);box-shadow:0 8px 0 #9A4E00,0 22px 34px -10px rgba(247,148,29,.8);color:#2A1600}
.aq-btn:active{transform:translateY(5px);box-shadow:0 1px 0 #9A4E00,0 8px 16px -8px rgba(247,148,29,.6)}
.aq-btn i{font-size:22px}
.aq-btn::after{content:"";position:absolute;inset:0;border-radius:inherit;background:linear-gradient(105deg,transparent 35%,rgba(255,255,255,.55) 50%,transparent 65%);background-size:250% 100%;animation:aqShine 3.6s ease-in-out infinite;pointer-events:none}
.aq-btn.ghost{height:46px;font-size:14px;font-weight:700;color:#fff;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.28);box-shadow:0 4px 0 rgba(0,0,0,.35)}
.aq-btn.ghost::after{display:none}
.aq-btn.ghost:hover{background:rgba(255,255,255,.18);color:#fff}
.aq-btn.wa{background:linear-gradient(135deg,#2BD46B,#12A150);color:#fff;box-shadow:0 4px 0 #0B6E36}
.aq-meta{font-size:13px;color:rgba(255,255,255,.7);line-height:1.5}
.aq-meta b{color:#fff}
.aq-meta a{color:var(--aq-yl)}
.aq-steps{list-style:none;margin:26px 0 0;padding:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;max-width:560px}
.aq-steps li{display:flex;flex-direction:column;gap:8px;font-size:13px;line-height:1.45;color:rgba(255,255,255,.85);background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);
  border-radius:16px;padding:14px;box-shadow:0 4px 0 rgba(0,0,0,.25);transform:translateZ(0)}
.aq-steps b{width:30px;height:30px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;font:800 14px Poppins,sans-serif;color:#2A1600;
  background:linear-gradient(135deg,var(--aq-yl),var(--aq-or));box-shadow:0 3px 0 #9A4E00}
.aq-steps li:nth-child(2) b{background:linear-gradient(135deg,#FF5FA2,var(--aq-mg));color:#fff;box-shadow:0 3px 0 #6B0034}
.aq-steps li:nth-child(3) b{background:linear-gradient(135deg,#6FB6FF,#2C6CD6);color:#fff;box-shadow:0 3px 0 #123E86}
.aq-more{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}

/* --- 3D QR stage --- */
.aq-stage{position:relative;height:430px;display:flex;align-items:center;justify-content:center;perspective:1200px}
.aq-glow{position:absolute;width:340px;height:340px;border-radius:50%;background:radial-gradient(circle,rgba(255,198,30,.38),rgba(255,198,30,0) 65%);filter:blur(4px);animation:aqPulse 4s ease-in-out infinite}
.aq-orbit{position:absolute;left:50%;top:50%;border-radius:50%;border:2px solid;pointer-events:none;transform-style:preserve-3d}
.aq-orbit.o1{width:400px;height:400px;margin:-200px 0 0 -200px;border-color:rgba(247,148,29,.85) transparent rgba(247,148,29,.25) transparent;animation:aqSpin1 9s linear infinite}
.aq-orbit.o2{width:350px;height:350px;margin:-175px 0 0 -175px;border-color:transparent rgba(110,150,230,.9) transparent rgba(110,150,230,.3);animation:aqSpin2 12s linear infinite}
.aq-orbit::after{content:"";position:absolute;top:-6px;left:50%;width:11px;height:11px;margin-left:-5px;border-radius:50%;background:var(--aq-yl);box-shadow:0 0 14px var(--aq-yl)}
.aq-orbit.o2::after{background:#9FC1FF;box-shadow:0 0 14px #6E96E6;top:auto;bottom:-6px}
.aq-card{position:relative;z-index:2;width:290px;padding:18px 18px 14px;border-radius:30px;background:linear-gradient(160deg,#FFFFFF,#EEF3FB);transform-style:preserve-3d;
  transform:rotateY(-20deg) rotateX(12deg) rotateZ(1deg);animation:aqFloat 6s ease-in-out infinite;transition:transform .5s cubic-bezier(.2,.8,.2,1);
  box-shadow:1px 1px 0 #DCE4F1,2px 2px 0 #D3DCEC,3px 3px 0 #C9D4E7,4px 4px 0 #BFCBE2,5px 5px 0 #B4C1DB,6px 6px 0 #AAB8D5,7px 7px 0 #9FAECE,8px 8px 0 #95A5C8,
    14px 26px 40px -6px rgba(0,0,0,.55),0 0 0 1px rgba(255,255,255,.6) inset}
.aq-card::before{content:"";position:absolute;inset:0;border-radius:inherit;pointer-events:none;
  background:linear-gradient(115deg,rgba(255,255,255,0) 30%,rgba(255,255,255,.75) 45%,rgba(255,255,255,0) 60%);background-size:260% 100%;animation:aqSheen 5s ease-in-out infinite;mix-blend-mode:soft-light}
.aq-stage:hover .aq-card{animation-play-state:paused;transform:rotateY(0) rotateX(0) scale(1.05)}
.aq-qr{display:block;position:relative;border-radius:20px;overflow:hidden;background:#fff;box-shadow:0 0 0 1px #E3E9F3,0 3px 0 #E3E9F3 inset;line-height:0}
.aq-qr img.aq-code{display:block;width:100%;height:auto;image-rendering:pixelated;image-rendering:crisp-edges}
.aq-qr img.aq-logo{position:absolute;left:50%;top:50%;width:18%;height:auto;transform:translate(-50%,-50%)}
.aq-scan{position:absolute;left:6%;right:6%;top:6%;height:3px;border-radius:3px;background:linear-gradient(90deg,transparent,rgba(247,148,29,.9),transparent);
  box-shadow:0 0 14px 3px rgba(247,148,29,.45);animation:aqScan 2.8s ease-in-out infinite;opacity:.85}
.aq-corner{position:absolute;width:22px;height:22px;border:3px solid var(--aq-or);z-index:1}
.aq-corner.c1{left:5px;top:5px;border-right:0;border-bottom:0;border-radius:10px 0 0 0}
.aq-corner.c2{right:5px;top:5px;border-left:0;border-bottom:0;border-radius:0 10px 0 0}
.aq-corner.c3{left:5px;bottom:5px;border-right:0;border-top:0;border-radius:0 0 0 10px}
.aq-corner.c4{right:5px;bottom:5px;border-left:0;border-top:0;border-radius:0 0 10px 0}
.aq-cap{display:flex;align-items:center;justify-content:center;gap:8px;margin-top:12px;font:700 13px Inter,sans-serif;color:#0A2A6E;letter-spacing:.02em}
.aq-cap i{color:var(--aq-mg);font-size:15px}
.aq-floor{position:absolute;bottom:22px;left:50%;width:230px;height:26px;margin-left:-115px;border-radius:50%;background:radial-gradient(closest-side,rgba(0,0,0,.55),transparent);animation:aqFloor 6s ease-in-out infinite}
.aq-badge{position:absolute;z-index:3;display:flex;align-items:center;gap:8px;padding:9px 13px;border-radius:14px;font:700 12px Inter,sans-serif;color:#0A2A6E;background:#fff;
  box-shadow:0 5px 0 #C9D4E7,0 16px 26px -10px rgba(0,0,0,.5);animation:aqBob 5s ease-in-out infinite}
.aq-badge i{width:26px;height:26px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:13px}
.aq-badge.b1{left:2%;top:16%}.aq-badge.b1 i{background:linear-gradient(135deg,#2BD46B,#12A150)}
.aq-badge.b2{right:0;bottom:20%;animation-delay:-2.4s}.aq-badge.b2 i{background:linear-gradient(135deg,#FF5FA2,var(--aq-mg))}
.aq-mobile-tip{display:none}

/* compact (dashboards) */
.aq.aq-compact{padding:30px 34px;border-radius:24px;gap:20px}
.aq.aq-compact .aq-title{font-size:clamp(22px,2.4vw,30px);margin:12px 0 8px}
.aq.aq-compact .aq-lead{font-size:14.5px;margin-bottom:18px}
.aq.aq-compact .aq-stage{height:330px}
.aq.aq-compact .aq-card{width:220px;padding:14px 14px 10px;border-radius:24px}
.aq.aq-compact .aq-orbit.o1{width:310px;height:310px;margin:-155px 0 0 -155px}
.aq.aq-compact .aq-orbit.o2{width:270px;height:270px;margin:-135px 0 0 -135px}
.aq.aq-compact .aq-glow{width:260px;height:260px}
.aq.aq-compact .aq-badge{display:none}
.aq.aq-compact .aq-steps{margin-top:18px}

@media (max-width:900px){
  .aq{grid-template-columns:1fr;padding:32px 22px 26px;text-align:center}
  .aq-lead{margin-left:auto;margin-right:auto}
  .aq-actions,.aq-more{justify-content:center}
  .aq-steps{grid-template-columns:1fr;max-width:420px;margin-left:auto;margin-right:auto;text-align:left}
  .aq-steps li{flex-direction:row;align-items:center}
  .aq-steps b{flex:none}
  .aq-stage,.aq.aq-compact .aq-stage{order:-1;height:310px}
  .aq-card,.aq.aq-compact .aq-card{width:220px}
  .aq-orbit.o1,.aq.aq-compact .aq-orbit.o1{width:290px;height:290px;margin:-145px 0 0 -145px}
  .aq-orbit.o2,.aq.aq-compact .aq-orbit.o2{width:250px;height:250px;margin:-125px 0 0 -125px}
  .aq-badge{display:none}
  .aq-mobile-tip{display:block;margin:12px 0 0;font-size:13px;color:rgba(255,255,255,.75)}
}
@keyframes aqFloat{0%,100%{transform:rotateY(-20deg) rotateX(12deg) rotateZ(1deg) translateY(0)}50%{transform:rotateY(-8deg) rotateX(6deg) rotateZ(-1deg) translateY(-14px)}}
@keyframes aqFloor{0%,100%{transform:scale(1);opacity:.9}50%{transform:scale(.82);opacity:.55}}
@keyframes aqSpin1{from{transform:rotateX(72deg) rotateZ(0)}to{transform:rotateX(72deg) rotateZ(360deg)}}
@keyframes aqSpin2{from{transform:rotateX(64deg) rotateY(20deg) rotateZ(360deg)}to{transform:rotateX(64deg) rotateY(20deg) rotateZ(0)}}
@keyframes aqScan{0%{top:6%}50%{top:calc(94% - 3px)}100%{top:6%}}
@keyframes aqSheen{0%,55%{background-position:120% 0}100%{background-position:-120% 0}}
@keyframes aqShine{0%,60%{background-position:130% 0}100%{background-position:-130% 0}}
@keyframes aqPulse{0%,100%{transform:scale(1);opacity:.9}50%{transform:scale(1.12);opacity:.6}}
@keyframes aqDrift{0%,100%{transform:translate(0,0)}50%{transform:translate(6px,-10px)}}
@keyframes aqBob{0%,100%{transform:translateY(0)}50%{transform:translateY(-10px)}}
@media (prefers-reduced-motion:reduce){
  .aq *,.aq *::before,.aq *::after{animation:none!important}
  .aq-card{transform:rotateY(-12deg) rotateX(8deg)}
}
</style>
@endonce
<section class="aq{{ !empty($aqCompact) ? ' aq-compact' : '' }}" aria-labelledby="{{ $aqId }}">
    <span class="aq-dot d1"></span><span class="aq-dot d2"></span><span class="aq-dot d3"></span><span class="aq-dot d4"></span>
    <div class="aq-copy">
        <span class="aq-eyebrow"><i class="fa fa-android" aria-hidden="true"></i> ELT Society App &middot; Android</span>
        <{{ $aqTag }} class="aq-title" id="{{ $aqId }}">Your society in <span>your pocket</span></{{ $aqTag }}>
        <p class="aq-lead">Bills, receipts, Pay Now, notices, complaints, visitors and gate pass &mdash; all in the free ELT Society app. Scan the QR code with your phone camera, or tap Download.</p>
        <div class="aq-actions">
            <a class="aq-btn" href="{{ $aqHref }}" @if($aq['ready']) download @endif><i class="fa fa-download" aria-hidden="true"></i> Download for Android</a>
            <div class="aq-meta">
                @if($aq['ready'])
                    <b>{{ $aq['sizeMb'] }} MB</b> &middot; updated {{ $aq['updated'] }}<br>Free &middot; no Play Store needed
                @else
                    Free &middot; no Play Store needed<br><a href="{{ $aq['pageUrl'] }}">Install steps</a>
                @endif
            </div>
        </div>
        <p class="aq-mobile-tip"><i class="fa fa-mobile" aria-hidden="true"></i> On this phone? Just tap <b>Download for Android</b>.</p>
        <ol class="aq-steps">
            <li><b>1</b><span>Scan the QR code or tap <strong>Download</strong></span></li>
            <li><b>2</b><span>Open the file and tap <strong>Install</strong></span></li>
            <li><b>3</b><span>Log in with your <strong>mobile or e-mail</strong> code</span></li>
        </ol>
        @if(!empty($aqInvite) || !empty($aqShare))
        <div class="aq-more">
            @if(!empty($aqInvite))
                <a class="aq-btn ghost" href="{{ $aqInvite }}"><i class="fa fa-envelope" aria-hidden="true"></i> E-mail the app link to members</a>
            @endif
            <a class="aq-btn ghost wa" href="{{ $aqWa }}" target="_blank" rel="noopener"><i class="fa fa-whatsapp" aria-hidden="true"></i> Share on WhatsApp</a>
        </div>
        @endif
    </div>
    <div class="aq-stage">
        <div class="aq-glow" aria-hidden="true"></div>
        <div class="aq-orbit o1" aria-hidden="true"></div>
        <div class="aq-orbit o2" aria-hidden="true"></div>
        <div class="aq-card">
            <a class="aq-qr" href="{{ $aq['pageUrl'] }}" title="Scan with your phone camera">
                <span class="aq-corner c1" aria-hidden="true"></span><span class="aq-corner c2" aria-hidden="true"></span>
                <span class="aq-corner c3" aria-hidden="true"></span><span class="aq-corner c4" aria-hidden="true"></span>
                <img class="aq-code" src="{{ $aq['qrSvg'] }}" width="290" height="290" alt="QR code: scan to download the ELT Society app ({{ $aq['pageUrl'] }})">
                <img class="aq-logo" src="{{ asset('images/elt-app-logo.png') }}" alt="">
                <span class="aq-scan" aria-hidden="true"></span>
            </a>
            <div class="aq-cap"><i class="fa fa-camera" aria-hidden="true"></i> Scan with phone camera</div>
        </div>
        <div class="aq-floor" aria-hidden="true"></div>
        <div class="aq-badge b1" aria-hidden="true"><i class="fa fa-check"></i> Free app</div>
        <div class="aq-badge b2" aria-hidden="true"><i class="fa fa-shield"></i> Official ELT app</div>
    </div>
</section>
