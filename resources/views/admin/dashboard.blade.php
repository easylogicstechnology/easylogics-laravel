@extends('layouts.app')

@section('title', 'Admin Dashboard - EasyLogics')

@section('content')
@php
    $adTiles = [
        ['value' => $countReseller, 'label' => 'No. of Resellers', 'icon' => 'fa-users', 'bg' => 'linear-gradient(145deg,#1446C8,#0A2A8F)', 'edge' => '#021548', 'fg' => '#fff',
         'sub' => 'Societies assigned to resellers', 'subVal' => $resellerSocietiesCount],
        ['value' => $countSocieties, 'label' => 'No. of Societies', 'icon' => 'fa-building', 'bg' => 'linear-gradient(145deg,#FFB31F,#F09400)', 'edge' => '#A35F00', 'fg' => '#031A52',
         'sub' => 'Members', 'subVal' => $allSocietysMemberCount],
        ['value' => $currentYearSocietiesLists, 'label' => 'New Societies This Year', 'icon' => 'fa-institution', 'bg' => 'linear-gradient(145deg,#5BC0E8,#2C8FC4)', 'edge' => '#1B6690', 'fg' => '#031A52',
         'sub' => null, 'subVal' => null],
        ['value' => $droppedSocietiesLists, 'label' => 'Societies Dropped', 'icon' => 'fa-times-circle', 'bg' => 'linear-gradient(145deg,#0B2466,#031A52)', 'edge' => '#000B2E', 'fg' => '#fff',
         'sub' => null, 'subVal' => null],
    ];
    $adColors = [['#0A33A0','#031A52'],['#E08A00','#A35F00'],['#2C8FC4','#1B6690'],['#06257A','#021548']];
@endphp
<style>
.ad3d{font-family:Inter,-apple-system,'Segoe UI',Roboto,sans-serif;color:#0F1B33;display:flex;flex-direction:column;gap:24px}
.ad3d .ad-title{margin:0;font-size:28px;font-weight:700;color:#031A52;letter-spacing:-.01em}
.ad3d .ad-sub{font-size:13px;color:#4A5B7A;margin-top:4px}
.ad3d .ad-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:22px;perspective:1000px}
.ad3d .ad-tile{position:relative;border-radius:22px;padding:22px;min-height:150px;overflow:hidden;transform-style:preserve-3d;
  transition:transform .3s cubic-bezier(.2,.8,.2,1),box-shadow .3s;animation:adIn .7s cubic-bezier(.2,.8,.2,1) both}
.ad3d .ad-tile:nth-child(2){animation-delay:.08s}.ad3d .ad-tile:nth-child(3){animation-delay:.16s}.ad3d .ad-tile:nth-child(4){animation-delay:.24s}
.ad3d .ad-tile:hover{transform:translateY(-6px) rotateX(6deg) rotateY(-4deg)}
.ad3d .ad-tile::after{content:"";position:absolute;width:180px;height:180px;right:-50px;top:-60px;border-radius:50%;background:rgba(255,255,255,.14);pointer-events:none}
.ad3d .ad-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;position:relative;z-index:1}
.ad3d .ad-val{font-size:36px;font-weight:800;line-height:1;letter-spacing:-.02em}
.ad3d .ad-lbl{font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;margin-top:8px;opacity:.92}
.ad3d .ad-ico{width:58px;height:58px;border-radius:16px;background:rgba(255,255,255,.95);display:flex;align-items:center;justify-content:center;font-size:26px;flex:none;
  box-shadow:0 5px 0 rgba(0,0,0,.18),0 14px 22px -8px rgba(0,0,0,.35);transform:translateZ(30px)}
.ad3d .ad-foot{position:relative;z-index:1;margin-top:18px;padding-top:12px;border-top:1px solid rgba(255,255,255,.25);font-size:13px;display:flex;justify-content:space-between;gap:8px}
.ad3d .ad-foot b{font-size:15px}
.ad3d .ad-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:22px}
.ad3d .ad-card{background:#fff;border-radius:22px;padding:22px;box-shadow:0 6px 0 #D3DCEC,0 18px 34px rgba(3,26,82,.08);min-width:0;animation:adIn .7s .3s cubic-bezier(.2,.8,.2,1) both}
.ad3d .ad-h3{margin:0 0 14px;font-size:13px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#031A52;display:flex;align-items:center;gap:10px}
.ad3d .ad-h3 i{width:30px;height:30px;border-radius:9px;background:#FFF1D6;color:#A35F00;display:inline-flex;align-items:center;justify-content:center;font-size:14px;box-shadow:0 3px 0 #F3D9A8}
.ad3d .ad-item{display:flex;align-items:center;gap:12px;padding:12px;border-radius:14px;transition:background .2s}
.ad3d .ad-item:hover{background:#F2F7FF}
.ad3d .ad-item + .ad-item{border-top:1px solid #EEF2F8}
.ad3d .ad-badge{width:40px;height:40px;border-radius:12px;color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex:none}
.ad3d .ad-name{font-weight:600;font-size:14px;line-height:1.35}
.ad3d .ad-meta{font-size:12px;color:#4A5B7A}
.ad3d .ad-count{margin-left:auto;font-size:12px;font-weight:700;background:#E8EEFF;color:#0A2A8F;padding:4px 10px;border-radius:999px;white-space:nowrap}
.ad3d details summary{cursor:pointer;color:#0A33A0;font-weight:600;font-size:12px;margin-top:4px}
.ad3d .ad-list{font-size:12.5px;color:#3A4A68;line-height:1.5;margin-top:4px}
.ad3d .ad-scroll{max-height:520px;overflow:auto;margin:0 -6px;padding:0 6px}
@keyframes adIn{from{opacity:0;transform:perspective(900px) translateY(26px) rotateX(12deg)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion: reduce){.ad3d .ad-tile,.ad3d .ad-card{animation:none;transition:none}}
</style>

<div class="ad3d">
    <div>
        <h2 class="ad-title">Admin Dashboard</h2>
        <div class="ad-sub">Easy Logics Technology · all resellers and societies at a glance</div>
    </div>

    <section class="ad-tiles" aria-label="Summary">
        @foreach($adTiles as $t)
        <div class="ad-tile" style="background:{{ $t['bg'] }};color:{{ $t['fg'] }};box-shadow:0 8px 0 {{ $t['edge'] }},0 24px 40px -14px rgba(3,26,82,.45);">
            <div class="ad-top">
                <div>
                    <div class="ad-val" data-count="{{ (int) $t['value'] }}">{{ number_format($t['value']) }}</div>
                    <div class="ad-lbl">{{ $t['label'] }}</div>
                </div>
                <span class="ad-ico" aria-hidden="true" style="color:{{ $t['edge'] }}"><i class="fa {{ $t['icon'] }}"></i></span>
            </div>
            @if($t['sub'])
            <div class="ad-foot"><span>{{ $t['sub'] }}</span><b>{{ number_format($t['subVal']) }}</b></div>
            @endif
        </div>
        @endforeach
    </section>

    <div class="ad-grid">
        <section class="ad-card" aria-labelledby="adRecent">
            <h3 class="ad-h3" id="adRecent"><i class="fa fa-clock-o" aria-hidden="true"></i>Recent Societies</h3>
            <div class="ad-scroll">
                @php $n = 0; @endphp
                @forelse($allSocietiesLists as $user)
                    @foreach($user->societies as $society)
                    @php
                        $c = $adColors[$n++ % count($adColors)];
                        $ini = collect(preg_split('/\s+/', trim(preg_replace('/[^A-Za-z ]/', ' ', (string) $society->society_name))))->filter()->take(2)->map(fn ($w) => strtoupper($w[0]))->implode('');
                    @endphp
                    <div class="ad-item">
                        <span class="ad-badge" aria-hidden="true" style="background:{{ $c[0] }};box-shadow:0 4px 0 {{ $c[1] }}">{{ $ini ?: '?' }}</span>
                        <div style="min-width:0;">
                            <div class="ad-name">{{ $society->society_name }}</div>
                            <div class="ad-meta">{{ '@' . $user->username }}</div>
                        </div>
                    </div>
                    @endforeach
                @empty
                    <div class="ad-meta" style="padding:12px;">No societies found</div>
                @endforelse
            </div>
        </section>

        <section class="ad-card" aria-labelledby="adResellers">
            <h3 class="ad-h3" id="adResellers"><i class="fa fa-users" aria-hidden="true"></i>Reseller Assignments</h3>
            <div class="ad-scroll">
                @forelse($resellerAssignSocietys as $i => $reseller)
                @php
                    $c = $adColors[$i % count($adColors)];
                    $rName = $reseller['resellerData']['username'] ?? '';
                    $list = collect($reseller['assignSocietiesData'] ?? [])->pluck('society_name')->filter()->values();
                @endphp
                <div class="ad-item" style="align-items:flex-start;">
                    <span class="ad-badge" aria-hidden="true" style="background:{{ $c[0] }};box-shadow:0 4px 0 {{ $c[1] }}">{{ strtoupper(substr($rName, 0, 2)) ?: '?' }}</span>
                    <div style="min-width:0; flex:1;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <div class="ad-name">{{ $rName }}</div>
                            <span class="ad-count">{{ $list->count() }} {{ $list->count() === 1 ? 'society' : 'societies' }}</span>
                        </div>
                        @if($list->isEmpty())
                            <div class="ad-meta">No society assigned</div>
                        @else
                            <div class="ad-list">{{ $list->take(3)->implode(', ') }}{{ $list->count() > 3 ? '…' : '' }}</div>
                            @if($list->count() > 3)
                            <details>
                                <summary>Show all {{ $list->count() }}</summary>
                                <div class="ad-list">{{ $list->implode(', ') }}</div>
                            </details>
                            @endif
                        @endif
                    </div>
                </div>
                @empty
                    <div class="ad-meta" style="padding:12px;">No resellers found</div>
                @endforelse
            </div>
        </section>
    </div>
</div>

<script>
(function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    document.querySelectorAll('.ad3d [data-count]').forEach(function (el) {
        var end = parseInt(el.dataset.count, 10) || 0, t0 = null, dur = 1100;
        if (end < 2) return;
        function step(t) {
            if (!t0) t0 = t;
            var p = Math.min((t - t0) / dur, 1), v = Math.round(end * (1 - Math.pow(1 - p, 3)));
            el.textContent = v.toLocaleString('en-US');
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    });
})();
</script>
@endsection
