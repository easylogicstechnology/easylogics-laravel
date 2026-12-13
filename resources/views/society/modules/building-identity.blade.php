@extends('layouts.app')
@section('title', 'Building Identity')
@section('content')
<div class="page-header">
    <h2>Building Identity</h2>
</div>

<style>.socid-grid{grid-template-columns:170px 1fr 1fr}@media (max-width:760px){.socid-grid{grid-template-columns:1fr}}</style>
<div class="card">
    <h3>Add Building</h3>
    <form method="POST" action="{{ route('society.buildingIdentity') }}">
        @csrf
        <div class="grid-2 socid-grid">
            <div class="form-group">
                <label>Society Id</label>
                {{-- CakePHP: the society id is shown but cannot be changed; the server always uses the logged-in society --}}
                <input type="text" class="form-control" value="{{ auth()->id() }}" readonly tabindex="-1" title="Society Id cannot be changed" style="background:#eef1f6; cursor:not-allowed; font-weight:600;">
            </div>
            <div class="form-group">
                <label>Building Name <span class="required">*</span></label>
                <input type="text" name="building_name" class="form-control" required>
            </div>
            <div class="form-group">
                <label>Number of Flats</label>
                <input type="number" name="num_flats" class="form-control" value="0">
            </div>
        </div>
        <button type="submit" class="btn btn-success">Add Building</button>
    </form>
</div>

<div class="card" style="margin-top: 16px;">
    <h3>Buildings List</h3>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Building Name</th>
                <th>No. of Flats</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($buildings as $i => $b)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $b->building_name }}</td>
                <td>{{ $b->num_flats }}</td>
                <td>{{ $b->status == 1 ? 'Active' : 'Inactive' }}</td>
            </tr>
            @empty
            <tr><td colspan="4" style="text-align:center; color:#999;">No buildings found.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
