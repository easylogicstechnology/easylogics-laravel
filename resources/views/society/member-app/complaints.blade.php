@extends('layouts.app')
@section('title', 'Member App Complaints - EasyLogics')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;">
    <h2>&#128295; Member App – Complaints</h2>
    <div>
        <a href="{{ route('society.memberApp.notices') }}" class="btn btn-default btn-sm">Notices</a>
        <a href="{{ route('society.dashboard') }}" class="btn btn-default btn-sm">Dashboard</a>
    </div>
</div>
@if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div style="margin-bottom:12px;">
    <a href="{{ route('society.memberApp.complaints') }}" class="btn btn-sm {{ $status ? 'btn-default' : 'btn-primary' }}">All</a>
    @foreach ($statuses as $s)
        <a href="{{ route('society.memberApp.complaints', ['status' => $s]) }}" class="btn btn-sm {{ $status === $s ? 'btn-primary' : 'btn-default' }}">{{ $s }}</a>
    @endforeach
</div>
<div class="card">
    @if ($complaints->isEmpty())
        <div class="alert alert-info">No complaints.</div>
    @else
        <table class="table table-bordered" style="font-size:13px;">
            <thead><tr><th>#</th><th>Date</th><th>Flat</th><th>Complaint</th><th>Status / answer</th></tr></thead>
            <tbody>
            @foreach ($complaints as $c)
                <tr>
                    <td>{{ $c->id }}</td>
                    <td>{{ $c->created_at?->format('d/m/Y H:i') }}</td>
                    <td>{{ $c->member?->flat_no }}<br><span style="color:#666">{{ $c->member?->member_name }}</span></td>
                    <td><strong>{{ $c->category }}: {{ $c->title }}</strong><br>{{ $c->description }}</td>
                    <td style="min-width:260px;">
                        <form method="post" action="{{ route('society.memberApp.complaints.update', ['id' => $c->id, 'status' => $status]) }}">
                            @csrf
                            <select name="status" class="form-control input-sm" style="margin-bottom:6px;">
                                @foreach ($statuses as $s)<option @selected($c->status === $s)>{{ $s }}</option>@endforeach
                            </select>
                            <textarea name="resolution" class="form-control input-sm" rows="2" placeholder="Answer shown to the member">{{ $c->resolution }}</textarea>
                            <button class="btn btn-success btn-xs" style="margin-top:6px;">Save</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $complaints->links() }}
    @endif
</div>
@endsection
