@extends('layouts.app')
@section('title', 'App Login Management - EasyLogics')
@section('content')
@include('admin.app-rights._style')
<div class="page-header"><h2>App Login Management</h2></div>

<div class="card" style="margin-bottom:16px;">
    <form method="GET" action="{{ route('admin.appRights.logins') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        @include('admin.app-rights._filters')
        <select name="kind" class="form-control" style="max-width:180px;" onchange="this.form.submit()">
            <option value="">All app users</option>
            <option value="member" {{ $filters['kind'] === 'member' ? 'selected' : '' }}>Members</option>
            <option value="guard" {{ $filters['kind'] === 'guard' ? 'selected' : '' }}>Security guards</option>
            <option value="admin" {{ $filters['kind'] === 'admin' ? 'selected' : '' }}>Society admins</option>
        </select>
        <span class="ar-meta" style="margin:0;">{{ $page->total() }} active app login(s)</span>
    </form>
    @if ($filters['society'])
        <form method="POST" action="{{ route('admin.appRights.logins.revokeSociety', $filters['society']) }}" style="margin-top:10px;"
              onsubmit="return confirm('Log out {{ $filters['kind'] ? $filters['kind'] . ' ' : '' }}app users of this society on every phone?');">
            @csrf
            <input type="hidden" name="kind" value="{{ $filters['kind'] }}">
            <button type="submit" class="btn btn-danger btn-sm">Log out all {{ $filters['kind'] ? $filters['kind'] . 's' : 'app users' }} of this society</button>
        </form>
    @endif
</div>

<div class="card">
    <div style="overflow-x:auto;">
        <table class="ar-table">
            <thead><tr><th>App user</th><th>Role</th><th>Society</th><th>Device</th><th>Logged in</th><th>Last used</th><th>Valid till</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r->who }}</td>
                    <td><span class="ar-chip {{ $r->kind === 'guard' ? 'ar-warn' : ($r->kind === 'admin' ? 'ar-off' : 'ar-on') }}">{{ ['member' => 'Member', 'guard' => 'Guard', 'admin' => 'Society admin'][$r->kind] }}</span></td>
                    <td>{{ $names[$r->society_id] ?? ('#' . $r->society_id) }}</td>
                    <td>{{ $r->device }}</td>
                    <td>{{ $r->created_at ? \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i') : '-' }}</td>
                    <td>{{ $r->last_used_at ? \Illuminate\Support\Carbon::parse($r->last_used_at)->format('d/m/Y H:i') : '-' }}</td>
                    <td>{{ $r->expires_at ? \Illuminate\Support\Carbon::parse($r->expires_at)->format('d/m/Y') : '-' }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.appRights.logins.revoke', $r->id) }}" onsubmit="return confirm('Log out this phone? It must log in again.');">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm">Log out</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;color:#999;">No active app logins for this choice.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:10px;">{{ $page->links() }}</div>
</div>
@endsection
