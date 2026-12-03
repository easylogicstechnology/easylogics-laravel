@extends('layouts.app')
@section('title', 'App Activity Logs - EasyLogics')
@section('content')
@include('admin.app-rights._style')
<div class="page-header"><h2>App Activity Logs</h2></div>

<div class="card" style="margin-bottom:16px;">
    <div style="display:flex;gap:8px;margin-bottom:10px;">
        <a href="{{ route('admin.appRights.activity', array_filter(['reseller' => $filters['reseller'], 'society' => $filters['society'] ?: null])) }}" class="btn btn-sm {{ $type === 'app' ? 'btn-primary' : '' }}">App logins &amp; log-outs</a>
        <a href="{{ route('admin.appRights.activity', array_filter(['type' => 'rights', 'reseller' => $filters['reseller'], 'society' => $filters['society'] ?: null])) }}" class="btn btn-sm {{ $type === 'rights' ? 'btn-primary' : '' }}">Rights changes</a>
    </div>
    <form method="GET" action="{{ route('admin.appRights.activity') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        @if ($type === 'rights')<input type="hidden" name="type" value="rights">@endif
        @include('admin.app-rights._filters')
        @if ($type === 'app')
            <select name="action" class="form-control" style="max-width:170px;" onchange="this.form.submit()">
                <option value="">All actions</option>
                @foreach (['login' => 'Logged in', 'blocked' => 'Login refused', 'revoked' => 'Logged out by system/admin'] as $k => $l)
                    <option value="{{ $k }}" {{ $filters['action'] === $k ? 'selected' : '' }}>{{ $l }}</option>
                @endforeach
            </select>
        @endif
        <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" style="max-width:160px;">
        <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" style="max-width:160px;">
        <button type="submit" class="btn btn-sm btn-primary">Show</button>
        <span class="ar-meta" style="margin:0;">{{ $page->total() }} record(s)</span>
    </form>
</div>

<div class="card">
    <div style="overflow-x:auto;">
        <table class="ar-table">
            @if ($type === 'rights')
                <thead><tr><th>Date / time</th><th>Changed by</th><th>Reseller</th><th>Society</th><th>Right</th><th>Old</th><th>New</th><th>IP</th></tr></thead>
                <tbody>
                @forelse ($page as $h)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $h->actor_name }} <small style="color:#999;">({{ $h->actor_role }})</small></td>
                        <td>{{ $h->reseller_username ?? '-' }}</td>
                        <td>{{ $h->society_name ?? ($h->scope === 'reseller' ? 'All (reseller maximum)' : '-') }}</td>
                        <td>{{ $features[$h->feature_key] ?? $h->feature_key }}</td>
                        <td><span class="ar-chip {{ $h->old_value ? 'ar-on' : 'ar-off' }}">{{ $h->old_value ? 'ON' : 'OFF' }}</span></td>
                        <td><span class="ar-chip {{ $h->new_value ? 'ar-on' : 'ar-off' }}">{{ $h->new_value ? 'ON' : 'OFF' }}</span></td>
                        <td>{{ $h->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;color:#999;">No rights changes for this choice.</td></tr>
                @endforelse
                </tbody>
            @else
                <thead><tr><th>Date / time</th><th>Action</th><th>Role</th><th>App user</th><th>Society</th><th>Device</th><th>Details</th><th>By</th><th>IP</th></tr></thead>
                <tbody>
                @forelse ($page as $a)
                    @php $chip = ['login' => ['ar-on', 'Logged in'], 'blocked' => ['ar-off', 'Login refused'], 'revoked' => ['ar-warn', 'Logged out'], 'logout' => ['ar-grey', 'Logged out']][$a->action] ?? ['ar-grey', $a->action]; @endphp
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('d/m/Y H:i:s') }}</td>
                        <td><span class="ar-chip {{ $chip[0] }}">{{ $chip[1] }}</span></td>
                        <td>{{ ['member' => 'Member', 'guard' => 'Guard', 'admin' => 'Society admin'][$a->token_kind] ?? ($a->token_kind ? $a->token_kind : 'All') }}</td>
                        <td>{{ $a->guard_name ?? $a->username ?? '-' }}</td>
                        <td>{{ $a->society_name ?? '-' }}</td>
                        <td>{{ $a->device ?? '-' }}</td>
                        <td>{{ $a->detail }}</td>
                        <td>{{ $a->actor_username ?? '-' }}</td>
                        <td>{{ $a->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" style="text-align:center;color:#999;">No app activity for this choice.</td></tr>
                @endforelse
                </tbody>
            @endif
        </table>
    </div>
    <div style="margin-top:10px;">{{ $page->links() }}</div>
</div>
@endsection
