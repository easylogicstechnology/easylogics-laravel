<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
    <h2>{{ $heading }}</h2>
    <div>
        <a href="{{ route('society.memberApp.guards') }}" class="btn btn-sm {{ request()->routeIs('society.memberApp.guards') ? 'btn-primary' : 'btn-default' }}">Security guards</a>
        <a href="{{ route('society.memberApp.staff') }}" class="btn btn-sm {{ request()->routeIs('society.memberApp.staff') ? 'btn-primary' : 'btn-default' }}">Daily help / staff</a>
        <a href="{{ route('society.memberApp.register') }}" class="btn btn-sm {{ request()->routeIs('society.memberApp.register') ? 'btn-primary' : 'btn-default' }}">Gate register</a>
        <a href="{{ route('society.memberApp.notices') }}" class="btn btn-default btn-sm">Notices</a>
        <a href="{{ route('society.memberApp.complaints') }}" class="btn btn-default btn-sm">Complaints</a>
    </div>
</div>
@if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
