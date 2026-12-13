@extends('layouts.app')

@section('title', 'Member Dashboard - EasyLogics')

@section('content')
<div class="e3">
<div>
    <h2 class="e3-title">Member Dashboard</h2>
    <div class="e3-sub">{{ $societyMemberDetails['member_name'] ?? '' }}{{ !empty($societyMemberDetails['flat_no']) ? ' · Flat ' . $societyMemberDetails['flat_no'] : '' }}</div>
</div>

<div class="e3-grid">
    <section class="e3-card" aria-labelledby="e3Me">
        <h3 id="e3Me"><span class="e3-hi" aria-hidden="true"><i class="fa fa-user"></i></span>Member Details</h3>
        <table>
            <tbody>
                <tr><td style="color:#4A5B7A; width:40%;">Name</td><td><strong>{{ $societyMemberDetails['member_name'] ?? '-' }}</strong></td></tr>
                <tr><td style="color:#4A5B7A;">Flat No</td><td><strong>{{ $societyMemberDetails['flat_no'] ?? '-' }}</strong></td></tr>
                <tr><td style="color:#4A5B7A;">Email</td><td>{{ $societyMemberDetails['member_email'] ?? '-' }}</td></tr>
                <tr><td style="color:#4A5B7A;">Phone</td><td>{{ $societyMemberDetails['member_phone'] ?? '-' }}</td></tr>
                <tr><td style="color:#4A5B7A;">Unit Type</td><td>{{ $societyMemberDetails['unit_type'] ?? '-' }}</td></tr>
                <tr><td style="color:#4A5B7A;">Area</td><td>{{ $societyMemberDetails['area'] ?? '-' }}</td></tr>
            </tbody>
        </table>
    </section>

    <section class="e3-card" aria-labelledby="e3Pay">
        <h3 id="e3Pay"><span class="e3-hi" aria-hidden="true"><i class="fa fa-inr"></i></span>Payment History</h3>
        <table>
            <thead><tr><th>Date</th><th style="text-align:right;">Amount</th><th>Mode</th></tr></thead>
            <tbody>
                @forelse($societyMemberBillPaymentData as $payment)
                <tr>
                    <td>{{ $payment['payment_date'] ?? '-' }}</td>
                    <td style="text-align:right; font-weight:700;">{{ number_format($payment['amount_paid'] ?? 0, 2) }}</td>
                    <td>{{ $payment['payment_mode'] ?? '-' }}</td>
                </tr>
                @empty
                    <tr><td colspan="3" style="color:#4A5B7A; text-align:center; padding:20px;">No payment history found</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>

{{-- 13-12-2026: ELT Society app - 3D download card with QR --}}
@include('partials.app-qr-card', ['aqCompact' => true, 'aqHeading' => 'h3'])
</div>
@endsection
