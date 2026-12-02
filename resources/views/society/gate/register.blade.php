@extends('layouts.app')
@section('title', 'Gate Register - EasyLogics')
@section('content')
<style>
    .gr-photo { width:52px; height:52px; object-fit:cover; border-radius:8px; border:1px solid #dde; cursor:zoom-in; background:#f3f5f9; display:block; }
    .gr-nophoto { width:52px; height:52px; border-radius:8px; border:1px dashed #ccd; display:flex; align-items:center; justify-content:center; color:#99a; font-size:10px; text-align:center; }
    .gr-wrap { overflow-x:auto; -webkit-overflow-scrolling:touch; }
    #gr-modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.8); z-index:9999; align-items:center; justify-content:center; padding:16px; }
    #gr-modal img { max-width:100%; max-height:78vh; border-radius:10px; background:#fff; }
    #gr-modal .cap { color:#fff; text-align:center; margin-top:8px; font-size:14px; }
    @media (max-width: 700px) {
        .gr-visitors thead { display:none; }
        .gr-visitors, .gr-visitors tbody, .gr-visitors tr, .gr-visitors td { display:block; width:100%; }
        .gr-visitors tr { border:1px solid #e3e6ee; border-radius:10px; margin-bottom:10px; padding:8px; }
        .gr-visitors td { border:none !important; padding:3px 4px !important; }
        .gr-visitors td[data-l]::before { content: attr(data-l) ': '; font-weight:600; color:#667; }
        .gr-photo, .gr-nophoto { width:96px; height:96px; }
    }
</style>
@include('society.gate._nav', ['heading' => '📋 Gate register'])
@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
<form method="get" action="{{ route('society.memberApp.register') }}" style="margin-bottom:12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
    <label style="margin:0;">Date</label>
    <input type="date" name="date" value="{{ $date }}" class="form-control" style="width:180px;">
    <button class="btn btn-default btn-sm">Show</button>
</form>
<div class="card" style="margin-bottom:16px;">
    <h4>Visitors – {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} ({{ count($visitors) }})</h4>
    @if (!$visitors)
        <div class="alert alert-info">No visitors on this day.</div>
    @else
        <div class="gr-wrap">
        <table class="table table-bordered gr-visitors" style="font-size:13px;">
            <thead><tr><th>#</th>@if ($photosOn ?? false)<th>Photo</th>@endif<th>Visitor</th><th>Flat</th><th>Purpose</th><th>Vehicle</th><th>Status</th><th>Allowed by</th><th>In</th><th>Out</th></tr></thead>
            <tbody>
            @foreach ($visitors as $v)
                <tr>
                    <td data-l="#">{{ $v['id'] }}</td>
                    @if ($photosOn ?? false)
                    <td>
                        @if ($v['has_photo'])
                            <img class="gr-photo" loading="lazy" src="{{ route('society.memberApp.register.photo', ['id' => $v['id'], 'size' => 'thumb']) }}" data-full="{{ route('society.memberApp.register.photo', $v['id']) }}" alt="Photo of {{ $v['visitor_name'] }}"
                                 data-cap="{{ $v['visitor_name'] }} · Flat {{ $v['flat'] }}{{ $v['mobile'] ? ' · ' . $v['mobile'] : '' }}" onclick="grOpen(this)">
                            <form method="post" action="{{ route('society.memberApp.register.photo.delete', $v['id']) }}" style="margin-top:4px;"
                                  onsubmit="return confirm('Delete the photo of {{ addslashes($v['visitor_name']) }}? This cannot be undone.');">
                                @csrf
                                <button class="btn btn-xs btn-link" style="color:#c9302c;padding:0;">Delete photo</button>
                            </form>
                        @elseif (($v['photo_status'] ?? null) === 'deleted')
                            <div class="gr-nophoto">Photo removed</div>
                        @else
                            <div class="gr-nophoto">No photo</div>
                        @endif
                    </td>
                    @endif
                    <td data-l="Visitor">{{ $v['visitor_name'] }}@if ($v['mobile'])<br><span style="color:#666">{{ $v['mobile'] }}</span>@endif @if ($v['people'] > 1)<br><span style="color:#666">{{ $v['people'] }} people</span>@endif</td>
                    <td data-l="Flat">{{ $v['flat'] }}<br><span style="color:#666">{{ $v['member_name'] }}</span></td>
                    <td data-l="Purpose">{{ $v['purpose'] }}</td>
                    <td data-l="Vehicle">{{ $v['vehicle_no'] }}</td>
                    <td data-l="Status">{{ ucfirst($v['status']) }}</td>
                    <td data-l="Allowed by">{{ $v['approved_by'] === 'guard' ? 'Guard (phone call)' : ($v['approved_by'] === 'member' ? 'Member (app)' : '') }}</td>
                    <td data-l="In">{{ $v['in_at'] ? substr($v['in_at'], 11) : '' }}</td>
                    <td data-l="Out">{{ $v['out_at'] ? substr($v['out_at'], 11) : '' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>
<div class="card">
    <h4>Attendance – {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }} ({{ count($attendance) }})</h4>
    @if (!$attendance)
        <div class="alert alert-info">No attendance on this day.</div>
    @else
        <div class="gr-wrap">
        <table class="table table-bordered" style="font-size:13px;">
            <thead><tr><th>Name</th><th>Type</th><th>In</th><th>Out</th></tr></thead>
            <tbody>
            @foreach ($attendance as $a)
                <tr><td>{{ $a['name'] }}</td><td>{{ $a['extra'] }}</td><td>{{ $a['in_at'] ? substr($a['in_at'], 11) : '' }}</td><td>{{ $a['out_at'] ? substr($a['out_at'], 11) : 'still inside' }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>
<div id="gr-modal" onclick="this.style.display='none'">
    <div><img id="gr-img" src="" alt="Visitor photo"><div class="cap" id="gr-cap"></div><div class="cap"><small>Tap anywhere to close</small></div></div>
</div>
<script>
    function grOpen(el) {
        document.getElementById('gr-img').src = el.dataset.full || el.src;
        document.getElementById('gr-cap').textContent = el.dataset.cap || '';
        document.getElementById('gr-modal').style.display = 'flex';
    }
</script>
@endsection
