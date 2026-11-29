{{-- Member app: one receipt (member_payments row of the current owner) --}}
<!DOCTYPE html>
<html><head><meta charset="utf-8">@include('member-app._pdf_style')</head>
<body>
<div class="box">
    <div class="head">
        <div class="name">{{ $society['name'] }}</div>
        @if($society['registration_no'])<div class="line">Registration No : {{ $society['registration_no'] }}@if($society['registration_date']) &nbsp; Dated: {{ date('d/m/Y', strtotime($society['registration_date'])) }}@endif</div>@endif
        @if($society['address'])<div class="line">{{ $society['address'] }}</div>@endif
        <div class="title">RECEIPT</div>
    </div>
    <table class="info">
        <tr><td>Receipt No : <span class="b">{{ $r['receipt_id'] }}</span></td><td class="r">Date : <span class="b">{{ $r['payment_date'] ? date('d/m/Y', strtotime($r['payment_date'])) : '' }}</span></td></tr>
        <tr><td>Received with thanks from <span class="b">{{ $flat['name'] }}</span></td><td class="r">Unit No : <span class="b">{{ $flat['flat'] }}</span></td></tr>
    </table>
    <table class="grid" style="margin-top:8px">
        <thead><tr><th>Payment Mode</th><th>Cheque / Ref. No.</th><th>Bank &amp; Branch</th><th>Towards</th><th style="width:16%">Amount</th></tr></thead>
        <tbody>
            <tr>
                <td class="c">{{ $r['mode'] }}</td>
                <td class="c">{{ $r['reference'] }}</td>
                <td>{{ $bank }}</td>
                <td>{{ $r['bill_type'] }} bill{{ $r['bill_month'] ? ' (month ' . (int) $r['bill_month'] . ')' : '' }}{{ $r['narration'] ? ' - ' . $r['narration'] : '' }}</td>
                <td class="r b">{{ number_format((float) $r['amount'], 2) }}</td>
            </tr>
            <tr><td colspan="4">Rupees {{ $words }} Only</td><td class="r b">{{ number_format((float) $r['amount'], 2) }}</td></tr>
        </tbody>
    </table>
    <div class="muted" style="margin-top:6px">(Subject to Realisation of Cheque)</div>
    <div class="sign">For {{ $society['name'] }}<br><br><br>HON. SECRETARY / MANAGER</div>
</div>
</body></html>
