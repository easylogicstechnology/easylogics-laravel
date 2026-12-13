@extends('layouts.app')
@section('title', 'Member Payments')
@section('content')
{{-- CakePHP SocietysMembers/member_payments.ctp: same buttons, tick boxes, WhatsApp receipt per row and in bulk --}}
<div class="page-header">
    <h2>Member Payments</h2>
    <div class="mp-actions">
        <a href="{{ route('society.downloadSampleMemberPaymentTemplate') }}" class="btn btn-sm mp-btn" style="background:#C2185B;" title="Download Excel sample template with member flat details">&#8681; Download Sample Template</a>
        <a href="{{ route('society.memberReceiptBulkPaste') }}" class="btn btn-sm mp-btn" style="background:#9C1458;" title="Excel se Copy-Paste bulk payment entry">&#128203; Bulk Paste</a>
        @if(Route::has('society.memberReceiptBulkPasteLastBill'))
        <a href="{{ route('society.memberReceiptBulkPasteLastBill') }}" class="btn btn-sm mp-btn" style="background:#FFD54F; color:#3b2f00;" title="Bulk paste payments and settle them against each member's last bill">&#128203; Bulk Paste Last Bill Settlement</a>
        @endif
        <button type="button" class="btn btn-sm mp-btn" id="waReceiptBulkBtn" style="background:#25D366;" title="Tick receipts below, then send their PDF to the members on WhatsApp">&#128172; WhatsApp Receipts</button>
        <a href="{{ route('society.importMemberPayments') }}" class="btn btn-sm mp-btn" style="background:#5bc0de;" title="Upload a filled Excel file to import payments">&#128228; Import from Excel</a>
        <a href="{{ route('society.addMemberPayment') }}" class="btn btn-sm mp-btn" style="background:#1A4878;">+ Make Payment</a>
    </div>
</div>

@if($paymentsLocked)
<div class="alert" style="margin-bottom:12px; background:#fff3cd; color:#856404; border:1px solid #ffeeba;">&#128274; Payments are <b>locked</b>: Current Bill Update is set to <b>Yes</b> in Society Parameters, so a payment cannot be added, edited or deleted. Change that setting to unlock them.</div>
@endif

<div class="card">
    <style>
        .mp-actions{display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end}
        .mp-btn{color:#fff;font-weight:600;border:none}
        #datable_2 thead th { text-transform: uppercase; background: #0C325A !important; color: #fff !important; font-size: 11px; white-space:nowrap; }
        #datable_2 td{white-space:nowrap}
        #datable_2 .mp-act a, #datable_2 .mp-act button{margin-right:8px;text-decoration:none;font-size:15px;background:none;border:none;cursor:pointer;padding:0}
        #waReceiptModal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;align-items:center;justify-content:center}
        #waReceiptModal .box{background:#fff;border-radius:10px;width:min(900px,95vw);max-height:90vh;display:flex;flex-direction:column}
        #waReceiptModal table{width:100%;border-collapse:collapse;font-size:12px}
        #waReceiptModal th,#waReceiptModal td{border:1px solid #e3e6ea;padding:5px 7px;text-align:left;vertical-align:top}
        .wa-lbl{display:inline-block;padding:2px 7px;border-radius:10px;font-size:11px;font-weight:700;color:#fff}
    </style>
    <div style="overflow-x:auto;">
        <table id="datable_2" class="display" style="width:100%;">
            <thead>
                <tr>
                    <th style="width:28px;"><input type="checkbox" id="waReceiptAll" title="Select all (as filtered)"></th>
                    <th>#</th>
                    <th>Member Name</th>
                    <th>Flat/Shop No</th>
                    <th>Receipt Id</th>
                    <th width="10%">Date</th>
                    <th>Amount Paid</th>
                    <th>Society Bank</th>
                    <th>Payment Mode</th>
                    <th>Ref. No</th>
                    <th>Bill Type</th>
                    <th style="text-align:center;">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $i => $p)
                @php
                    $bankName = (int) $p->payment_mode === 1
                        ? ($cashHeads[$p->society_bank_id] ?? ($bankHeads[$p->society_bank_id] ?? ''))
                        : ($bankHeads[$p->society_bank_id] ?? ($cashHeads[$p->society_bank_id] ?? ''));
                @endphp
                <tr>
                    <td><input type="checkbox" class="wa-rcpt" value="{{ (int) $p->id }}"></td>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $p->member ? trim($p->member->member_prefix . ' ' . $p->member->member_name) : '' }}</td>
                    <td>{{ $p->member->flat_no ?? '' }}</td>
                    <td>{{ $p->receipt_id ?? '' }}</td>
                    <td>{{ ($p->payment_date && $p->payment_date != '0000-00-00') ? $p->payment_date : '' }}</td>
                    <td style="text-align:right;">{{ number_format($p->amount_paid ?? 0, 2) }}</td>
                    <td>{{ $bankName !== '' ? $bankName : ($p->societyBank->bank_name ?? '') }}</td>
                    <td>{{ $paymentModes[$p->payment_mode] ?? '' }}</td>
                    <td>{{ $p->cheque_reference_number ?? '' }}</td>
                    <td>{{ $p->bill_type ?? 'Regular' }}</td>
                    <td class="mp-act" style="text-align:center;">
                        <a href="javascript:void(0)" class="wa-rcpt-one" data-id="{{ (int) $p->id }}" title="Send receipt PDF on WhatsApp" style="color:#25D366;">&#128172;</a>
                        <a href="{{ route('society.memberPaymentVoucherPdf', $p->id) }}" target="_blank" title="View receipt PDF" style="color:#c0392b;">&#128196;</a>
                        @if($paymentsLocked)
                        <span title="Locked - Current Bill Update is Yes in Society Parameters" style="color:#999; font-size:15px;">&#128274;</span>
                        @else
                        <a href="{{ route('society.addMemberPayment', $p->id) }}" title="Edit" style="color:#1A4878;">&#9998;</a>
                        <form method="POST" action="{{ route('society.deleteMemberPayment', $p->id) }}" style="display:inline;" onsubmit="return confirm('Are you sure?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Delete" style="color:#e74c3c;">&#10006;</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- WhatsApp receipt results (CakePHP #waReceiptModal) --}}
<div id="waReceiptModal">
    <div class="box">
        <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid #eee;">
            <strong style="font-size:15px;">&#128172; WhatsApp Receipts</strong>
            <a href="javascript:void(0)" onclick="document.getElementById('waReceiptModal').style.display='none'" style="font-size:20px;text-decoration:none;color:#555;">&times;</a>
        </div>
        <div style="padding:12px 16px;overflow:auto;">
            <div id="waReceiptSummary" style="margin-bottom:10px;"></div>
            <table>
                <thead><tr><th>Receipt</th><th>Flat</th><th>Member</th><th>Phone</th><th>Status</th><th>Details</th></tr></thead>
                <tbody id="waReceiptRows"></tbody>
            </table>
        </div>
        <div style="padding:10px 16px;border-top:1px solid #eee;text-align:right;">
            <button type="button" class="btn btn-sm" style="background:#999;color:#fff;" onclick="document.getElementById('waReceiptModal').style.display='none'">Close</button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(document).ready(function(){
    var dt = null;
    if ($.fn.DataTable) {
        dt = $('#datable_2').DataTable({
            pageLength: 100,
            lengthMenu: [10, 25, 50, 100, 250, 500],
            order: [],
            autoWidth: false,
            language: { emptyTable: 'No payments found.' },
            columnDefs: [ { orderable: false, targets: [0, 11] } ]
        });
    }

    var sendUrl = @json(route('society.whatsappSendReceipts'));
    var csrf = @json(csrf_token());
    var chunkSize = 50;
    var statusLabel = {
        SENT: '<span class="wa-lbl" style="background:#1E8E4A">Sent</span>',
        FAILED: '<span class="wa-lbl" style="background:#c5221f">Failed</span>',
        NO_PHONE: '<span class="wa-lbl" style="background:#D9620B">No / invalid phone</span>',
        SKIPPED: '<span class="wa-lbl" style="background:#6b7280">Skipped</span>',
        NOT_SENT: '<span class="wa-lbl" style="background:#1E6BB8">Not sent</span>'
    };
    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
    // rows on other DataTable pages are not in the DOM - read them through its API (as filtered)
    function allRows() { return dt ? $(dt.rows({ search: 'applied' }).nodes()) : $('#datable_2 tbody tr'); }

    $('#waReceiptAll').on('change', function () {
        allRows().find('input.wa-rcpt').prop('checked', this.checked);
    });

    function send(ids) {
        if (!ids.length) { alert('Pehle receipts tick kijiye (left side ke box).'); return; }
        if (!confirm(ids.length + ' receipt(s) ka PDF members ko WhatsApp par bhejna hai?')) return;
        var counts = { SENT: 0, FAILED: 0, NO_PHONE: 0, SKIPPED: 0, NOT_SENT: 0 };
        $('#waReceiptRows').empty();
        $('#waReceiptSummary').html('Sending ' + ids.length + ' receipt(s)...');
        document.getElementById('waReceiptModal').style.display = 'flex';
        var chunks = [];
        for (var i = 0; i < ids.length; i += chunkSize) chunks.push(ids.slice(i, i + chunkSize));
        var done = 0;
        function summary(extra) {
            $('#waReceiptSummary').html('Sent: <b>' + counts.SENT + '</b> &nbsp; Failed: <b>' + counts.FAILED + '</b> &nbsp; No phone: <b>' + counts.NO_PHONE + '</b> &nbsp; Skipped: <b>' + counts.SKIPPED + '</b> &nbsp; Not sent: <b>' + counts.NOT_SENT + '</b>' + (extra || ''));
        }
        function next() {
            if (!chunks.length) { summary(''); return; }
            var part = chunks.shift();
            summary(' &nbsp; <i>(' + done + ' / ' + ids.length + ' done...)</i>');
            $.ajax({ url: sendUrl, method: 'POST', dataType: 'json', headers: { 'X-CSRF-TOKEN': csrf }, data: { payment_ids: part } })
                .done(function (res) {
                    if (res.error) { $('#waReceiptRows').append('<tr><td colspan="6" style="color:#c5221f;">' + esc(res.error) + '</td></tr>'); summary(''); return; }
                    var stop = false;
                    (res.results || []).forEach(function (r) {
                        counts[r.status] = (counts[r.status] || 0) + 1;
                        if (r.status === 'NOT_SENT') stop = true;
                        $('#waReceiptRows').append('<tr><td>' + esc(r.receipt_no) + '</td><td>' + esc(r.flat_no) + '</td><td>' + esc(r.member_name) + '</td><td>' + esc(r.phone) + '</td><td>' + (statusLabel[r.status] || esc(r.status)) + '</td><td>' + esc(r.error) + '</td></tr>');
                    });
                    done += part.length;
                    if (stop) { chunks.forEach(function (c) { done += c.length; counts.NOT_SENT += c.length; }); chunks = []; }
                    next();
                })
                .fail(function (x) {
                    $('#waReceiptRows').append('<tr><td colspan="6" style="color:#c5221f;">Server error ' + x.status + ' - try again.</td></tr>');
                    summary('');
                });
        }
        next();
    }

    $('#waReceiptBulkBtn').on('click', function () {
        var ids = [];
        allRows().find('input.wa-rcpt:checked').each(function () { ids.push(parseInt(this.value, 10)); });
        send(ids);
    });
    $('#datable_2').on('click', '.wa-rcpt-one', function () { send([parseInt($(this).data('id'), 10)]); });
});
</script>
@endsection
