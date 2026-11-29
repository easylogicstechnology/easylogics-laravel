@extends('layouts.app')
@section('title', 'Security Guards - EasyLogics')
@section('content')
@include('society.gate._nav', ['heading' => '🛡️ Security guards (ELT Society app)'])
<div class="card" style="margin-bottom:16px;">
    <h4>Add a security guard login</h4>
    <p style="color:#666;font-size:13px;">The guard logs in to the ELT Society app with this <b>e-mail</b> (a 6-digit code is sent to it), enters visitors with in / out time and marks attendance. Username and password are a backup login.</p>
    <form method="post" action="{{ route('society.memberApp.guards.store') }}" autocomplete="off">
        @csrf
        <div class="row">
            <div class="col-md-2"><label>Name *</label><input name="name" class="form-control" value="{{ old('name') }}" required maxlength="100"></div>
            <div class="col-md-2"><label>E-mail *</label><input name="email" type="email" class="form-control" value="{{ old('email') }}" required maxlength="190"></div>
            <div class="col-md-2"><label>Mobile</label><input name="mobile" class="form-control" value="{{ old('mobile') }}" maxlength="20"></div>
            <div class="col-md-1"><label>Shift</label><input name="shift" class="form-control" value="{{ old('shift') }}" placeholder="Day" maxlength="30"></div>
            <div class="col-md-2"><label>Username *</label><input name="username" class="form-control" value="{{ old('username') }}" required minlength="4" maxlength="60" autocomplete="off"></div>
            <div class="col-md-2"><label>Password *</label><input name="password" type="password" class="form-control" required minlength="6" maxlength="60" autocomplete="new-password"></div>
            <div class="col-md-1" style="padding-top:24px;"><button class="btn btn-primary">Add</button></div>
        </div>
    </form>
</div>
<div class="card">
    @if ($guards->isEmpty())
        <div class="alert alert-info">No security guard login yet.</div>
    @else
        <table class="table table-bordered" style="font-size:13px;">
            <thead><tr><th>Name</th><th>E-mail (app login)</th><th>Mobile</th><th>Shift</th><th>Username</th><th>Status</th><th>New password</th><th></th></tr></thead>
            <tbody>
            @foreach ($guards as $g)
                <tr>
                    <td>{{ $g->name }}</td>
                    <td>
                        <form method="post" action="{{ route('society.memberApp.guards.email', $g->id) }}" style="display:flex;gap:6px;">
                            @csrf
                            <input name="email" type="email" class="form-control input-sm" value="{{ $g->email }}" maxlength="190" required>
                            <button class="btn btn-default btn-xs">Save</button>
                        </form>
                    </td>
                    <td>{{ $g->mobile }}</td>
                    <td>{{ $g->shift }}</td>
                    <td>{{ $g->username }}</td>
                    <td>{!! (int) $g->status === 1 ? '<span class="label label-success">Active</span>' : '<span class="label label-default">Off</span>' !!}</td>
                    <td>
                        <form method="post" action="{{ route('society.memberApp.guards.password', $g->id) }}" style="display:flex;gap:6px;">
                            @csrf
                            <input name="password" type="password" class="form-control input-sm" minlength="6" maxlength="60" placeholder="min 6 characters" autocomplete="new-password" required>
                            <button class="btn btn-default btn-xs">Change</button>
                        </form>
                    </td>
                    <td>
                        <form method="post" action="{{ route('society.memberApp.guards.toggle', $g->id) }}">
                            @csrf
                            <button class="btn btn-xs {{ (int) $g->status === 1 ? 'btn-warning' : 'btn-success' }}">{{ (int) $g->status === 1 ? 'Switch off' : 'Switch on' }}</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
