@extends('layouts.app')
@section('title', 'Manage Resellers - EasyLogics')
@section('content')
@include('admin.app-rights._style')
<div class="page-header">
    <h2>Manage Resellers</h2>
    <a href="{{ route('admin.societies.create') }}" class="btn btn-primary">Add Reseller / Society</a>
</div>

<div class="card">
    <div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;flex-wrap:wrap;">
        <input type="search" id="arSearch" class="form-control" style="max-width:340px;" placeholder="&#128269; Search name, username, mobile, city" oninput="arFilter()">
        <select id="arStatus" class="form-control" style="max-width:200px;" onchange="arFilter()">
            <option value="">All resellers</option>
            <option value="active">App active</option>
            <option value="suspended">App suspended</option>
            <option value="limited">Some rights OFF</option>
            <option value="expired">Subscription expired</option>
        </select>
        <span id="arCount" style="font-size:12px;color:#666;"></span>
    </div>
    <div style="overflow-x:auto;">
        <table class="ar-table" id="arTable">
            <thead><tr><th>#</th><th>Reseller</th><th>Username</th><th>Mobile</th><th>City</th><th>Societies</th><th>Subscription</th><th>ELT App</th><th>Rights</th><th>Action</th></tr></thead>
            <tbody>
            @forelse ($resellers as $i => $r)
                @php
                    $tags = [$r->suspended ? 'suspended' : 'active'];
                    if (count($r->off) && !$r->suspended) { $tags[] = 'limited'; }
                    if ($r->expired) { $tags[] = 'expired'; }
                @endphp
                <tr data-text="{{ strtolower($r->name . ' ' . $r->username . ' ' . $r->contact_no . ' ' . $r->city) }}" data-tags="{{ implode(' ', $tags) }}">
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $r->name }}</strong>@if ((int) $r->user_status !== 1) <span class="ar-chip ar-grey">Login off</span>@endif</td>
                    <td>{{ $r->username }}</td>
                    <td>{{ $r->contact_no }}</td>
                    <td>{{ $r->city }}</td>
                    <td>{{ $r->societies }}</td>
                    <td>
                        @if ($r->subscription_expiry)
                            <span class="ar-chip {{ $r->expired ? 'ar-off' : 'ar-on' }}">{{ $r->expired ? 'Expired' : 'Till' }} {{ date('d/m/Y', strtotime($r->subscription_expiry)) }}</span>
                        @else - @endif
                    </td>
                    <td><span class="ar-chip {{ $r->suspended ? 'ar-off' : 'ar-on' }}">{{ $r->suspended ? 'Suspended' : 'Active' }}</span></td>
                    <td>
                        @if ($r->suspended) <span class="ar-chip ar-off">All OFF</span>
                        @elseif (count($r->off)) <span class="ar-chip ar-warn">{{ 16 - count($r->off) }}/16 ON</span>
                        @else <span class="ar-chip ar-on">16/16 ON</span>
                        @endif
                    </td>
                    <td><a href="{{ route('admin.appRights.resellers.edit', $r->id) }}" class="btn btn-primary btn-sm">Edit / App Rights</a></td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center;color:#999;">No resellers found</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<script>
function arFilter() {
    var q = document.getElementById('arSearch').value.trim().toLowerCase(), st = document.getElementById('arStatus').value, n = 0;
    document.querySelectorAll('#arTable tbody tr[data-text]').forEach(function (tr) {
        var ok = (!q || tr.dataset.text.indexOf(q) !== -1) && (!st || (' ' + tr.dataset.tags + ' ').indexOf(' ' + st + ' ') !== -1);
        tr.style.display = ok ? '' : 'none'; if (ok) { n++; }
    });
    document.getElementById('arCount').textContent = n + ' reseller(s)';
}
arFilter();
</script>
@endsection
