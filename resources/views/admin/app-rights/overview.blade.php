@extends('layouts.app')
@section('title', 'ELT APP Rights Management - EasyLogics')
@section('content')
@include('admin.app-rights._style')
<div class="page-header"><h2>ELT APP Rights Management</h2></div>
<div class="card">
    <p class="ar-meta" style="margin-top:0;">Every reseller's maximum at a glance. <span class="ar-dot on"></span> ON &nbsp; <span class="ar-dot off"></span> OFF. Click a reseller to change its rights.</p>
    <div style="overflow-x:auto;">
        <table class="ar-table ar-overview">
            <thead><tr><th>Reseller</th><th>Societies</th>
                @foreach ($features as $label)<th class="ar-rot">{{ $label }}</th>@endforeach
            </tr></thead>
            <tbody>
            @forelse ($resellers as $r)
                <tr>
                    <td><a href="{{ route('admin.appRights.resellers.edit', $r->id) }}"><strong>{{ $r->name }}</strong></a><br><small style="color:#999;">{{ $r->username }}</small></td>
                    <td class="c">{{ $r->societies }}</td>
                    @foreach ($features as $key => $label)
                        @php $on = !$r->suspended && !in_array($key, $r->off, true); @endphp
                        <td class="c" title="{{ $label }}: {{ $on ? 'ON' : 'OFF' }}"><span class="ar-dot {{ $on ? 'on' : 'off' }}"></span></td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="18" style="text-align:center;color:#999;">No resellers found</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
