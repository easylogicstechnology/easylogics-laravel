@extends('layouts.app')
@section('title', 'Society-wise App Permissions - EasyLogics')
@section('content')
@include('admin.app-rights._style')
<div class="page-header"><h2>Society-wise App Permissions</h2></div>

<div class="card" style="margin-bottom:16px;">
    <form method="GET" action="{{ route('admin.appRights.societies') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
        <select name="reseller" class="form-control" style="max-width:320px;" onchange="this.form.society && (this.form.society.value=''); this.form.submit()">
            <option value="">-- Choose reseller --</option>
            @foreach ($resellers as $r)
                <option value="{{ $r->id }}" {{ (string) $resellerId === (string) $r->id ? 'selected' : '' }}>{{ $r->name }} ({{ $r->username }}) - {{ $r->societies }} societies</option>
            @endforeach
            <option value="none" {{ $resellerId === 'none' ? 'selected' : '' }}>Societies without a reseller</option>
        </select>
        @if ($list->count())
            <select name="society" class="form-control" style="max-width:360px;" onchange="this.form.submit()">
                <option value="">-- Choose society --</option>
                @foreach ($list as $s)
                    <option value="{{ $s->id }}" {{ $society && $society->id == $s->id ? 'selected' : '' }}>{{ $s->society_name }}{{ !empty($offCounts[$s->id]) ? ' (' . $offCounts[$s->id] . ' OFF)' : '' }}</option>
                @endforeach
            </select>
        @elseif ($resellerId !== '')
            <span class="ar-meta" style="margin:0;">No society found for this choice.</span>
        @endif
    </form>
</div>

@if ($society)
    <div class="card">
        <h3 style="margin-top:0;">{{ $society->society_name }}</h3>
        <p class="ar-meta" style="margin-top:0;">
            Reseller:
            @forelse ($societyResellers as $sr) <strong>{{ $sr->name }}</strong>@if ($sr->suspended) <span class="ar-chip ar-off">App suspended</span>@endif{{ !$loop->last ? ',' : '' }}
            @empty <strong>none</strong> (managed by Super Admin only) @endforelse
            @if ($societyResellers->count() > 1) <span class="ar-chip ar-warn">Assigned to {{ $societyResellers->count() }} resellers - only rights all of them allow can be used</span>@endif
            <br>Greyed switches are OFF for the reseller and cannot be given to this society.
        </p>
        @include('admin.app-rights._card', [
            'action' => route('admin.appRights.societies.save', $society->id),
            'values' => $own,
            'locked' => array_map(fn ($on) => !$on, $max),
            'hidden' => ['reseller' => $resellerId],
        ])
        <div class="ar-meta">
            <strong>What the app gets now:</strong>
            @foreach ($features as $key => $label)
                <span class="ar-chip {{ $effective[$key] ? 'ar-on' : 'ar-off' }}" style="margin:2px 0;">{{ $label }}</span>
            @endforeach
        </div>
    </div>
    @include('admin.app-rights._history')
    <script>document.querySelector('.ar-form').dataset.scope = '{{ addslashes($society->society_name) }}';</script>
@endif
@endsection
