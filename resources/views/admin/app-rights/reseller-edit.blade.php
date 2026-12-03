@extends('layouts.app')
@section('title', 'Reseller App Rights - EasyLogics')
@section('content')
@include('admin.app-rights._style')
<div class="page-header">
    <h2>{{ $reseller->name }} <small style="font-size:14px;color:#888;">({{ $reseller->username }})</small></h2>
    <a href="{{ route('admin.appRights.resellers') }}" class="btn btn-sm">&larr; All resellers</a>
</div>

<div class="card" style="margin-bottom:16px;">
    <table class="ar-table" style="margin:0;">
        <tr><th style="width:180px;">Mobile</th><td>{{ $reseller->contact_no ?: '-' }}</td><th style="width:180px;">Email</th><td>{{ $reseller->email ?: '-' }}</td></tr>
        <tr><th>City</th><td>{{ $reseller->city ?: '-' }}</td><th>Subscription</th>
            <td>@if ($reseller->subscription_expiry)<span class="ar-chip {{ $reseller->expired ? 'ar-off' : 'ar-on' }}">{{ $reseller->expired ? 'Expired' : 'Till' }} {{ date('d/m/Y', strtotime($reseller->subscription_expiry)) }}</span>@else - @endif</td></tr>
        <tr><th>Societies</th><td>{{ $reseller->societies }}</td><th>ELT App</th>
            <td><span class="ar-chip {{ $reseller->suspended ? 'ar-off' : 'ar-on' }}">{{ $reseller->suspended ? 'Suspended' : 'Active' }}</span></td></tr>
    </table>
    <div class="ar-meta">Profile details are edited where they are today (Manage Societies). This page sets the reseller's ELT APP rights.</div>
</div>

<div class="card">
    <h3 style="margin-top:0;">ELT APP RIGHTS</h3>
    <p class="ar-meta" style="margin-top:0;">This is the <strong>maximum</strong> for all {{ $reseller->societies }} societies of this reseller. A society can be given less, never more.
        Switching OFF <em>ELT Society Mobile App</em>, <em>Member Login</em>, <em>Security Guard App</em> or <em>Society Dashboard</em> logs those users out right away.</p>
    @include('admin.app-rights._card', [
        'action' => route('admin.appRights.resellers.save', $reseller->id),
        'values' => $rights,
        'note' => $lastChange ? 'Last changed by ' . $lastChange->actor_name . ' on ' . \Illuminate\Support\Carbon::parse($lastChange->created_at)->format('d/m/Y H:i') : 'Never changed - all rights are at the default (ON).',
    ])
</div>

<div class="card" style="margin-top:16px;">
    <h3 style="margin-top:0;">Societies of this reseller</h3>
    <div style="overflow-x:auto;">
        <table class="ar-table">
            <thead><tr><th>#</th><th>Society</th><th>Own limits</th><th></th></tr></thead>
            <tbody>
            @forelse ($societies as $i => $s)
                @php $n = count($societyOff[$s->id] ?? []); @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $s->society_name }}</td>
                    <td>@if ($n)<span class="ar-chip ar-warn">{{ $n }} right(s) OFF for this society</span>@else<span class="ar-chip ar-grey">Same as reseller</span>@endif</td>
                    <td><a class="btn btn-sm" href="{{ route('admin.appRights.societies', ['reseller' => $reseller->id, 'society' => $s->id]) }}">Society permissions</a></td>
                </tr>
            @empty
                <tr><td colspan="4" style="text-align:center;color:#999;">No society assigned (Manage Societies &rarr; Reseller Societies)</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@include('admin.app-rights._history')
<script>document.querySelector('.ar-form').dataset.scope = 'all {{ $reseller->societies }} societies of {{ addslashes($reseller->name) }}';</script>
@endsection
