@extends('layouts.app')

@section('title', 'My Societies - EasyLogics')

@section('content')
@php
    $rsTotal = $assignedSocieties->count();
    $rsMembers = array_sum($societyMemberCounts);
    $rsActive = $assignedSocieties->filter(fn ($a) => $a->society && (int) $a->society->status === 1)->count();
    $rsSms = $assignedSocieties->filter(fn ($a) => $a->society && $a->society->enable_sms === 'Y')->count();
    $rsColors = [['#0A33A0','#031A52'],['#E08A00','#A35F00'],['#2C8FC4','#1B6690'],['#06257A','#021548'],['#F5A300','#A35F00'],['#1446C8','#0A2A8F']];
@endphp
<style>
.rs3d{font-family:Inter,-apple-system,'Segoe UI',Roboto,sans-serif;color:#0F1B33;display:flex;flex-direction:column;gap:22px}
.rs3d h2.rs-title{margin:4px 0 0;font-size:30px;font-weight:700;letter-spacing:-.01em;color:#0F1B33}
.rs3d .rs-crumb{font-size:13px;color:#5B6B88}
.rs3d .rs-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px}
.rs3d .rs-btn{display:inline-flex;align-items:center;gap:8px;height:44px;padding:0 20px;border:0;border-radius:12px;font-weight:600;font-size:14px;text-decoration:none;cursor:pointer;transition:transform .15s,box-shadow .15s}
.rs3d .rs-btn:active{transform:translateY(3px)}
.rs3d .rs-btn-blue{background:#0A33A0;color:#fff;box-shadow:0 4px 0 #031A52,0 12px 22px rgba(10,51,160,.35)}
.rs3d .rs-btn-green{background:linear-gradient(135deg,#FFB31F,#F09400);color:#031A52;font-weight:700;height:48px;padding:0 28px;font-size:15px;box-shadow:0 4px 0 #A35F00,0 12px 22px rgba(245,163,0,.35)}
.rs3d .rs-btn-green:disabled{background:#A6B3C7;box-shadow:0 4px 0 #7E8BA0;cursor:not-allowed}
.rs3d .rs-card{background:#fff;border-radius:20px;padding:24px;box-shadow:0 6px 0 #D3DCEC,0 18px 34px rgba(15,27,51,.08)}
.rs3d .rs-h3{margin:0 0 16px;font-size:13px;letter-spacing:.1em;color:#3A4A68;font-weight:700;text-transform:uppercase}
.rs3d .rs-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;perspective:900px}
.rs3d .rs-tile{background:#fff;border-radius:20px;padding:20px;display:flex;align-items:center;gap:16px;box-shadow:0 6px 0 #D3DCEC,0 18px 34px rgba(15,27,51,.08);transition:transform .25s}
.rs3d .rs-tile:hover{transform:translateY(-4px) rotateX(4deg)}
.rs3d .rs-ico{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:16px;flex:none}
.rs3d .rs-num{font-size:30px;font-weight:700;line-height:1}
.rs3d .rs-lbl{font-size:13px;color:#5B6B88;margin-top:6px}
.rs3d .rs-field{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600;color:#3A4A68}
.rs3d .rs-field select,.rs3d .rs-search input{font:500 15px Inter,sans-serif;color:#0F1B33}
.rs3d .rs-field select{height:48px;border-radius:12px;border:1px solid #CBD5E6;background:#F7F9FD;padding:0 14px;box-shadow:inset 0 2px 4px rgba(15,27,51,.06)}
.rs3d .rs-tools{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:14px}
.rs3d .rs-seg{display:flex;background:#EEF2F9;border-radius:12px;padding:4px;gap:4px}
.rs3d .rs-seg button{height:36px;padding:0 14px;border:0;border-radius:9px;font:600 13px Inter,sans-serif;cursor:pointer;background:transparent;color:#5B6B88}
.rs3d .rs-seg button[aria-pressed="true"]{background:#fff;color:#0F1B33;box-shadow:0 2px 0 #D3DCEC}
.rs3d .rs-search{display:flex;align-items:center;gap:8px;height:44px;padding:0 14px;border-radius:12px;border:1px solid #CBD5E6;background:#F7F9FD;color:#5B6B88}
.rs3d .rs-search input{border:0;background:transparent;width:190px;outline:none;font-size:14px}
.rs3d table.rs-table{width:100%;min-width:860px;border-collapse:separate;border-spacing:0;font-size:14px;box-shadow:none}
.rs3d .rs-table th{text-align:left;color:#5B6B88;font-size:12px;letter-spacing:.06em;padding:10px 12px;border-bottom:1px solid #E3E9F3;background:transparent;font-weight:600;text-transform:uppercase}
.rs3d .rs-table td{padding:12px;border-bottom:1px solid #EEF2F8;vertical-align:middle;background:transparent}
.rs3d .rs-table tbody tr:hover td{background:#F2F7FF}
.rs3d .rs-badge{width:38px;height:38px;border-radius:11px;color:#fff;font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;flex:none}
.rs3d .rs-code{font:600 12px ui-monospace,monospace;background:#EEF2F9;padding:4px 8px;border-radius:6px;color:#2A3A58}
.rs3d .rs-chip{font-size:12px;font-weight:600;padding:4px 10px;border-radius:999px}
.rs3d .rs-on{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#067647;background:#DCFAE6;padding:4px 10px;border-radius:999px}
.rs3d .rs-off{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#5B6B88;background:#F1F4F9;padding:4px 10px;border-radius:999px}
.rs3d .rs-dot{width:7px;height:7px;border-radius:50%}
.rs3d .sr-only{position:absolute;left:-9999px}
.rs3d :focus-visible{outline:3px solid #F5A300;outline-offset:2px}
.rs3d .rs-tile{animation:rsIn .6s cubic-bezier(.2,.8,.2,1) both}.rs3d .rs-tile:nth-child(2){animation-delay:.08s}.rs3d .rs-tile:nth-child(3){animation-delay:.16s}.rs3d .rs-tile:nth-child(4){animation-delay:.24s}
@keyframes rsIn{from{opacity:0;transform:perspective(900px) translateY(24px) rotateX(12deg)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion: reduce){.rs3d .rs-tile{animation:none}}
</style>

<div class="rs3d">
    <div class="rs-head">
        <div>
            <div class="rs-crumb">Societies › Assigned</div>
            <h2 class="rs-title">My Assigned Societies</h2>
        </div>
        @if(Auth::user()->hasPermission('software', 'add'))
        <a href="{{ route('reseller.societies.create') }}" class="rs-btn rs-btn-blue">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Create Society</a>
        @endif
    </div>

    <section class="rs-stats" aria-label="Summary">
        <div class="rs-tile"><div class="rs-ico" aria-hidden="true" style="background:#0A33A0;box-shadow:0 5px 0 #031A52">S</div><div><div class="rs-num">{{ $rsTotal }}</div><div class="rs-lbl">Assigned societies</div></div></div>
        <div class="rs-tile"><div class="rs-ico" aria-hidden="true" style="background:#2C8FC4;box-shadow:0 5px 0 #1B6690">M</div><div><div class="rs-num">{{ $rsMembers }}</div><div class="rs-lbl">Total members</div></div></div>
        <div class="rs-tile"><div class="rs-ico" aria-hidden="true" style="background:#12B76A;box-shadow:0 5px 0 #0A7A46">A</div><div><div class="rs-num">{{ $rsActive }}</div><div class="rs-lbl">Active</div></div></div>
        <div class="rs-tile"><div class="rs-ico" aria-hidden="true" style="background:#F5A300;box-shadow:0 5px 0 #A35F00;color:#031A52;font-size:13px">SMS</div><div><div class="rs-num">{{ $rsSms }}</div><div class="rs-lbl">With SMS feature</div></div></div>
    </section>

    <section class="rs-card" aria-labelledby="rsPick">
        <h3 class="rs-h3" id="rsPick">Select Society &amp; Financial Year</h3>
        <form method="POST" action="" id="switchSocietyForm">
            @csrf
            <div style="display:flex; gap:16px; flex-wrap:wrap; align-items:flex-end;">
                <label class="rs-field" style="flex:2 1 280px;">Society name
                    <select name="society_id" id="society_select" required>
                        <option value="">Select Society</option>
                        @foreach($assignedSocieties as $assigned)
                            @if($assigned->society && $assigned->society->status == 1)
                            <option value="{{ $assigned->societie_id }}">{{ $assigned->society->society_name }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <label class="rs-field" style="flex:1 1 200px;">Financial year
                    <select name="financial_year_id" id="year_select" required>
                        <option value="">Select Year</option>
                    </select>
                </label>
                <button type="submit" class="rs-btn rs-btn-green" id="proceedBtn" disabled>Proceed →</button>
            </div>
        </form>
    </section>

    <section class="rs-card" aria-labelledby="rsAll">
        <div class="rs-tools">
            <h3 class="rs-h3" id="rsAll" style="margin:0;">All Assigned Societies <span style="color:#B85F00" id="rsShown">· {{ $rsTotal }} shown</span></h3>
            <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
                <div class="rs-seg" role="group" aria-label="Filter">
                    <button type="button" data-rs-filter="all" aria-pressed="true">All</button>
                    <button type="button" data-rs-filter="active" aria-pressed="false">Active</button>
                    <button type="button" data-rs-filter="sms" aria-pressed="false">SMS</button>
                </div>
                <label class="rs-search">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <span class="sr-only">Search societies</span>
                    <input type="search" id="rsSearch" placeholder="Search name or code" autocomplete="off">
                </label>
            </div>
        </div>
        <div style="overflow-x:auto;">
            <table class="rs-table">
                <thead>
                    <tr><th>#</th><th>Society</th><th>Code</th><th style="text-align:right;">Members</th><th>Features</th><th>Last Updated</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @forelse($assignedSocieties as $index => $assigned)
                    @php
                        $s = $assigned->society;
                        $c = $rsColors[$index % count($rsColors)];
                        $nm = $s->society_name ?? '';
                        $ini = collect(preg_split('/\s+/', trim(preg_replace('/[^A-Za-z ]/', ' ', $nm))))->filter()->take(2)->map(fn ($w) => strtoupper($w[0]))->implode('');
                        $isActive = $s && (int) $s->status === 1;
                        $hasSms = $s && $s->enable_sms === 'Y';
                    @endphp
                    <tr data-rs-row data-active="{{ $isActive ? 1 : 0 }}" data-sms="{{ $hasSms ? 1 : 0 }}" data-text="{{ strtolower($nm . ' ' . ($s->society_code ?? '') . ' ' . ($s->user->username ?? '')) }}">
                        <td style="color:#5B6B88;">{{ $index + 1 }}</td>
                        <td>
                            <div style="display:flex; align-items:center; gap:12px;">
                                <span class="rs-badge" aria-hidden="true" style="background:{{ $c[0] }};box-shadow:0 4px 0 {{ $c[1] }}">{{ $ini ?: '?' }}</span>
                                <div><div style="font-weight:600;">{{ $nm }}</div><div style="font-size:12px; color:#5B6B88;">{{ !empty($s->user->username) ? '@' . $s->user->username : 'No login yet' }}</div></div>
                            </div>
                        </td>
                        <td><span class="rs-code">{{ $s->society_code ?? '' }}</span></td>
                        <td style="text-align:right; font-weight:700; font-size:16px;">{{ $societyMemberCounts[$assigned->societie_id] ?? 0 }}</td>
                        <td>
                            @if($s)
                                @if($hasSms)
                                    <span class="rs-chip" style="background:#FFF1D6;color:#8A4B00;">SMS</span>
                                @else
                                    <span class="rs-chip" style="background:#F1F4F9;color:#5B6B88;">None</span>
                                @endif
                            @endif
                        </td>
                        <td style="color:#3A4A68;">{{ ($s && $s->udate) ? date('d/m/Y H:i', strtotime($s->udate)) : '' }}</td>
                        <td>
                            @if($isActive)
                                <span class="rs-on"><span class="rs-dot" aria-hidden="true" style="background:#12B76A"></span>Active</span>
                            @else
                                <span class="rs-off"><span class="rs-dot" aria-hidden="true" style="background:#98A2B3"></span>Inactive</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" style="text-align:center; color:#5B6B88; padding:28px;">No societies assigned</td></tr>
                    @endforelse
                    <tr id="rsEmpty" style="display:none;"><td colspan="7" style="text-align:center; color:#5B6B88; padding:28px;">No society matches your search.</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
(function () {
    var filter = 'all', q = '';
    var rows = document.querySelectorAll('[data-rs-row]');
    function apply() {
        var shown = 0;
        rows.forEach(function (r) {
            var ok = (filter === 'all' || (filter === 'active' && r.dataset.active === '1') || (filter === 'sms' && r.dataset.sms === '1'))
                && (!q || r.dataset.text.indexOf(q) !== -1);
            r.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        document.getElementById('rsShown').textContent = '· ' + shown + ' shown';
        document.getElementById('rsEmpty').style.display = (rows.length && !shown) ? '' : 'none';
    }
    document.querySelectorAll('[data-rs-filter]').forEach(function (b) {
        b.addEventListener('click', function () {
            filter = b.dataset.rsFilter;
            document.querySelectorAll('[data-rs-filter]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
            apply();
        });
    });
    document.getElementById('rsSearch').addEventListener('input', function () { q = this.value.trim().toLowerCase(); apply(); });
})();
</script>

<script>
document.getElementById('society_select').addEventListener('change', function() {
    var societyId = this.value;
    var yearSelect = document.getElementById('year_select');
    var proceedBtn = document.getElementById('proceedBtn');
    var form = document.getElementById('switchSocietyForm');

    yearSelect.innerHTML = '<option value="">Select Year</option>';
    proceedBtn.disabled = true;

    if (!societyId) return;

    form.action = "{{ url('reseller/societies/switch') }}/" + societyId;

    fetch("{{ url('reseller/societies/years') }}/" + societyId, {
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json'
        }
    })
    .then(function(r) { return r.json(); })
    .then(function(years) {
        yearSelect.innerHTML = '<option value="">Select Year</option>';
        if (years.length === 0) {
            yearSelect.innerHTML = '<option value="">No years mapped</option>';
            return;
        }

        var today = new Date();
        var todayStr = today.getFullYear() + '-' + String(today.getMonth()+1).padStart(2,'0') + '-' + String(today.getDate()).padStart(2,'0');
        var currentId = null;
        var latestId = years[0].id;

        years.forEach(function(y) {
            var s = (y.year_start_date || '').substring(0, 10);
            var e = (y.year_end_date || '').substring(0, 10);
            if (s && e && todayStr >= s && todayStr <= e) currentId = y.id;
        });

        if (currentId === null) currentId = latestId;

        years.forEach(function(y) {
            var opt = document.createElement('option');
            opt.value = y.id;
            opt.textContent = y.year;
            if (y.id == currentId) opt.selected = true;
            yearSelect.appendChild(opt);
        });

        proceedBtn.disabled = false;
    });
});

document.getElementById('year_select').addEventListener('change', function() {
    document.getElementById('proceedBtn').disabled = !this.value;
});
</script>
@endsection
