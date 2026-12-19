@extends('layouts.app')
@section('title', 'Closing Balances')
@section('content')
@php
    $totalCredit = 0; $totalDebit = 0;
    foreach ($ledgerRows as $r) { $totalCredit += abs((float) $r['closing_credit']); $totalDebit += abs((float) $r['closing_debit']); }
    $grand = $totalCredit - $totalDebit;
@endphp
<div class="page-header">
    <h2>Closing Balances</h2>
</div>

<div class="card">
    <div style="text-align:center;">
        <h3 style="margin-bottom:2px;">{{ $society->society_name ?? '' }}</h3>
        <div>{{ $society->registration_no ?? '' }}</div>
        <div>{{ $society->address ?? '' }}</div>
    </div>

    <div id="msgDiv" style="margin:12px 0; font-weight:bold;" role="status" aria-live="polite"></div>

    <div style="text-align:center; font-weight:600;">Ledger Head Closing Balances</div>
    <div style="text-align:center;">Financial Year {{ $startYear }}- {{ $endYear }}</div>

    <div style="display:flex; flex-direction:column; align-items:flex-end; gap:4px; margin:10px 0;">
        <button type="button" class="btn btn-sm" data-cb-action="initial-ledger" data-cb-confirm="Save the opening amounts of all ledger heads (Ledger Heads screen) as the initial opening of {{ $startYear }}-{{ $endYear }}? Press this only once, when starting the society.">Save Initial Ledger Balance</button>
        <button type="button" class="btn btn-sm" data-cb-action="initial-members" data-cb-confirm="Save the opening balances of all members as the initial opening of {{ $startYear }}-{{ $endYear }}? Press this only once, when starting the society.">Save Initial OP. Balance</button>
        <button type="button" class="btn btn-sm" data-cb-action="forward-ledger" data-cb-confirm="Forward the closing balances of all ledger heads shown below as the opening balances of {{ $nextYear }}?">Forward Balances to {{ $nextYear }}</button>
        <button type="button" class="btn btn-sm" data-cb-action="forward-members" data-cb-confirm="Forward the closing balances of the members shown below as their opening balances of {{ $nextYear }}?">Forward Member Balances to {{ $nextYear }}</button>
    </div>

    <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th style="text-align:center;">Sr</th><th style="text-align:center;">Head Id</th><th style="text-align:center;">Title</th><th style="text-align:center;">Credit</th><th style="text-align:center;">Debit</th><th style="text-align:center;">Balance</th></tr>
            </thead>
            <tbody>
                @foreach ($ledgerRows as $id => $r)
                    @php($flag = $r['closing_balance'] < 0 ? 'Dr' : 'Cr')
                    <tr>
                        <td style="text-align:center;">{{ $loop->iteration }}</td>
                        <td style="text-align:center;">{{ $id }}</td>
                        <td style="text-align:center;">{{ $r['title'] }}</td>
                        <td style="text-align:center;">{{ abs((float) $r['closing_credit']) + 0 }}</td>
                        <td style="text-align:center;">{{ abs((float) $r['closing_debit']) + 0 }}</td>
                        <td style="text-align:center;">{{ abs($r['closing_balance']) }} {{ $flag }}</td>
                    </tr>
                @endforeach
                <tr style="background-color:#d2d2d2;">
                    <td colspan="3" style="text-align:center;"><b>Grand Total</b></td>
                    <td style="text-align:center;">{{ number_format($totalCredit, 2) }}</td>
                    <td style="text-align:center;"><b>{{ number_format($totalDebit, 2) }}</b></td>
                    <td style="text-align:center;">{{ number_format(abs($grand), 2, '.', '') }} {{ $grand < 0 ? 'Dr' : 'Cr' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @foreach (['Regular Bill' => $regRows, 'Supplementary Bill' => $supRows] as $label => $rows)
        <div style="text-align:center; font-weight:600; margin-top:24px;">Member Closing Balances</div>
        <div style="text-align:center;">Financial Year {{ $startYear }}- {{ $endYear }} ({{ $label }})</div>
        <div style="overflow-x:auto; margin-top:8px;">
            <table>
                <thead>
                    <tr><th style="text-align:center;">Sr</th><th style="text-align:center;">Member Id</th><th style="text-align:center;">Name</th><th style="text-align:center;">Principal</th><th style="text-align:center;">Interest</th><th style="text-align:center;">Tax</th><th style="text-align:center;">Total Balance</th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $m)
                        <tr>
                            <td style="text-align:center;">{{ $loop->iteration }}</td>
                            <td style="text-align:center;">{{ $m['member_id'] }}</td>
                            <td style="text-align:center;">{{ $m['member_name'] }}</td>
                            <td style="text-align:center;">{{ $m['principal'] }}</td>
                            <td style="text-align:center;">{{ $m['interest'] }}</td>
                            <td style="text-align:center;">{{ $m['tax'] }}</td>
                            <td style="text-align:center;">{{ $m['principal'] + $m['interest'] + $m['tax'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center; color:#999;">No bills of this type in {{ $startYear }}-{{ $endYear }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
</div>

<script>
document.querySelectorAll('[data-cb-action]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        if (!confirm(btn.dataset.cbConfirm)) return;
        var msg = document.getElementById('msgDiv');
        var all = document.querySelectorAll('[data-cb-action]');
        all.forEach(function (b) { b.disabled = true; });
        msg.style.color = '#555';
        msg.textContent = 'Please wait...';
        fetch(@json(route('society.closingBalancesAction', ['action' => 'forward-ledger'])).replace(/forward-ledger$/, btn.dataset.cbAction), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
            credentials: 'same-origin'
        }).then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Error (' + r.status + '). Nothing was saved.' }; }); })
          .then(function (d) { msg.style.color = d.ok ? 'green' : 'red'; msg.textContent = d.message; })
          .catch(function () { msg.style.color = 'red'; msg.textContent = 'Network error. Please try again.'; })
          .finally(function () { all.forEach(function (b) { b.disabled = false; }); });
    });
});
</script>
@endsection
