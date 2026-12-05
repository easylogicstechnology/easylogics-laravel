@extends('layouts.app')

@section('title', 'Reseller Dashboard - EasyLogics')

@section('content')
<div class="e3">
<div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-end; gap:12px;">
    <div>
        <h2 class="e3-title">Reseller Dashboard</h2>
        <div class="e3-sub">Your societies and members at a glance</div>
    </div>
    @if(Auth::user()->hasPermission('software', 'add'))
    <a href="{{ route('reseller.societies.create') }}" class="e3-btn orange"><i class="fa fa-plus" aria-hidden="true"></i> Create Society</a>
    @endif
</div>

@if(!empty($subscriptionExpiry))
    @php
        $__daysLeft = (int) ceil((strtotime($subscriptionExpiry) - strtotime(date('Y-m-d'))) / 86400);
        $__isExpired = $__daysLeft < 0;
        $__isSoon = !$__isExpired && $__daysLeft <= 15;
        $__bannerBg = $__isExpired ? '#FDE8E8' : ($__isSoon ? '#FFF1D6' : '#E8F7EE');
        $__bannerColor = $__isExpired ? '#8A1C1C' : ($__isSoon ? '#7A4300' : '#0B5A33');
    @endphp
    <div class="e3-note" style="background:{{ $__bannerBg }}; color:{{ $__bannerColor }};">
        <strong>Subscription Expiry:</strong> {{ \Carbon\Carbon::parse($subscriptionExpiry)->format('d-M-Y') }}
        @if($__isExpired)
            &mdash; <strong>Expired {{ abs($__daysLeft) }} day(s) ago.</strong> Please renew to continue.
        @elseif($__isSoon)
            &mdash; Expiring in {{ $__daysLeft }} day(s). Please renew soon.
        @else
            &mdash; {{ $__daysLeft }} day(s) remaining.
        @endif
    </div>
@endif

@if(!empty($awaitingConfirmationCount))
    <div class="e3-note" style="background:#E8F4FB; color:#0B4A6B;">
        <strong>{{ $awaitingConfirmationCount }} complaint(s)</strong> marked resolved by Admin - please confirm the fix or reopen them.
        <a href="{{ route('reseller.complaints') }}" style="color:#0B4A6B; font-weight:700; text-decoration:underline;">Review now &raquo;</a>
    </div>
@endif

<section class="e3-tiles" aria-label="Summary">
    <div class="e3-tile t-navy">
        <div class="e3-top"><div><div class="e3-val" data-e3-count="{{ (int) $totalSocieties }}">{{ $totalSocieties }}</div><div class="e3-lbl">Total Societies</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-building"></i></span></div>
        <div class="e3-foot"><div>Active<b>{{ $activeSocieties }}</b></div></div>
    </div>
    <div class="e3-tile t-orange">
        <div class="e3-top"><div><div class="e3-val" data-e3-count="{{ (int) $totalMembers }}">{{ number_format($totalMembers) }}</div><div class="e3-lbl">Total Members</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-users"></i></span></div>
    </div>
    <div class="e3-tile t-sky">
        <div class="e3-top"><div><div class="e3-val" data-e3-count="{{ (int) $newThisYear }}">{{ $newThisYear }}</div><div class="e3-lbl">New Societies This Year</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-institution"></i></span></div>
        <div class="e3-foot"><div>Added in<b>{{ date('Y') }}</b></div></div>
    </div>
    <div class="e3-tile t-deep">
        <div class="e3-top"><div><div class="e3-val" data-e3-count="{{ (int) $droppedThisYear }}">{{ $droppedThisYear }}</div><div class="e3-lbl">Inactive Societies</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-pause-circle"></i></span></div>
        <div class="e3-foot"><div>Status<b>Inactive</b></div></div>
    </div>
</section>

<section class="e3-card" aria-labelledby="e3Overview">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:10px;">
        <h3 id="e3Overview" style="margin:0;"><span class="e3-hi" aria-hidden="true"><i class="fa fa-th-list"></i></span>Societies Overview</h3>
        <label style="display:flex; align-items:center; gap:8px;">
            <span style="position:absolute; left:-9999px;">Search society</span>
            <input type="search" id="society-search" class="e3-input" placeholder="Search society..." oninput="filterSocieties()" style="width:240px;">
        </label>
    </div>
    <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th>#</th><th>Society Name</th><th>Code</th><th style="text-align:right;">Members</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody id="society-table-body">
                @forelse($assignedSocieties as $index => $assigned)
                <tr data-name="{{ strtolower($assigned->society->society_name ?? '') }}">
                    <td style="color:#4A5B7A;">{{ $index + 1 }}</td>
                    <td><strong>{{ $assigned->society->society_name ?? '-' }}</strong></td>
                    <td><code style="font:600 12px ui-monospace,monospace; background:#EEF2F9; padding:4px 8px; border-radius:6px;">{{ $assigned->society->society_code ?? '-' }}</code></td>
                    <td style="text-align:right; font-weight:700;">{{ $societyMemberCounts[$assigned->societie_id] ?? 0 }}</td>
                    <td>
                        @if($assigned->society && $assigned->society->status == 1)
                            <span class="e3-pill on">Active</span>
                        @else
                            <span class="e3-pill off">Inactive</span>
                        @endif
                    </td>
                    <td>
                        @if($assigned->society && $assigned->society->status == 1)
                        <form method="POST" action="{{ route('reseller.societies.switch', $assigned->societie_id) }}" style="display:inline;">
                            @csrf
                            <button type="submit" class="e3-btn">Open Society</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align:center; color:#4A5B7A; padding:24px;">No societies assigned. <a href="{{ route('reseller.societies.create') }}">Create your first society</a></td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div id="society-count" style="font-size:12px; color:#4A5B7A; margin-top:10px; text-align:right;">Total: {{ $totalSocieties }} societies</div>
</section>
</div>

<script>
function filterSocieties() {
    var query = document.getElementById('society-search').value.toLowerCase().trim();
    var rows = document.querySelectorAll('#society-table-body tr[data-name]');
    var visible = 0;
    rows.forEach(function(row) {
        var name = row.getAttribute('data-name') || '';
        if (name.indexOf(query) !== -1) {
            row.style.display = '';
            visible++;
        } else {
            row.style.display = 'none';
        }
    });
    document.getElementById('society-count').textContent = query ? 'Showing: ' + visible + ' of {{ $totalSocieties }}' : 'Total: {{ $totalSocieties }} societies';
}
</script>
@endsection
