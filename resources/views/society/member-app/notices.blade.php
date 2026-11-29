@extends('layouts.app')
@section('title', 'Member App Notices - EasyLogics')
@section('content')
<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;">
    <h2>&#128227; Member App – Notices</h2>
    <div>
        <a href="{{ route('society.memberApp.complaints') }}" class="btn btn-default btn-sm">Complaints</a>
        <a href="{{ route('society.dashboard') }}" class="btn btn-default btn-sm">Dashboard</a>
    </div>
</div>
@if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="card" style="margin-bottom:16px;">
    <h4>Post a new notice</h4>
    <form method="post" action="{{ route('society.memberApp.notices.store') }}">
        @csrf
        <div class="form-group"><label>Title</label><input name="title" class="form-control" maxlength="200" required value="{{ old('title') }}"></div>
        <div class="form-group"><label>Notice</label><textarea name="body" class="form-control" rows="5" maxlength="5000" required>{{ old('body') }}</textarea></div>
        <div class="row">
            <div class="col-md-4 form-group"><label>Category</label>
                <select name="category" class="form-control">@foreach ($categories as $c)<option @selected(old('category') === $c)>{{ $c }}</option>@endforeach</select></div>
            <div class="col-md-4 form-group"><label>Hide after (optional)</label><input type="date" name="expires_at" class="form-control" value="{{ old('expires_at') }}"></div>
            <div class="col-md-4 form-group" style="padding-top:28px;"><label><input type="checkbox" name="is_pinned" value="1"> Pin on top</label></div>
        </div>
        <button class="btn btn-success">Post notice</button>
    </form>
</div>
<div class="card">
    <h4>Notices members can see</h4>
    @if ($notices->isEmpty())
        <div class="alert alert-info">No notices yet.</div>
    @else
        <table class="table table-bordered table-striped" style="font-size:13px;">
            <thead><tr><th>Date</th><th>Title</th><th>Category</th><th>Pinned</th><th>Hides on</th><th></th></tr></thead>
            <tbody>
            @foreach ($notices as $n)
                <tr>
                    <td>{{ $n->published_at?->format('d/m/Y H:i') }}</td>
                    <td><strong>{{ $n->title }}</strong><br><span style="color:#666">{{ \Illuminate\Support\Str::limit($n->body, 120) }}</span></td>
                    <td>{{ $n->category }}</td>
                    <td>{{ $n->is_pinned ? 'Yes' : '' }}</td>
                    <td>{{ $n->expires_at?->format('d/m/Y') }}</td>
                    <td><form method="post" action="{{ route('society.memberApp.notices.remove', $n->id) }}" onsubmit="return confirm('Remove this notice from the app?')">@csrf<button class="btn btn-danger btn-xs">Remove</button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $notices->links() }}
    @endif
</div>
@endsection
