{{-- Member app: the flat's ledger (same figures as /api/v1/ledger; closing balance = Dues From Members) --}}
@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $bal = fn ($v) => number_format(abs((float) $v), 2) . ' ' . ((float) $v < 0 ? 'Cr' : 'Dr');
    $months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8">@include('member-app._pdf_style')</head>
<body>
<div class="box">
    <div class="head">
        <div class="name">{{ $society['name'] }}</div>
        @if($society['registration_no'])<div class="line">Registration No : {{ $society['registration_no'] }}@if($society['registration_date']) &nbsp; Dated: {{ date('d/m/Y', strtotime($society['registration_date'])) }}@endif</div>@endif
        @if($society['address'])<div class="line">{{ $society['address'] }}</div>@endif
        @if($society['email'] || $society['phone'])<div class="line">@if($society['email'])Email : {{ $society['email'] }}@endif @if($society['phone']) &nbsp; Tel : {{ $society['phone'] }}@endif</div>@endif
        <div class="title">LEDGER</div>
    </div>
    <table class="info">
        <tr>
            <td>Member Name : <span class="b">{{ $flat['name'] }}</span></td>
            <td class="r">Unit No : <span class="b">{{ $flat['flat'] }}</span></td>
        </tr>
        <tr>
            <td>@if($flat['building'])Building : {{ $flat['building'] }}@endif</td>
            <td class="r">As on : {{ date('d/m/Y', strtotime($st['as_on'] ?? date('Y-m-d'))) }}</td>
        </tr>
    </table>
    <table class="grid" style="margin-top:6px">
        <thead><tr><th style="width:13%">Date</th><th>Particular</th><th style="width:14%">Dr Amount</th><th style="width:14%">Cr Amount</th><th style="width:16%">Balance</th></tr></thead>
        <tbody>
            <tr><td class="c"></td><td>Opening Balance</td><td class="r"></td><td class="r"></td><td class="r">{{ $bal($st['opening_balance']) }}</td></tr>
            @foreach($st['entries'] as $e)
                @php
                    $p = $e['type'] === 'bill' ? 'To ' . $e['ref'] . ' For ' . ($months[(int) date('n', strtotime($e['date']))] ?? '') . ' ' . date('Y', strtotime($e['date']))
                        : ($e['type'] === 'receipt' ? 'By ' . $e['ref'] : $e['ref']);
                @endphp
                <tr>
                    <td class="c">{{ date('d/m/Y', strtotime($e['date'])) }}</td>
                    <td>{{ $p }}</td>
                    <td class="r">{{ $e['debit'] ? $fmt($e['debit']) : '' }}</td>
                    <td class="r">{{ $e['credit'] ? $fmt($e['credit']) : '' }}</td>
                    <td class="r">{{ $bal($e['balance'] ?? 0) }}</td>
                </tr>
            @endforeach
            <tr class="b"><td></td><td class="r">Total</td><td class="r">{{ $fmt($st['total_billed']) }}</td><td class="r">{{ $fmt($st['total_paid']) }}</td><td class="r">{{ $bal($st['closing_balance']) }}</td></tr>
        </tbody>
    </table>
    <div class="muted" style="margin-top:6px">{{ (float) $st['closing_balance'] > 0 ? 'Amount due' : ((float) $st['closing_balance'] < 0 ? 'Advance with society' : 'Nothing due') }} : <span class="b">Rs. {{ number_format(abs((float) $st['closing_balance']), 2) }}</span></div>
    <div class="sign">For {{ $society['name'] }}<br><br><br>HON. SECRETARY / MANAGER</div>
    <div class="muted" style="margin-top:8px;font-size:8px">Computer generated statement from the ELT Society app.</div>
</div>
</body></html>
