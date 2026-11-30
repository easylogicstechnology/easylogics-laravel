@extends('layouts.app')
@section('title', 'Create Member Logins')
@section('content')
<div class="page-header">
    <h2>Create Member Logins</h2>
</div>

@if(!empty($newLogins))
<div class="card" style="border:2px solid #f0ad4e; margin-bottom:16px;">
    <h3 style="font-size:15px; margin-bottom:6px;">New logins - note these now</h3>
    <p style="color:#a94442; font-size:13px; margin-bottom:10px;">The passwords are shown only on this page. Download the CSV and give each member their username and password (website and ELT Society app).</p>
    <a href="{{ route('society.createMemberLogins', ['download' => 1]) }}" class="btn btn-sm btn-success" style="margin-bottom:10px;">Download logins (CSV)</a>
    <table class="table">
        <thead><tr><th>Member ID</th><th>Flat No</th><th>Member Name</th><th>Username</th><th>Password</th></tr></thead>
        <tbody>
        @foreach($newLogins as $r)
            <tr><td>{{ $r['member_id'] }}</td><td>{{ $r['flat'] }}</td><td>{{ $r['name'] }}</td><td><b>{{ $r['username'] }}</b></td><td><b>{{ $r['password'] }}</b></td></tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif

<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
        <div>
            <b>{{ $members->count() }}</b> active member(s) &middot;
            <b style="color:{{ $withoutLogin ? '#c9302c' : '#3c763d' }}">{{ $withoutLogin }}</b> without a login
        </div>
        @if($withoutLogin)
        <form method="POST" action="{{ route('society.createMemberLogins') }}" onsubmit="return confirm('Create logins for {{ $withoutLogin }} member(s)?');">
            @csrf
            <input type="hidden" name="createlogin" value="1">
            <button type="submit" class="btn btn-success">Create Member Logins</button>
        </form>
        @endif
    </div>
    <table class="table">
        <thead><tr><th>Member ID</th><th>Flat No</th><th>Member Name</th><th>Login (username)</th></tr></thead>
        <tbody>
        @forelse($members as $m)
            <tr>
                <td>{{ $m->id }}</td>
                <td>{{ $m->flat_no }}</td>
                <td>{{ $m->member_name }}</td>
                <td>{!! $m->username ? e($m->username) : '<span style="color:#c9302c">No login</span>' !!}</td>
            </tr>
        @empty
            <tr><td colspan="4">No active members.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
