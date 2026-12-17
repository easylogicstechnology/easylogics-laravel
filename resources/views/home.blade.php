<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <title>Easy Logics Technology &mdash; GST-Compliant Society Accounting Software</title>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="GST-compliant society accounting &amp; management software for managing committees, property managers, accountants and auditors. Billing, ledgers, registers and compliance on one platform.">
        <link rel="icon" type="image/png" href="{{ asset('images/elt-app-icon.png') }}">
        <link href="//maxcdn.bootstrapcdn.com/font-awesome/4.2.0/css/font-awesome.min.css" rel="stylesheet">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
        <link href="{{ asset('css/home.css') }}?v={{ filemtime(public_path('css/home.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/home-3d.css') }}?v={{ filemtime(public_path('css/home-3d.css')) }}" rel="stylesheet">
        <style>
            /* 13-12-2026: app QR at the top of the home page */
            .aq-top{position:relative;z-index:2;padding:34px 0 20px;scroll-margin-top:86px}
            .hero-qr{display:inline-flex;align-items:center;gap:16px;margin:22px 0 6px;padding:10px 20px 10px 10px;border-radius:22px;text-decoration:none;color:#fff;
                background:linear-gradient(150deg,rgba(255,255,255,.16),rgba(255,255,255,.06));border:1px solid rgba(255,255,255,.28);
                box-shadow:0 6px 0 rgba(0,0,0,.28),0 22px 34px -16px rgba(0,0,0,.6);transform:perspective(700px) rotateX(8deg) rotateY(-10deg);transition:transform .35s cubic-bezier(.2,.8,.2,1);animation:hqFloat 5s ease-in-out infinite}
            .hero-qr:hover{transform:perspective(700px) rotateX(0) rotateY(0) translateY(-3px);animation-play-state:paused;color:#fff}
            .hq-code{position:relative;flex:none;width:96px;height:96px;padding:4px;border-radius:16px;background:#fff;overflow:hidden;
                box-shadow:1px 1px 0 #D3DCEC,2px 2px 0 #C9D4E7,3px 3px 0 #BFCBE2,4px 4px 0 #B4C1DB,5px 5px 0 #AAB8D5,0 12px 22px -6px rgba(0,0,0,.5)}
            .hq-code img{display:block;width:100%;height:100%;image-rendering:pixelated}
            .hq-code img.hq-logo{position:absolute;left:50%;top:50%;width:18%;height:auto;transform:translate(-50%,-50%)}
            .hq-scan{position:absolute;left:8%;right:8%;top:8%;height:2px;border-radius:2px;background:linear-gradient(90deg,transparent,#F7941D,transparent);box-shadow:0 0 10px 2px rgba(247,148,29,.5);animation:hqScan 2.6s ease-in-out infinite}
            .hq-txt{display:flex;flex-direction:column;gap:3px;text-align:left}
            .hq-txt small{font:700 11px Inter,sans-serif;letter-spacing:.12em;text-transform:uppercase;color:#FFC61E}
            .hq-txt b{font:800 20px Poppins,Inter,sans-serif;color:#fff;line-height:1.1}
            .hq-txt em{font:500 12.5px Inter,sans-serif;font-style:normal;color:rgba(255,255,255,.78)}
            @keyframes hqFloat{0%,100%{transform:perspective(700px) rotateX(8deg) rotateY(-10deg) translateY(0)}50%{transform:perspective(700px) rotateX(4deg) rotateY(-4deg) translateY(-6px)}}
            @keyframes hqScan{0%{top:8%}50%{top:90%}100%{top:8%}}
            @media (min-width:1024px){
                .hero .wrap{position:relative}
                .hero-qr{position:absolute;top:26px;right:28px;z-index:6;margin:0;flex-direction:row-reverse;padding:10px 10px 10px 20px;
                    background:linear-gradient(150deg,rgba(10,42,110,.92),rgba(7,15,34,.92));border-color:rgba(255,198,30,.45)}
                .hero-qr .hq-txt{text-align:right}
                .hq-code{width:112px;height:112px}
            }
            @media (max-width:760px){.hero-qr{transform:none;animation:none}.hq-code{width:84px;height:84px}.hq-txt b{font-size:18px}}
            @media (prefers-reduced-motion:reduce){.hero-qr,.hq-scan{animation:none}}
        </style>
    </head>
    <body>
        <!-- Top bar -->
        <div class="topbar">
            <div class="wrap">
                <div class="topbar-info">
                    <span><i class="fa fa-phone"></i>+91 8108107496 / +91 8208902649</span>
                    <span class="sep"><i class="fa fa-envelope"></i>info@easylogicstechnology.com</span>
                </div>
                <div class="topbar-social">
                    <a href="#" aria-label="Facebook"><i class="fa fa-facebook"></i></a>
                    <a href="#" aria-label="LinkedIn"><i class="fa fa-linkedin"></i></a>
                    <a href="#" aria-label="Twitter"><i class="fa fa-twitter"></i></a>
                </div>
            </div>
        </div>

        <!-- Nav -->
        <header class="nav" id="siteNav">
            <div class="wrap">
                <a class="nav-logo" href="{{ url('/') }}"><img src="{{ asset('images/elt-app-banner.png') }}" alt="ELT - Easy Logics Technology"></a>
                <nav>
                    <ul class="nav-links" id="navLinks">
                        <li><a href="#features">Features</a></li>
                        <li><a href="#app">App</a></li>
                        <li><a href="#download-app" style="color:#B85F00;font-weight:700;white-space:nowrap">Get App</a></li>
                        <li><a href="#solutions">Solutions</a></li>
                        <li><a href="#why">Why Us</a></li>
                        <li><a href="#founder">Partners</a></li>
                        <li><a href="{{ route('about') }}">About</a></li>
                        <li><a href="#contact">Contact</a></li>
                    </ul>
                </nav>
                <div class="nav-cta">
                    <a class="btn btn-primary" href="javascript:void(0)" onclick="openLogin()"><i class="fa fa-sign-in"></i> Login</a>
                    <button class="nav-toggle" onclick="toggleNav()" aria-label="Menu"><i class="fa fa-bars"></i></button>
                </div>
            </div>
        </header>

        <!-- Hero -->
        <section class="hero">
            <div class="wrap">
                <div class="hero-text">
                    <span class="hero-eyebrow"><i class="fa fa-shield"></i> GST Compliant &bull; Audit Ready &bull; Trusted Since 2018</span>
                    <h1>Society Accounting &amp; Management, <span class="accent">made effortless.</span></h1>
                    <p class="lead">A single, integrated platform for managing committees, property managers, accountants and auditors &mdash; from maintenance billing to ledgers, registers and statutory compliance.</p>
                    <div class="hero-actions">
                        <a class="btn btn-accent" href="javascript:void(0)" onclick="openLogin()"><i class="fa fa-rocket"></i> Get Started</a>
                        <a class="btn btn-ghost" href="#features"><i class="fa fa-play-circle"></i> Explore Features</a>
                        <a class="btn btn-outline" href="#enquiry"><i class="fa fa-envelope"></i> Enquiry</a>
                    </div>
                    <a class="hero-qr" href="#download-app" aria-label="Download the ELT Society app: scan the QR code">
                        <span class="hq-code"><img src="{{ asset('images/elt-app-qr.svg') }}" alt="QR code to download the ELT Society app" width="88" height="88"><img class="hq-logo" src="{{ asset('images/elt-app-logo.png') }}" alt=""><i class="hq-scan"></i></span>
                        <span class="hq-txt"><small><i class="fa fa-android"></i> ELT Society App</small><b>Scan to download</b><em>Free &middot; Android &middot; point your phone camera</em></span>
                    </a>
                    <div class="hero-trust">
                        <span><i class="fa fa-check-circle"></i> Double-entry accounting</span>
                        <span><i class="fa fa-check-circle"></i> Cloud based</span>
                        <span><i class="fa fa-check-circle"></i> Secure &amp; reliable</span>
                    </div>
                </div>
                <div class="hero-3d" aria-hidden="true">
                    <div class="h3d-orbit"></div><div class="h3d-orbit o2"></div>
                    <div class="h3d-stage" id="h3dStage">
                        <div class="h3d-panel h3d-back"></div>
                        <div class="h3d-panel h3d-mid"></div>
                        <div class="h3d-panel h3d-main">
                            <div class="h3d-head"><span class="h3d-title">Society Dashboard</span><span class="h3d-dots"><i></i><i></i><i></i></span></div>
                            <div class="h3d-row"><span class="h3d-ic" style="background:var(--blue)"><i class="fa fa-file-text-o"></i></span><div><b>Maintenance bills</b><span>Generated &amp; sent on WhatsApp</span></div><i class="fa fa-check-circle h3d-ok"></i></div>
                            <div class="h3d-row"><span class="h3d-ic" style="background:var(--green)"><i class="fa fa-inr"></i></span><div><b>Online payment</b><span>Receipt posted automatically</span></div><i class="fa fa-check-circle h3d-ok"></i></div>
                            <div class="h3d-row"><span class="h3d-ic" style="background:#0f2f57"><i class="fa fa-book"></i></span><div><b>Ledgers &amp; registers</b><span>Always up to date</span></div><i class="fa fa-check-circle h3d-ok"></i></div>
                            <div class="h3d-bars"><i style="height:45%"></i><i style="height:70%"></i><i style="height:55%"></i><i style="height:85%"></i><i style="height:65%"></i><i style="height:95%"></i></div>
                        </div>
                    </div>
                </div>
                <div class="hero-badge b1">
                    <i class="fa fa-file-text-o"></i>
                    <div><div class="hb-num">Instant</div><div class="hb-lbl">Maintenance bills</div></div>
                </div>
                <div class="hero-badge b2">
                    <i class="fa fa-balance-scale"></i>
                    <div><div class="hb-num">Trial Balance</div><div class="hb-lbl">Always ties out</div></div>
                </div>
            </div>
            <svg class="hero-wave" viewBox="0 0 1440 70" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                <path fill="#ffffff" d="M0,40 C360,80 720,0 1080,24 C1260,36 1380,48 1440,40 L1440,70 L0,70 Z"></path>
            </svg>
        </section>

        {{-- 13-12-2026: ELT Society app - 3D download card with QR code, at the top of the page --}}
        <section class="aq-top" id="download-app" aria-label="Download the ELT Society app">
            <div class="wrap">
                @include('partials.app-qr-card', ['aqHeading' => 'h2'])
            </div>
        </section>

        <!-- At a glance : live figures, same source as the admin dashboard -->
        @php
            $gv = fn ($k) => $glanceStats[$k] ?? 0;
        @endphp
        <section class="appshow" id="app" aria-labelledby="appTitle">
            <div class="section-head">
                <span class="eyebrow">ELT Society App</span>
                <h2 id="appTitle">One app for members, guards and the committee</h2>
                <p>Login with a 6-digit code, see bills and receipts, pay online, and run the society gate &mdash; visitors, gate passes and guard attendance &mdash; from the phone.</p>
            </div>
            <div class="as-stage" aria-label="App screens (demo)">
                <figure class="as-phone">
                    <div class="as-screen">
                        <div class="as-top"><small>ELT Society</small><b>Member Login</b></div>
                        <div class="as-body">
                            <div style="text-align:center;padding:6px 0"><img src="{{ asset('images/elt-app-logo.png') }}" alt="" style="height:44px;width:auto"></div>
                            <div class="as-field"><i class="fa fa-mobile"></i>&nbsp; Mobile number or e-mail</div>
                            <div class="as-btn">Send 6-digit code</div>
                            <div style="text-align:center;color:#4A5B7A;font-size:10px">Enter the code sent to you</div>
                            <div class="as-code"><span>4</span><span>8</span><span>2</span><span class="on">&nbsp;</span><span>&nbsp;</span><span>&nbsp;</span></div>
                            <div class="as-btn orange" style="margin-top:auto">Login</div>
                        </div>
                    </div>
                    <figcaption class="as-cap">Member login<small>6-digit code, no password</small></figcaption>
                </figure>
                <figure class="as-phone">
                    <div class="as-screen">
                        <div class="as-top" style="padding-bottom:18px">
                            <div class="as-hello"><span class="as-logo"><img src="{{ asset('images/elt-app-logo.png') }}" alt=""></span><div><small>Good afternoon,</small><b style="font-size:12.5px">Mr. Member Name</b></div><span class="as-bellb"><i class="fa fa-bell-o"></i></span></div>
                            <div class="as-soc"><i class="fa fa-home"></i>&nbsp; 01 &middot; Your Co-op Housing Society &nbsp;<i class="fa fa-angle-down"></i></div>
                        </div>
                        <div class="as-due">
                            <div class="l"><span>Total outstanding &middot; Flat 01</span><span class="as-chip">Due 30 Jun</span></div>
                            <div class="amt"><b>&#8377;3,930</b><span class="as-pay"><i class="fa fa-credit-card"></i> Pay Now</span></div>
                            <div style="font-size:8.5px;opacity:.9">June maintenance bill &middot; Bill No. 3</div>
                            <div class="two"><span class="w">View bill</span><span class="o">Bill PDF</span></div>
                        </div>
                        <div class="as-body" style="gap:7px;padding-top:10px">
                            <div class="as-qa">Quick actions</div>
                            <div class="as-g4">
                                <div class="as-gi"><i class="fa fa-file-text-o c-navy"></i>Bills</div><div class="as-gi"><i class="fa fa-book c-pink"></i>Ledger</div><div class="as-gi"><i class="fa fa-money c-green"></i>Receipts</div><div class="as-gi"><i class="fa fa-comment-o c-orange"></i>Complaints</div>
                                <div class="as-gi"><i class="fa fa-bullhorn c-blue"></i>Notices</div><div class="as-gi"><i class="fa fa-file-pdf-o c-slate"></i>Bill PDF</div><div class="as-gi"><i class="fa fa-user-plus c-purple"></i>Visitors</div><div class="as-gi"><i class="fa fa-archive c-brown"></i>Parcels</div>
                                <div class="as-gi"><i class="fa fa-qrcode c-teal"></i>Gate pass</div><div class="as-gi"><i class="fa fa-product-hunt c-dark"></i>Parking</div><div class="as-gi"><i class="fa fa-credit-card c-green"></i>Pay dues</div><div class="as-gi"><i class="fa fa-cog c-grey"></i>Settings</div>
                            </div>
                        </div>
                        <div class="as-nav"><span class="on"><i class="fa fa-home"></i>Home</span><span><i class="fa fa-file-text-o"></i>Bills</span><span><i class="fa fa-book"></i>Ledger</span><span><i class="fa fa-bell-o"></i>Notices</span><span><i class="fa fa-user-o"></i>Profile</span></div>
                    </div>
                    <figcaption class="as-cap">Member home<small>Dues, bills and every service</small></figcaption>
                </figure>
                <figure class="as-phone">
                    <div class="as-screen">
                        <div class="as-top mag"><small>Secure online payment</small><b>Pay Now</b></div>
                        <div class="as-body">
                            <div class="as-card" style="text-align:center"><div style="color:#4A5B7A;font-size:10px">Amount to pay</div><div class="as-amt">&#8377; 3,930.00</div><div style="font-size:10px;color:#4A5B7A">June bill &middot; Flat 01</div></div>
                            <div class="as-card as-row"><span class="as-dot c-navy"><i class="fa fa-mobile"></i></span><b>UPI</b><span class="as-tag wait">Selected</span></div>
                            <div class="as-card as-row"><span class="as-dot c-pink"><i class="fa fa-credit-card"></i></span><b>Card / Net banking</b></div>
                            <div class="as-btn orange">Pay &#8377; 3,930.00</div>
                            <div class="as-card as-row" style="margin-top:auto"><span class="as-dot" style="background:#12B76A"><i class="fa fa-check"></i></span><div><b>Receipt posted automatically</b><div style="color:#4A5B7A;font-size:10px">Shows in Receipts and the ledger</div></div></div>
                        </div>
                    </div>
                    <figcaption class="as-cap">Pay Now<small>Online payment, auto receipt</small></figcaption>
                </figure>
                <figure class="as-phone">
                    <div class="as-screen">
                        <div class="as-top deep"><small>Main gate &middot; Guard</small><b>Security</b></div>
                        <div class="as-body">
                            <div class="as-grid" style="grid-template-columns:repeat(3,1fr)">
                                <div class="as-gi"><i class="fa fa-user-plus c-purple"></i>New visitor</div><div class="as-gi"><i class="fa fa-qrcode c-teal"></i>Scan pass</div><div class="as-gi"><i class="fa fa-clock-o c-orange"></i>Attendance</div>
                            </div>
                            <div style="font-weight:700;font-size:11px">Today at the gate</div>
                            <div class="as-card as-row"><span class="as-dot c-brown"><i class="fa fa-truck"></i></span><div><b>Delivery</b><div style="color:#4A5B7A;font-size:10px">Flat B-204 &middot; with photo</div></div><span class="as-tag in">IN</span></div>
                            <div class="as-card as-row"><span class="as-dot c-pink"><i class="fa fa-user"></i></span><div><b>Guest</b><div style="color:#4A5B7A;font-size:10px">Flat 01</div></div><span class="as-tag out">OUT</span></div>
                            <div class="as-card as-row"><span class="as-dot c-blue"><i class="fa fa-wrench"></i></span><div><b>Electrician</b><div style="color:#4A5B7A;font-size:10px">Flat C-12</div></div><span class="as-tag wait">WAIT</span></div>
                        </div>
                    </div>
                    <figcaption class="as-cap">Security guard<small>Visitors in/out and attendance</small></figcaption>
                </figure>
                <figure class="as-phone">
                    <div class="as-screen">
                        <div class="as-top"><small>Visitor management</small><b>Gate Pass</b></div>
                        <div class="as-body" style="text-align:center">
                            <div class="as-qr" role="img" aria-label="Gate pass QR code"></div>
                            <div><b style="font-size:13px">Guest &middot; Flat 01</b><div style="color:#4A5B7A;font-size:10px">Valid today &middot; one entry</div></div>
                            <div class="as-card as-row" style="text-align:left"><span class="as-dot c-purple"><i class="fa fa-camera"></i></span><div><b>Photo at entry</b><div style="color:#4A5B7A;font-size:10px">Kept in the gate register</div></div></div>
                            <div style="display:flex;gap:8px;margin-top:auto"><span class="as-btn ghost" style="flex:1">Reject</span><span class="as-btn orange" style="flex:1">Approve</span></div>
                        </div>
                    </div>
                    <figcaption class="as-cap">Gate pass<small>QR pass, approve from the phone</small></figcaption>
                </figure>
            </div>
            <div class="as-feats">
                <div class="as-feat"><i class="fa fa-key"></i><div><b>6-digit code login</b><span>Members, guards and admins log in with a code on their mobile or e-mail.</span></div></div>
                <div class="as-feat"><i class="fa fa-file-text-o"></i><div><b>Bills &amp; bill PDF</b><span>Every maintenance bill on the phone, ready to download.</span></div></div>
                <div class="as-feat"><i class="fa fa-inr"></i><div><b>Pay Now</b><span>Online payment with the receipt posted automatically.</span></div></div>
                <div class="as-feat"><i class="fa fa-book"></i><div><b>Ledger &amp; receipts</b><span>Full member ledger and every receipt, always up to date.</span></div></div>
                <div class="as-feat"><i class="fa fa-bullhorn"></i><div><b>Notices</b><span>Society notices reach every member instantly.</span></div></div>
                <div class="as-feat"><i class="fa fa-comments-o"></i><div><b>Complaints</b><span>Raise a complaint and follow it till it is resolved.</span></div></div>
                <div class="as-feat"><i class="fa fa-qrcode"></i><div><b>Visitors &amp; gate pass</b><span>QR gate passes, visitor approval and in/out times with photos.</span></div></div>
                <div class="as-feat"><i class="fa fa-shield"></i><div><b>Security guard app</b><span>Visitor entry, gate register and guard attendance.</span></div></div>
                <div class="as-feat"><i class="fa fa-bell"></i><div><b>Instant alerts</b><span>Members get a ring when a visitor is at the gate.</span></div></div>
                <div class="as-feat"><i class="fa fa-whatsapp"></i><div><b>WhatsApp bills</b><span>Bill PDFs sent to members on WhatsApp.</span></div></div>
                <div class="as-feat"><i class="fa fa-sliders"></i><div><b>Admin app &amp; rights</b><span>Committee admin app, with features switched on per society.</span></div></div>
            </div>
        </section>

        <section class="glance">
            <div class="wrap">
                <div class="section-head reveal">
                    <span class="eyebrow">Trusted across India</span>
                    <h2>Easy Logics <span class="accent">at a Glance</span></h2>
                </div>
                <div class="glance-row reveal">
                    <div class="glance-item">
                        <div class="glance-emoji">🧾</div>
                        <div class="glance-num" data-count-target="{{ (int) $gv('bills') }}" data-count-final="{{ \App\Support\HomePage::glanceNumber($gv('bills')) }}">0</div>
                        <div class="glance-lbl">Bills &amp; receipts<br>generated</div>
                    </div>
                    <div class="glance-item">
                        <div class="glance-emoji">👥</div>
                        <div class="glance-num" data-count-target="{{ (int) $gv('members') }}" data-count-final="{{ \App\Support\HomePage::glanceNumber($gv('members')) }}">0</div>
                        <div class="glance-lbl">Members on<br>the platform</div>
                    </div>
                    <div class="glance-item">
                        <div class="glance-emoji">🏢</div>
                        <div class="glance-num" data-count-target="{{ (int) $gv('societies') }}" data-count-final="{{ \App\Support\HomePage::glanceNumber($gv('societies')) }}">0</div>
                        <div class="glance-lbl">Societies<br>onboarded</div>
                    </div>
                    <div class="glance-item">
                        <div class="glance-emoji">🏬</div>
                        <div class="glance-num" data-count-target="{{ (int) $gv('buildings') }}" data-count-final="{{ \App\Support\HomePage::glanceNumber($gv('buildings')) }}">0</div>
                        <div class="glance-lbl">Buildings<br>managed</div>
                    </div>
                    <div class="glance-item">
                        <div class="glance-emoji">🏘️</div>
                        <div class="glance-num" data-count-target="{{ (int) $gv('wings') }}" data-count-final="{{ \App\Support\HomePage::glanceNumber($gv('wings')) }}">0</div>
                        <div class="glance-lbl">Wings<br>managed</div>
                    </div>
                    <div class="glance-item">
                        <div class="glance-emoji">🤝</div>
                        <div class="glance-num" data-count-target="{{ (int) $gv('resellers') }}" data-count-final="{{ \App\Support\HomePage::glanceNumber($gv('resellers')) }}">0</div>
                        <div class="glance-lbl">Channel partners<br>&amp; associates</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Founder : dynamic, admin-managed (Admin > Website Content > Manage Founder) -->
        @if (!empty($founder) && !empty($founder->name))
        <section class="founder" id="founder">
            <div class="wrap">
                <div class="section-head reveal">
                    <span class="eyebrow">Leadership</span>
                    <h2>Meet the <span class="accent">Founder</span></h2>
                </div>
                <div class="founder-card reveal">
                    <div class="founder-photo">
                        @if (!empty($founder->image_path))
                            <img src="{{ asset($founder->image_path) }}" alt="{{ $founder->name }}" loading="lazy">
                        @else
                            <img src="{{ asset('images/user.png') }}" alt="{{ $founder->name }}" loading="lazy">
                        @endif
                    </div>
                    <div class="founder-info">
                        <h2>{{ $founder->name }}</h2>
                        @if (!empty($founder->designation))
                            <span class="founder-role">{{ $founder->designation }}</span>
                        @endif
                        @if (!empty($founder->description))
                            <p>{{ $founder->description }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </section>
        @endif

        <!-- Features -->
        <section class="features" id="features">
            <div class="wrap">
                <div class="section-head reveal">
                    <span class="eyebrow">Everything you need</span>
                    <h2>One platform to run your <span class="accent">society</span></h2>
                    <p>Purpose-built for managing committees, property managers, accountants and auditors &mdash; seamlessly integrated end to end.</p>
                </div>
                <div class="feat-grid">
                    <div class="feat-card reveal">
                        <div class="feat-icon"><i class="fa fa-database"></i></div>
                        <h3>Society Data Management</h3>
                        <p>A single source of truth for members, flats, wings and vehicles &mdash; with ownership, tenant and transfer history in one place.</p>
                    </div>
                    <div class="feat-card reveal">
                        <div class="feat-icon"><i class="fa fa-calculator"></i></div>
                        <h3>Accounting Management</h3>
                        <p>Full double-entry accounting with ledgers, journal vouchers, receipts, payments and a trial balance that always ties out.</p>
                    </div>
                    <div class="feat-card reveal">
                        <div class="feat-icon"><i class="fa fa-file-text"></i></div>
                        <h3>Maintenance Billing</h3>
                        <p>Generate periodic maintenance bills and debit notes, apply interest or penalty on late payment, and reward prompt payers with rebates.</p>
                    </div>
                    <div class="feat-card reveal">
                        <div class="feat-icon"><i class="fa fa-bullhorn"></i></div>
                        <h3>Notices &amp; Circulars</h3>
                        <p>Publish notices and circulars to all members instantly and keep a clean record of every communication you send.</p>
                    </div>
                    <div class="feat-card reveal">
                        <div class="feat-icon"><i class="fa fa-book"></i></div>
                        <h3>Manage Registers</h3>
                        <p>Maintain statutory registers &mdash; members, share, nomination and property &mdash; accurately and always ready for inspection.</p>
                    </div>
                    <div class="feat-card reveal">
                        <div class="feat-icon"><i class="fa fa-check-square-o"></i></div>
                        <h3>Manage Compliance</h3>
                        <p>Stay audit-ready with GST-compliant records, statutory reports and compliance tracking built into every module.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Powerful Features : the complete brochure list -->
        <section class="powerfeat" id="powerful">
            <div class="wrap">
                <div class="section-head reveal">
                    <span class="eyebrow">Everything included</span>
                    <h2>Our <span class="accent">Powerful Features</span></h2>
                    <p>Every book, register, report and statutory form your society needs &mdash; all in one place.</p>
                </div>
                <div class="pf-grid reveal">
                    <div class="pf-col">
                        <h4><i class="fa fa-calculator"></i> Accounts &amp; Ledgers</h4>
                        <ul>
                            <li>Book of Accounts</li>
                            <li><a href="{{ asset('files/demo_reports/bank_book_demo.pdf') }}" target="_blank" rel="noopener">Bank Book</a></li>
                            <li>Cash Book</li>
                            <li><a href="{{ asset('files/demo_reports/balance_sheet_demo.pdf') }}" target="_blank" rel="noopener">Balance Sheet</a></li>
                            <li>Trial Balance</li>
                            <li><a href="{{ asset('files/demo_reports/income_expenditure_demo.pdf') }}" target="_blank" rel="noopener">Income &amp; Expenditure</a></li>
                            <li>General Ledger</li>
                            <li>Member Ledger</li>
                            <li>Bank Reconciliation</li>
                            <li>Receipts &amp; Payment</li>
                            <li>GST Register</li>
                        </ul>
                    </div>
                    <div class="pf-col">
                        <h4><i class="fa fa-cogs"></i> Billing &amp; Communication</h4>
                        <ul>
                            <li>Multiple Bill Formats</li>
                            <li>Multiple Languages</li>
                            <li>Member Access</li>
                            <li>Mail &amp; SMS</li>
                            <li>Automatic Bill Generation<small>Monthly &bull; Quarterly &bull; Bi-monthly &bull; Half-yearly &bull; Yearly</small></li>
                            <li>TDS &amp; GST</li>
                            <li>Easy Access, anywhere</li>
                        </ul>
                    </div>
                    <div class="pf-col">
                        <h4><i class="fa fa-folder-open"></i> Registers, Forms &amp; Notices</h4>
                        <ul>
                            <li>Form I &amp; Form J</li>
                            <li>Share Register</li>
                            <li>FD Register</li>
                            <li>Audit Form<small>Form 1, Form 28, Form 0</small></li>
                            <li>By-Laws</li>
                            <li>Complaint Register</li>
                            <li>Letters &mdash; Outstanding Reminder &amp; General Notice (MC Act 101)</li>
                            <li>Circular &amp; Notice</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <!-- Trust strip : six assurances -->
        <section class="trust-strip">
            <div class="wrap">
                <div class="trust-row reveal">
                    <div class="trust-cell"><div class="tc-ic"><i class="fa fa-shield"></i></div><h5>Secure Data</h5></div>
                    <div class="trust-cell"><div class="tc-ic"><i class="fa fa-cloud"></i></div><h5>Cloud Based</h5></div>
                    <div class="trust-cell"><div class="tc-ic"><i class="fa fa-mobile"></i></div><h5>Mobile App</h5></div>
                    <div class="trust-cell"><div class="tc-ic"><i class="fa fa-headphones"></i></div><h5>24&times;7 Support</h5></div>
                    <div class="trust-cell"><div class="tc-ic"><i class="fa fa-refresh"></i></div><h5>Auto Backup</h5></div>
                    <div class="trust-cell"><div class="tc-ic"><i class="fa fa-users"></i></div><h5>Multi-User Access</h5></div>
                </div>
            </div>
        </section>

        <!-- Detail: Billing -->
        <section class="detail" id="solutions">
            <div class="wrap">
                <div class="detail-text reveal">
                    <span class="eyebrow">Society Billing</span>
                    <h2>Bill members in minutes, not days</h2>
                    <p style="color:var(--slate)">Raise accurate maintenance bills for the whole society or for specific purposes, exactly as your bye-laws require.</p>
                    <ul class="detail-list">
                        <li><i class="fa fa-check-circle"></i> Maintenance charges on a regular periodical basis, or purpose-specific debit notes generated with ease.</li>
                        <li><i class="fa fa-check-circle"></i> Interest and penalty automatically charged on delayed payments.</li>
                        <li><i class="fa fa-check-circle"></i> Rebate for prompt payment, as per the rules set by your society.</li>
                    </ul>
                </div>
                <div class="detail-media reveal"><img src="{{ asset('images/billing.png') }}" alt="Maintenance billing screen"></div>
            </div>
        </section>

        <!-- Detail: Accounting -->
        <section class="detail rev">
            <div class="wrap">
                <div class="detail-text reveal">
                    <span class="eyebrow">Accounting &amp; Ledgers</span>
                    <h2>Books that always balance</h2>
                    <p style="color:var(--slate)">Every transaction flows straight into your books, so your financial position is accurate the moment it happens.</p>
                    <ul class="detail-list">
                        <li><i class="fa fa-check-circle"></i> Ledger heads, journal vouchers and general receipts with proper cash and bank tracking.</li>
                        <li><i class="fa fa-check-circle"></i> Trial balance with clear flags whenever it does not tie, so differences are easy to locate.</li>
                        <li><i class="fa fa-check-circle"></i> Receipts, payments, income &amp; expenditure and balance sheet, ready whenever you need them.</li>
                    </ul>
                </div>
                <div class="detail-media reveal"><img src="{{ asset('images/ledger-heads.png') }}" alt="Ledger and accounting screen"></div>
            </div>
        </section>

        <!-- Detail: Reports & Compliance -->
        <section class="detail">
            <div class="wrap">
                <div class="detail-text reveal">
                    <span class="eyebrow">Reports &amp; Compliance</span>
                    <h2>Audit-ready, all year round</h2>
                    <p style="color:var(--slate)">Give your accountants and auditors exactly what they need &mdash; complete, GST-compliant records at their fingertips.</p>
                    <ul class="detail-list">
                        <li><i class="fa fa-check-circle"></i> Member ledgers covering current and old members, so nothing is ever lost on transfer.</li>
                        <li><i class="fa fa-check-circle"></i> Statutory registers and reports maintained as required by law.</li>
                        <li><i class="fa fa-check-circle"></i> GST-compliant billing and reporting across every module.</li>
                    </ul>
                </div>
                <div class="detail-media reveal"><img src="{{ asset('images/High.jpg') }}" alt="Reports and compliance"
                    onerror="this.onerror=null;this.src='{{ asset('images/billing.png') }}';"></div>
            </div>
        </section>

        <!-- Why -->
        <section class="why" id="why">
            <div class="wrap">
                <div class="section-head reveal">
                    <span class="eyebrow">Why Easy Logics</span>
                    <h2>Built for the way societies actually work</h2>
                </div>
                <div class="why-grid">
                    <div class="why-item reveal">
                        <div class="wi-ic"><i class="fa fa-cubes"></i></div>
                        <h3>Truly integrated</h3>
                        <p>Data, billing, accounting and compliance work together &mdash; no double entry, no reconciliation headaches.</p>
                    </div>
                    <div class="why-item reveal">
                        <div class="wi-ic"><i class="fa fa-file-o"></i></div>
                        <h3>GST compliant</h3>
                        <p>Billing and reporting designed to keep your society compliant out of the box.</p>
                    </div>
                    <div class="why-item reveal">
                        <div class="wi-ic"><i class="fa fa-users"></i></div>
                        <h3>For every role</h3>
                        <p>Committees, property managers, accountants and auditors &mdash; each gets the view they need.</p>
                    </div>
                    <div class="why-item reveal">
                        <div class="wi-ic"><i class="fa fa-headphones"></i></div>
                        <h3>Real support</h3>
                        <p>A responsive team on call and email, ready to help you whenever you need it.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Channel Partners : dynamic, admin-managed (Admin > Manage Partners) -->
        @if ($partners->isNotEmpty())
        <section class="partners" id="partners">
            <div class="wrap">
                <div class="section-head reveal">
                    <span class="eyebrow">Our Network</span>
                    <h2>Trusted <span class="accent">Channel Partners</span></h2>
                </div>
                <p class="partners-intro reveal">Accounting professionals and consultants across India who help societies get the most out of Easy Logics.</p>
                <div class="partners-grid reveal">
                    @foreach ($partners as $partner)
                    <div class="partner-card">
                        <div class="partner-photo">
                            @if (!empty($partner->image_path))
                                <img src="{{ asset($partner->image_path) }}" alt="{{ $partner->name }}" loading="lazy">
                            @else
                                <img src="{{ asset('images/user.png') }}" alt="{{ $partner->name }}" loading="lazy">
                            @endif
                        </div>
                        <div class="partner-body">
                            @if (!empty($partner->location))
                                <span class="partner-location">{{ $partner->location }}</span>
                            @endif
                            <div class="partner-name">{{ $partner->name }}</div>
                            @if (!empty($partner->company))
                                <div class="partner-company">({{ $partner->company }})</div>
                            @endif
                            <div class="partner-underline"></div>
                            @if (!empty($partner->description))
                                <div class="partner-desc">{{ $partner->description }}</div>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </section>
        @endif

        <!-- CTA -->
        <div class="cta reveal">
            <h2>Ready to simplify your society management?</h2>
            <p>Join the committees and accountants already running billing, accounting and compliance on one seamless platform.</p>
            <div class="hero-actions">
                <a class="btn btn-accent" href="javascript:void(0)" onclick="openLogin()"><i class="fa fa-rocket"></i> Get Started</a>
                <a class="btn btn-ghost" href="#contact"><i class="fa fa-phone"></i> Talk to Us</a>
            </div>
        </div>

        <!-- Enquiry -->
        <section class="enquiry" id="enquiry">
            <div class="wrap enquiry-grid">
                <div class="enquiry-copy reveal">
                    <span class="eyebrow">Let's Talk</span>
                    <h2>We'd love to hear <span class="accent">from you.</span></h2>
                    <p>Questions about billing, accounting or compliance for your society? Tell us a bit about your community and our team will reach out.</p>
                    <div class="enquiry-pills">
                        <a class="pill-mail" href="mailto:info@easylogicstechnology.com"><i class="fa fa-envelope"></i> info@easylogicstechnology.com</a>
                        <a class="pill-phone" href="tel:+918108107496"><i class="fa fa-phone"></i> +91 8108107496</a>
                    </div>
                </div>
                <div class="enquiry-card reveal">
                    <h3><i class="fa fa-comment"></i> How can we help?</h3>
                    <div id="enquiryResult"></div>
                    <form id="enquiry_form">
                        <div class="eq-field">
                            <label for="eq_society">Society / Apartment / Villa Community *</label>
                            <input type="text" id="eq_society" name="society_name" placeholder="Enter society name" required>
                        </div>
                        <div class="eq-row">
                            <div class="eq-field">
                                <label for="eq_city">City</label>
                                <input type="text" id="eq_city" name="city" placeholder="Enter city">
                            </div>
                            <div class="eq-field">
                                <label for="eq_phone">Phone *</label>
                                <input type="text" id="eq_phone" name="phone" placeholder="+91 98xxxxxxxx" required>
                            </div>
                        </div>
                        <div class="eq-row">
                            <div class="eq-field">
                                <label for="eq_email">Email</label>
                                <input type="email" id="eq_email" name="email" placeholder="Enter email">
                            </div>
                            <div class="eq-field">
                                <label for="eq_describe">What best describes you?</label>
                                <select id="eq_describe" name="describes_you">
                                    <option value="">Select...</option>
                                    <option value="Committee Member">Committee Member</option>
                                    <option value="Property Manager">Property Manager</option>
                                    <option value="Accountant">Accountant</option>
                                    <option value="Auditor">Auditor</option>
                                    <option value="Reseller / Channel Partner">Reseller / Channel Partner</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="eq-row">
                            <div class="eq-field">
                                <label for="eq_fname">First Name *</label>
                                <input type="text" id="eq_fname" name="first_name" placeholder="First name" required>
                            </div>
                            <div class="eq-field">
                                <label for="eq_lname">Last Name</label>
                                <input type="text" id="eq_lname" name="last_name" placeholder="Last name">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-accent" id="enquirySubmitBtn"><i class="fa fa-paper-plane"></i> Send my message</button>
                        <div class="enquiry-note">We'll only use these details to get in touch about your enquiry.</div>
                    </form>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="site" id="contact">
            <div class="wrap">
                <div class="foot-grid">
                    <div>
                        <span class="foot-logo"><img src="{{ asset('images/elt-app-banner.png') }}" alt="ELT - Easy Logics Technology"></span>
                        <p>GST-compliant society accounting &amp; management software for committees, property managers, accountants and auditors &mdash; on one integrated platform.</p>
                        <div class="foot-social">
                            <a href="#" aria-label="Facebook"><i class="fa fa-facebook"></i></a>
                            <a href="#" aria-label="LinkedIn"><i class="fa fa-linkedin"></i></a>
                            <a href="#" aria-label="Twitter"><i class="fa fa-twitter"></i></a>
                        </div>
                    </div>
                    <div>
                        <h4>Product</h4>
                        <ul class="foot-links">
                            <li><a href="#features">Features</a></li>
                            <li><a href="#solutions">Solutions</a></li>
                            <li><a href="#why">Why Us</a></li>
                            <li><a href="javascript:void(0)" onclick="openLogin()">Login</a></li>
                        </ul>
                    </div>
                    <div>
                        <h4>Company</h4>
                        <ul class="foot-links">
                            <li><a href="{{ route('about') }}">About Us</a></li>
                            <li><a href="{{ route('terms') }}">Terms &amp; Conditions</a></li>
                            <li><a href="{{ route('privacy') }}">Privacy Policy</a></li>
                            <li><a href="{{ route('refund') }}">Refund &amp; Cancellation</a></li>
                            <li><a href="#contact">Contact Us</a></li>
                        </ul>
                    </div>
                    <div>
                        <h4>Get in touch</h4>
                        <ul class="foot-contact" style="list-style:none">
                            <li><i class="fa fa-phone"></i><span>+91 8108107496<br>+91 8208902649</span></li>
                            <li><i class="fa fa-envelope"></i><span>info@easylogicstechnology.com</span></li>
                            <li><i class="fa fa-map-marker"></i><span>2nd Floor, Office No. 214, Gaury Commercial Complex, Nagar Road, Near Vasai Station (East)</span></li>
                        </ul>
                    </div>
                </div>
                <div class="foot-bottom">
                    &copy; {{ date('Y') }} Easy Logics Technology. All Rights Reserved.
                </div>
            </div>
        </footer>

        <!-- Login modal -->
        <div class="modal-ov" id="loginModal" onclick="if(event.target===this)closeLogin()">
            <div class="modal-card" role="dialog" aria-modal="true" aria-label="Login">
                <div class="modal-head">
                    <button class="modal-close" onclick="closeLogin()" aria-label="Close">&times;</button>
                    <h3>Welcome back</h3>
                    <p>Sign in to your Easy Logics account</p>
                </div>
                <div class="modal-body">
                    <div class="flash-slot">
                        @if ($loginMessage)<div class="error">{{ $loginMessage }}</div>@endif
                    </div>
                    <form class="form" action="{{ route('login') }}" method="post" id="login_form">
                        @csrf
                        <div class="form-field">
                            <label for="username">Username</label>
                            <div class="input-wrap">
                                <i class="fa fa-user"></i>
                                <input type="text" id="username" name="username" value="{{ old('username') }}" placeholder="Enter your username" required autocomplete="username">
                            </div>
                        </div>
                        <div class="form-field">
                            <label for="password">Password</label>
                            <div class="input-wrap">
                                <i class="fa fa-lock"></i>
                                <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
                            </div>
                        </div>
                        <div class="form-row">
                            <label><input type="checkbox" name="remember_me" value="1"> Keep me logged in</label>
                            <a href="{{ route('password.request') }}">Forgot password?</a>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fa fa-sign-in"></i> Sign in</button>
                    </form>
                    <div class="modal-foot">New to Easy Logics? <a href="{{ route('login') }}">Register now</a></div>
                </div>
            </div>
        </div>

        <script>
        function openLogin(){document.getElementById('loginModal').classList.add('open');document.body.style.overflow='hidden';}
        function closeLogin(){document.getElementById('loginModal').classList.remove('open');document.body.style.overflow='';}
        document.getElementById('enquiry_form').addEventListener('submit', function(e){
            e.preventDefault();
            var btn=document.getElementById('enquirySubmitBtn');
            var resultBox=document.getElementById('enquiryResult');
            btn.disabled=true;
            var formData=new FormData(this);
            fetch('{{ route('enquiry.submit') }}',{method:'POST',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:formData})
                .then(function(r){return r.json();})
                .then(function(res){
                    resultBox.innerHTML='<div class="flash-slot"><div class="'+(res.error?'error':'success')+'">'+res.message+'</div></div>';
                    if(!res.error){document.getElementById('enquiry_form').reset();}
                    btn.disabled=false;
                })
                .catch(function(){
                    resultBox.innerHTML='<div class="flash-slot"><div class="error">Could not send your enquiry right now. Please try again later.</div></div>';
                    btn.disabled=false;
                });
        });
        function toggleNav(){document.getElementById('navLinks').classList.toggle('open');}
        document.addEventListener('keydown',function(e){if(e.key==='Escape')closeLogin();});

        // Sticky nav shadow
        var nav=document.getElementById('siteNav');
        window.addEventListener('scroll',function(){
            if(window.scrollY>10)nav.classList.add('scrolled');else nav.classList.remove('scrolled');
        });

        // Close mobile menu on link click
        document.querySelectorAll('#navLinks a').forEach(function(a){
            a.addEventListener('click',function(){document.getElementById('navLinks').classList.remove('open');});
        });

        // Reveal on scroll
        var io=new IntersectionObserver(function(entries){
            entries.forEach(function(en){if(en.isIntersecting){en.target.classList.add('in');io.unobserve(en.target);}});
        },{threshold:.12});
        document.querySelectorAll('.reveal').forEach(function(el){io.observe(el);});

        // Auto count-up for the "at a glance" live figures, once the row scrolls into view
        function runCountUp(el){
            var target=parseInt(el.getAttribute('data-count-target'),10)||0;
            var final=el.getAttribute('data-count-final');
            var duration=1400,start=null;
            function step(ts){
                if(!start)start=ts;
                var progress=Math.min((ts-start)/duration,1);
                var eased=1-Math.pow(1-progress,3);
                el.textContent=Math.floor(eased*target).toLocaleString('en-IN');
                if(progress<1){requestAnimationFrame(step);}else{el.textContent=final;}
            }
            requestAnimationFrame(step);
        }
        var glanceIo=new IntersectionObserver(function(entries){
            entries.forEach(function(en){
                if(en.isIntersecting){
                    en.target.querySelectorAll('.glance-num[data-count-target]').forEach(runCountUp);
                    glanceIo.unobserve(en.target);
                }
            });
        },{threshold:.3});
        document.querySelectorAll('.glance-row').forEach(function(el){glanceIo.observe(el);});

        // If login failed, the server set a flash message -> auto-open the modal
        @if ($loginMessage)
        openLogin();
        @endif
        </script>

            <script>
        (function () {
            var st = document.getElementById('h3dStage');
            if (!st || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            var hero = st.closest('.hero');
            hero.addEventListener('mousemove', function (e) {
                var r = hero.getBoundingClientRect();
                var x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
                st.style.transform = 'rotateX(' + (14 - y * 10) + 'deg) rotateY(' + (-22 + x * 14) + 'deg) rotateZ(2deg)';
            });
            hero.addEventListener('mouseleave', function () { st.style.transform = ''; });
        })();
        (function () {
            if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            var els = document.querySelectorAll('.section-head, .glance-item, .feat-card, .pf-col, .trust-cell, .detail-text, .detail-media, .why-item, .founder-card, .partners .wrap > *, .enquiry-copy, .enquiry-card');
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('d3-in'); io.unobserve(en.target); } });
            }, { threshold: 0.12 });
            els.forEach(function (el, i) {
                if (el.getBoundingClientRect().top < window.innerHeight) return;   // already on screen: leave it
                el.classList.add('d3-reveal');
                el.style.transitionDelay = ((i % 4) * 90) + 'ms';
                io.observe(el);
            });
        })();
        </script>
</body>
</html>
