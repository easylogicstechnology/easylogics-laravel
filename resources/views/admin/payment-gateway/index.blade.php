@extends('layouts.app')

@section('title', 'Payment Gateway - EasyLogics')

@section('content')
<style>
.pg-chip { display:inline-block; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; white-space:nowrap; }
.pg-ACTIVE { background:#dcfce7; color:#15803d; } .pg-OFF { background:#f3f4f6; color:#4b5563; } .pg-NONE { background:#e0f2fe; color:#0369a1; } .pg-WARN { background:#fef3c7; color:#92400e; }
.pg-edit summary { cursor:pointer; color:#2563eb; font-weight:600; }
.pg-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:10px 14px; margin-top:10px; background:#fafafa; border:1px solid #eee; padding:12px; border-radius:6px; }
.pg-grid label { font-size:12px; font-weight:600; display:block; margin-bottom:3px; }
.pg-grid small { color:#666; font-size:11px; }
</style>

<div class="page-header">
    <h2>&#128179; Payment Gateway (Society-wise)</h2>
</div>

<div class="card" style="margin-bottom:14px;">
    <p style="margin:0;color:#555;">
        Har society ka apna TrustPe MID, Secret Key aur Salt Key yahan set kijiye. Us society ke members ka online payment <strong>usi ke TrustPe account</strong> me jayega.
        Keys database me encrypted save hoti hain aur dobara nahi dikhti, sirf aakhri 4 akshar.
        @if ($fallback)
            Jis society ki keys set nahi hain, uska payment <strong>Common account (.env)</strong> me jayega.
        @else
            Jis society ki keys set nahi hain, uske liye online payment <strong>band</strong> rahega.
        @endif
    </p>
</div>

@if (!$ready)
    <div class="alert alert-error">
        <span>Payment gateway ki table abhi nahi bani hai.</span>
        <form method="POST" action="{{ route('admin.paymentGateway.migrate') }}" style="margin-top:8px;" onsubmit="return confirm('Payment gateway ki table banayein? Ek nayi table aur ek naya column banega, kuch delete nahi hoga.');">
            @csrf
            <button type="submit" class="btn btn-success btn-sm">Create table</button>
        </form>
    </div>
@endif

@if (!\App\Services\Payments\PaymentOptions::upiReady())
    <div class="alert alert-error">
        <span>Direct UPI (member app, bina gateway) ki tables abhi nahi bani hain. Inke bina societies UPI chalu nahi kar sakti; TrustPe pehle jaisa chalta rahega.</span>
        <form method="POST" action="{{ route('admin.paymentGateway.migrateUpi') }}" style="margin-top:8px;" onsubmit="return confirm('Direct UPI ki 3 nayi tables banayein? Sirf nayi tables banengi, purani koi table ya data badla ya delete nahi hoga.');">
            @csrf
            <button type="submit" class="btn btn-success btn-sm">Create UPI tables</button>
        </form>
    </div>
@endif

<div class="card">
    <form method="GET" action="{{ route('admin.paymentGateway') }}" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:10px;">
        <input type="search" name="q" value="{{ $search }}" class="form-control" style="max-width:340px;" placeholder="Society ka naam, username ya ID" aria-label="Search society">
        <select name="show" class="form-control" style="max-width:200px;" aria-label="Filter">
            @foreach (['' => 'Sab societies', 'ACTIVE' => 'ACTIVE', 'OFF' => 'OFF', 'NONE' => 'Keys set nahi hain'] as $v => $label)
                <option value="{{ $v }}" @selected($filter === (string) $v)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Search</button>
        <span style="font-size:12px;color:#666;">{{ number_format($societies->total()) }} societies</span>
    </form>

    <div class="table-responsive">
        <table class="table table-bordered table-striped" style="font-size:13px;">
            <thead>
                <tr><th>ID</th><th>Society</th><th>MID</th><th>Secret / Salt Key</th><th>Receipt bank</th><th>Status</th><th style="min-width:300px;">Set / Edit</th></tr>
            </thead>
            <tbody>
            @forelse ($societies as $s)
                <tr>
                    <td>{{ $s->id }}</td>
                    <td>{{ $s->society_name }}<br><small style="color:#666;">{{ $s->username }}</small></td>
                    <td>
                        {{ $s->has_keys ? $s->mid : '-' }}
                        @if ($s->has_keys && $s->mid === $sampleMid)
                            <br><span class="pg-chip pg-WARN">TrustPe ke sample kit ka MID</span>
                        @endif
                    </td>
                    <td>
                        @if (!$s->has_keys)
                            -
                        @elseif (!$s->keys_readable)
                            <span class="pg-chip pg-WARN">Padhi nahi ja rahi - dobara daaliye</span>
                        @else
                            &bull;&bull;&bull;&bull;{{ $s->secret_key_last4 }} / &bull;&bull;&bull;&bull;{{ $s->salt_key_last4 }}
                        @endif
                    </td>
                    <td>
                        @if ($s->bank_set)
                            Set hai
                        @else
                            <span class="pg-chip pg-WARN" title="Society Parameters me Online Payment Bank chuniye, warna receipt nahi banegi">Set nahi hai</span>
                        @endif
                    </td>
                    <td>
                        @if ($s->has_keys)
                            <span class="pg-chip pg-{{ $s->gateway_status }}">{{ $s->gateway_status }}</span>
                        @else
                            <span class="pg-chip pg-NONE">{{ $fallback ? 'Common account' : 'Keys nahi hain' }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($ready)
                        <details class="pg-edit">
                            <summary>{{ $s->has_keys ? 'Edit' : 'Set keys' }}</summary>
                            <form method="POST" action="{{ route('admin.paymentGateway.save', $s->id) }}" autocomplete="off">
                                @csrf
                                <input type="hidden" name="q" value="{{ $search }}">
                                <input type="hidden" name="show" value="{{ $filter }}">
                                <input type="hidden" name="page" value="{{ $societies->currentPage() }}">
                                <div class="pg-grid">
                                    <div>
                                        <label for="mid{{ $s->id }}">MID *</label>
                                        <input id="mid{{ $s->id }}" type="text" name="mid" value="{{ $s->has_keys ? $s->mid : '' }}" class="form-control" maxlength="64" required autocomplete="off">
                                    </div>
                                    <div>
                                        <label for="sec{{ $s->id }}">Secret Key {{ $s->has_keys ? '' : '*' }}</label>
                                        <input id="sec{{ $s->id }}" type="password" name="secret_key" class="form-control" maxlength="500" autocomplete="new-password" @required(!$s->has_keys)>
                                        @if ($s->has_keys)<small>Khaali chhodne par purani key rahegi</small>@endif
                                    </div>
                                    <div>
                                        <label for="salt{{ $s->id }}">Salt Key {{ $s->has_keys ? '' : '*' }}</label>
                                        <input id="salt{{ $s->id }}" type="password" name="salt_key" class="form-control" maxlength="500" autocomplete="new-password" @required(!$s->has_keys)>
                                        @if ($s->has_keys)<small>Khaali chhodne par purani key rahegi</small>@endif
                                    </div>
                                    <div>
                                        <label for="st{{ $s->id }}">Online payment</label>
                                        <select id="st{{ $s->id }}" name="status" class="form-control">
                                            <option value="OFF" @selected(!$s->has_keys || $s->gateway_status !== 'ACTIVE')>OFF</option>
                                            <option value="ACTIVE" @selected($s->has_keys && $s->gateway_status === 'ACTIVE')>ACTIVE (chalu)</option>
                                        </select>
                                    </div>
                                    <div style="align-self:end;"><button type="submit" class="btn btn-success btn-sm">Save</button></div>
                                </div>
                            </form>
                        </details>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#666;">Koi society nahi mili.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($societies->hasPages())
        <div style="display:flex;gap:10px;align-items:center;margin-top:10px;font-size:13px;">
            @if ($societies->previousPageUrl())<a href="{{ $societies->previousPageUrl() }}" class="btn btn-sm btn-primary">&laquo; Pichhla</a>@endif
            <span>Page {{ $societies->currentPage() }} / {{ $societies->lastPage() }}</span>
            @if ($societies->nextPageUrl())<a href="{{ $societies->nextPageUrl() }}" class="btn btn-sm btn-primary">Agla &raquo;</a>@endif
        </div>
    @endif
</div>
@endsection
