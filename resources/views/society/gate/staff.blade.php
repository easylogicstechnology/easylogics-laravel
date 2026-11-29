@extends('layouts.app')
@section('title', 'Daily Help / Staff - EasyLogics')
@section('content')
@include('society.gate._nav', ['heading' => '🧹 Daily help / staff'])
<div class="card" style="margin-bottom:16px;">
    <h4>Add a person</h4>
    <p style="color:#666;font-size:13px;">Maid, cook, driver or society staff. The security guard marks their in / out time in the app; members see their own flat's daily help.</p>
    <form method="post" action="{{ route('society.memberApp.staff.store') }}">
        @csrf
        <div class="row">
            <div class="col-md-3"><label>Name *</label><input name="name" class="form-control" value="{{ old('name') }}" required maxlength="100"></div>
            <div class="col-md-2"><label>Mobile</label><input name="mobile" class="form-control" value="{{ old('mobile') }}" maxlength="20"></div>
            <div class="col-md-2"><label>Type *</label>
                <select name="staff_type" class="form-control">@foreach ($types as $t)<option value="{{ $t }}" @selected(old('staff_type') === $t)>{{ $t }}</option>@endforeach</select>
            </div>
            <div class="col-md-4"><label>Works for flat</label>
                <select name="member_id" class="form-control">
                    <option value="">Society staff (no flat)</option>
                    @foreach ($flatIds as $id)
                        <option value="{{ $id }}" @selected((string) old('member_id') === (string) $id)>{{ $flats[$id]['flat'] ?? '' }} – {{ $flats[$id]['member_name'] ?? '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1" style="padding-top:24px;"><button class="btn btn-primary">Add</button></div>
        </div>
    </form>
</div>
<div class="card">
    @if ($staff->isEmpty())
        <div class="alert alert-info">Nobody added yet.</div>
    @else
        <table class="table table-bordered" style="font-size:13px;">
            <thead><tr><th>Name</th><th>Mobile</th><th>Type</th><th>Flat</th><th></th></tr></thead>
            <tbody>
            @foreach ($staff as $s)
                <tr>
                    <td>{{ $s->name }}</td>
                    <td>{{ $s->mobile }}</td>
                    <td>{{ $s->staff_type }}</td>
                    <td>{{ $s->member_id ? ($flats[$s->member_id]['flat'] ?? '') : 'Society' }}</td>
                    <td>
                        <form method="post" action="{{ route('society.memberApp.staff.remove', $s->id) }}" onsubmit="return confirm('Remove {{ e($s->name) }} from the gate list?')">
                            @csrf<button class="btn btn-danger btn-xs">Remove</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
