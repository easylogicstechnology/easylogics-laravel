@extends('layouts.app')
@section('title', 'Gate Register - EasyLogics')
@section('content')
@include('society.gate._nav', ['heading' => '📋 Gate register'])
<form method="get" action="{{ route('society.memberApp.register') }}" style="margin-bottom:12px;display:flex;gap:8px;align-items:center;">
    <label style="margin:0;">Date</label>
    <input type="date" name="date" value="{{ $date }}" class="form-control" style="width:180px;">
    <button class="btn btn-default btn-sm">Show</button>
</form>
<div class="card" style="margin-bottom:16px;">
    <h4>Visitors – {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} ({{ count($visitors) }})</h4>
    @if (!$visitors)
        <div class="alert alert-info">No visitors on this day.</div>
    @else
        <table class="table table-bordered" style="font-size:13px;">
            <thead><tr><th>#</th><th>Visitor</th><th>Flat</th><th>Purpose</th><th>Vehicle</th><th>Status</th><th>Allowed by</th><th>In</th><th>Out</th></tr></thead>
            <tbody>
            @foreach ($visitors as $v)
                <tr>
                    <td>{{ $v['id'] }}</td>
                    <td>{{ $v['visitor_name'] }}@if ($v['mobile'])<br><span style="color:#666">{{ $v['mobile'] }}</span>@endif @if ($v['people'] > 1)<br><span style="color:#666">{{ $v['people'] }} people</span>@endif</td>
                    <td>{{ $v['flat'] }}<br><span style="color:#666">{{ $v['member_name'] }}</span></td>
                    <td>{{ $v['purpose'] }}</td>
                    <td>{{ $v['vehicle_no'] }}</td>
                    <td>{{ ucfirst($v['status']) }}</td>
                    <td>{{ $v['approved_by'] === 'guard' ? 'Guard (phone call)' : ($v['approved_by'] === 'member' ? 'Member (app)' : '') }}</td>
                    <td>{{ $v['in_at'] ? substr($v['in_at'], 11) : '' }}</td>
                    <td>{{ $v['out_at'] ? substr($v['out_at'], 11) : '' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
<div class="card">
    <h4>Attendance – {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} ({{ count($attendance) }})</h4>
    @if (!$attendance)
        <div class="alert alert-info">No attendance on this day.</div>
    @else
        <table class="table table-bordered" style="font-size:13px;">
            <thead><tr><th>Name</th><th>Type</th><th>In</th><th>Out</th></tr></thead>
            <tbody>
            @foreach ($attendance as $a)
                <tr><td>{{ $a['name'] }}</td><td>{{ $a['extra'] }}</td><td>{{ $a['in_at'] ? substr($a['in_at'], 11) : '' }}</td><td>{{ $a['out_at'] ? substr($a['out_at'], 11) : 'still inside' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
