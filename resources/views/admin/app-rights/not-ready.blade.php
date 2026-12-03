@extends('layouts.app')
@section('title', 'ELT APP Rights - EasyLogics')
@section('content')
<div class="page-header"><h2>ELT APP Rights</h2></div>
<div class="alert alert-error"><span>The ELT APP rights tables are not created yet on this database. Run the migration
    <code>database/migrations/2026_12_03_000002_create_elt_app_rights.php</code> first (local: <code>migrate-app-rights-local.bat</code>).
    It only adds 4 new tables; nothing existing changes.</span></div>
@endsection
