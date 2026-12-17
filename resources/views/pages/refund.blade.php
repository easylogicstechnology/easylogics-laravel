@extends('layouts.page')

@section('title', 'Refund & Cancellation Policy')
@section('meta_description', 'Refund and cancellation policy for online payments in the ELT Society app.')
@section('heading', 'Refund & Cancellation Policy')
@section('subheading', 'Last updated 17 December 2026')

@section('content')
    <p>
        This policy covers online payments made through the <strong>ELT Society</strong> app using our payment gateway partner,
        <strong>TrustPe</strong>. It is part of our <a href="{{ route('terms') }}">Terms &amp; Conditions</a>.
    </p>

    <h2>1. Cancelling a payment</h2>
    <ul>
        <li><strong>Before you pay:</strong> you can cancel at any time by closing the payment page. No money is taken. The payment link also stops working after 15 minutes.</li>
        <li><strong>After you pay:</strong> a successful payment cannot be cancelled. If it was made by mistake, ask for a refund as described below.</li>
    </ul>

    <h2>2. Money taken, but the payment failed or is pending</h2>
    <ul>
        <li>Wait for the status first. We keep checking a pending payment with the gateway. <strong>Please do not pay again while it is pending.</strong></li>
        <li>If the payment fails, the bank or the gateway normally returns the money to the same account by itself, usually within 5 to 7 working days. The exact time depends on your bank.</li>
        <li>If it has not come back after 7 working days, write to us with the details in section 5 and we will follow it up with the gateway.</li>
    </ul>

    <h2>3. When you can ask for a refund</h2>
    <ul>
        <li>You paid the same bill twice.</li>
        <li>You paid a wrong amount, more than you meant to.</li>
        <li>You paid for the wrong flat.</li>
        <li>Money was taken but no receipt was made, and the payment is not adjusted in your ledger.</li>
    </ul>
    <p>
        Please ask within <strong>7 days</strong> of the payment. A later request may still be accepted if your society agrees.
        This does not affect any right you have under the law.
    </p>

    <h2>4. What is not refunded</h2>
    <ul>
        <li>Maintenance and other dues that were correctly paid to your society. If you do not agree with a bill, please take it up with your society office.</li>
        <li>Fees charged by your bank or the gateway, unless they return them.</li>
    </ul>
    <p>Any extra amount you paid may, if you agree, stay in your ledger as an advance and be adjusted in your next bills.</p>

    <h2>5. How to ask for a refund</h2>
    <p>Write to your society office, with a copy to us at
        <a href="mailto:info@easylogicstechnology.com">info@easylogicstechnology.com</a>, and give:</p>
    <ul>
        <li>your name, society and flat number;</li>
        <li>the order number (starts with ORD) and the UTR number, both shown in the app under Pay dues;</li>
        <li>the date and amount, and the reason for the refund.</li>
    </ul>
    <p>Never send us your card number, CVV, UPI PIN, password or OTP.</p>

    <h2>6. How long it takes</h2>
    <ul>
        <li>Your society and we check the request, normally within <strong>7 working days</strong>.</li>
        <li>An approved refund is sent to the <strong>same account, card or UPI ID</strong> you paid from. It normally reaches you within 7 to 10 working days after approval, depending on your bank. We do not refund in cash.</li>
        <li>If a request is refused, we tell you the reason.</li>
    </ul>

    <h2>7. Cancelling a society's subscription</h2>
    <p>
        A society or reseller that wants to stop using our software can write to us. Cancellation and any refund of
        subscription fees follow the terms agreed in its subscription or order.
    </p>

    <h2>8. Contact</h2>
    <p>
        Easy Logics Technology, 2nd Floor, Office No. 214, Gaury Commercial Complex, Nagar Road,
        Near Vasai Station (East)<br>
        Phone: +91 8108107496 / +91 8208902649<br>
        E-mail: <a href="mailto:info@easylogicstechnology.com">info@easylogicstechnology.com</a>
    </p>
@endsection
