@extends('layouts.app')

@section('title', ($society->society_name ?? 'Society') . ' Dashboard - EasyLogics')

@section('content')
<div class="e3">
<div>
    <h2 class="e3-title">{{ $society->society_name ?? 'Society' }}</h2>
    <div class="e3-sub">Society Dashboard</div>
</div>

@if(!session('fy.year_id'))
<div class="alert alert-error" style="margin:0;">
    No financial year is mapped to this society. Please contact Admin to assign a financial year.
</div>
@endif

<section class="e3-tiles" aria-label="Summary">
    <div class="e3-tile t-navy">
        <div class="e3-top"><div><div class="e3-val" data-e3-count="{{ (int) $societyFlatsSummary['flatCount'] }}">{{ number_format($societyFlatsSummary['flatCount']) }}</div><div class="e3-lbl">Total Flats</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-building"></i></span></div>
        <div class="e3-foot"><div>Commercial<b>{{ $societyFlatsSummary['commercialFlats'] }}</b></div><div>Residential<b>{{ $societyFlatsSummary['residentialCount'] }}</b></div></div>
    </div>
    <div class="e3-tile t-orange">
        <div class="e3-top"><div><div class="e3-val sm">&#8377; {{ number_format($totalCollection ?? 0, 2) }}</div><div class="e3-lbl">Collection This Year</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-inr"></i></span></div>
        <div class="e3-foot"><div>Cash<b>{{ number_format($societyCollectionSummary['cashPayment'], 2) }}</b></div><div>Bank<b>{{ number_format($societyCollectionSummary['bankPayment'], 2) }}</b></div></div>
    </div>
    <div class="e3-tile t-sky">
        <div class="e3-top"><div><div class="e3-val sm">&#8377; {{ number_format($totalOutstanding ?? 0, 2) }}</div><div class="e3-lbl">Total Outstanding This Year</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-file-text-o"></i></span></div>
    </div>
    <div class="e3-tile t-deep">
        <div class="e3-top"><div><div class="e3-val sm">&#8377; {{ number_format($totalExpenses ?? 0, 2) }}</div><div class="e3-lbl">Total Expenses This Year</div></div><span class="e3-ico" aria-hidden="true"><i class="fa fa-refresh"></i></span></div>
    </div>
</section>

{{-- 13-12-2026: ELT Society app - 3D download card with QR, e-mail / WhatsApp the link to members --}}
@include('partials.app-qr-card', [
    'aqCompact' => true,
    'aqHeading' => 'h3',
    'aqInvite' => \Illuminate\Support\Facades\Route::has('society.memberApp.appInvite') ? route('society.memberApp.appInvite') : null,
    'aqShare' => true,
])

<div class="e3-grid">
    <section class="e3-card">
        <h3><span class="e3-hi" aria-hidden="true"><i class="fa fa-exclamation-circle"></i></span>Due From Member</h3>
        <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th>#</th><th>Flat No</th><th>Name</th><th style="text-align:right;">Amount</th></tr>
            </thead>
            <tbody>
                @forelse($getDuesFromMemberDetails as $i => $due)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $due->flat_no }}</td>
                    <td>{{ $due->member->member_name ?? '' }}</td>
                    <td style="text-align:right;">{{ number_format(abs($due->amount_payable), 2) }} {{ $due->amount_payable >= 0 ? 'Dr' : 'Cr' }}</td>
                </tr>
                @empty
                    <tr><td colspan="4" style="color:#4A5B7A; text-align:center;">No dues found</td></tr>
                @endforelse
                @if($getDuesFromMemberDetails->count() >= 5)
                <tr><td colspan="4" style="text-align:center;"><a href="#" class="e3-more">Click here to view due from members.</a></td></tr>
                @endif
            </tbody>
        </table>
        </div>
    </section>

    <section class="e3-card">
        <h3><span class="e3-hi" aria-hidden="true"><i class="fa fa-pie-chart"></i></span>Expenses Summary</h3>
        <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th>#</th><th>Name</th><th style="text-align:right;">Amount</th></tr>
            </thead>
            <tbody>
                @forelse($getSocietyExpensesDetails as $i => $expense)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $expense->particulars }}</td>
                    <td style="text-align:right;">{{ number_format(abs($expense->amount), 2) }} {{ $expense->amount >= 0 ? 'Dr' : 'Cr' }}</td>
                </tr>
                @empty
                    <tr><td colspan="3" style="color:#4A5B7A; text-align:center;">No expenses found</td></tr>
                @endforelse
                @if($getSocietyExpensesDetails->count() >= 5)
                <tr><td colspan="3" style="text-align:center;"><a href="#" class="e3-more">Click here to view all payments.</a></td></tr>
                @endif
            </tbody>
        </table>
        </div>
    </section>

    <section class="e3-card">
        <h3><span class="e3-hi" aria-hidden="true"><i class="fa fa-file-text-o"></i></span>Bill Summary</h3>
        <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th>#</th><th>Month</th><th style="text-align:right;">Amount</th><th style="text-align:right;">Collection</th><th style="text-align:right;">Dues</th></tr>
            </thead>
            <tbody>
                @forelse($dashboardBillSummaryDetails as $month => $data)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $data['monthName'] }}</td>
                    <td style="text-align:right;">{{ number_format($data['amount'], 2) }}</td>
                    <td style="text-align:right;">{{ number_format($data['collectionAmount'], 2) }}</td>
                    <td style="text-align:right;">{{ number_format($data['dueAmount'], 2) }}</td>
                </tr>
                @empty
                    <tr><td colspan="5" style="color:#4A5B7A; text-align:center;">No bills found</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </section>
</div>

<div class="e3-grid">
    <section class="e3-card">
        <h3><span class="e3-hi" aria-hidden="true"><i class="fa fa-check-square-o"></i></span>Latest Receipts</h3>
        <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th>#</th><th>Flat</th><th>Name</th><th>Receipt</th><th style="text-align:right;">Amount</th></tr>
            </thead>
            <tbody>
                @forelse($getReceiptDetails as $i => $receipt)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $receipt->member->flat_no ?? '' }}</td>
                    <td>{{ $receipt->member->member_name ?? '' }}</td>
                    <td>{{ $receipt->bill_generated_id }}</td>
                    <td style="text-align:right;">{{ number_format(abs($receipt->amount_paid), 2) }} {{ $receipt->amount_paid >= 0 ? 'Dr' : 'Cr' }}</td>
                </tr>
                @empty
                    <tr><td colspan="5" style="color:#4A5B7A; text-align:center;">No receipts found</td></tr>
                @endforelse
                @if($getReceiptDetails->count() >= 5)
                <tr><td colspan="5" style="text-align:center;"><a href="#" class="e3-more">Click here to view all latest receipts.</a></td></tr>
                @endif
            </tbody>
        </table>
        </div>
    </section>

    <section class="e3-card">
        <h3><span class="e3-hi" aria-hidden="true"><i class="fa fa-credit-card"></i></span>Latest Payments</h3>
        <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr><th>#</th><th>Date</th><th>Vendor</th><th style="text-align:right;">Amount</th></tr>
            </thead>
            <tbody>
                @forelse($getSocietyLatestPaymentDetails as $i => $payment)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $payment->payment_date ? date('d/m/Y', strtotime($payment->payment_date)) : '' }}</td>
                    <td>{{ $payment->particulars ?? '' }}</td>
                    <td style="text-align:right;">{{ number_format(abs($payment->amount), 2) }} {{ $payment->amount >= 0 ? 'Dr' : 'Cr' }}</td>
                </tr>
                @empty
                    <tr><td colspan="4" style="color:#4A5B7A; text-align:center;">No payments found</td></tr>
                @endforelse
                @if($getSocietyLatestPaymentDetails->count() >= 5)
                <tr><td colspan="4" style="text-align:center;"><a href="#" class="e3-more">Click here to view all latest payments.</a></td></tr>
                @endif
            </tbody>
        </table>
        </div>
    </section>
</div>
</div>
@endsection
