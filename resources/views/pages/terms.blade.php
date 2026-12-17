@extends('layouts.page')

@section('title', 'Terms & Conditions')
@section('meta_description', 'Terms & Conditions for the ELT Society app and Easy Logics Technology services, including online payments through TrustPe.')
@section('heading', 'Terms & Conditions')
@section('subheading', 'Last updated 17 December 2026')

@section('content')
    <p>
        These Terms &amp; Conditions ("Terms") apply to the websites, the society accounting software and the
        <strong>ELT Society</strong> mobile app (together, the "Services") provided by
        <strong>Easy Logics Technology</strong> ("we", "us", "our"). By ticking "I have read and agree" at login, or by
        using the Services, you accept these Terms, our <a href="{{ route('privacy') }}">Privacy Policy</a> and our
        <a href="{{ route('refund') }}">Refund &amp; Cancellation Policy</a>.
    </p>

    <h2>1. Who may use the Services</h2>
    <p>
        The Services are for housing societies and the people a society adds: members, committee members, security guards,
        accountants and property managers. Your society decides who gets a login and which features are switched on.
        We or your society may stop a login that is misused, or when the society no longer uses the Services.
    </p>

    <h2>2. Your login</h2>
    <ul>
        <li>You log in with a one-time code sent to your registered mobile number or e-mail, or with a username and password.</li>
        <li>Do not share your code or password with anyone. We never ask for them by phone or message.</li>
        <li>You are responsible for what is done with your login. Log out on a phone that you share, sell or give away.</li>
        <li>Tell your society office at once if your mobile number or e-mail changes, or if you sell or leave your flat.</li>
    </ul>

    <h2>3. Bills, ledger and receipts</h2>
    <p>
        Bills, interest, dues, receipts, notices and other records are prepared by your society. We provide the software that
        shows them. If an amount looks wrong, please contact your society office; only the society can correct its accounts.
    </p>

    <h2 id="payments">4. Online payments (TrustPe)</h2>
    <ul>
        <li>When your society has online payment switched on, "Pay Now" takes you to the payment page of our payment gateway partner, <strong>TrustPe</strong>. The payment methods offered there (such as UPI, debit or credit card and net banking) are provided by TrustPe and the banks, and their own terms also apply.</li>
        <li>You enter your card, UPI or bank details only on that payment page. We do not receive or store your card number, CVV, UPI PIN or bank password.</li>
        <li>Before you pay, check the flat and the amount. You can change the amount, so you are responsible for the amount you enter.</li>
        <li>Online payments are accepted only in Indian Rupees, and only for dues of the flat selected in the app.</li>
        <li>A payment is complete only when the gateway confirms it to us. Until then it shows as <strong>pending</strong>, and we keep checking its status. <strong>Do not pay again while a payment is pending.</strong></li>
        <li>After a confirmed payment, the receipt is added to your society's records and shows in the app under Receipts. This can take some time if your society's settings are not complete.</li>
        <li>Your bank or the gateway may charge a fee. Any such fee is shown by them before you pay.</li>
        <li>Delays or failures at the bank, the UPI network or the gateway are outside our control, but we will help you and your society trace the payment.</li>
        <li>Failed, duplicate and wrong payments are handled under our <a href="{{ route('refund') }}">Refund &amp; Cancellation Policy</a>.</li>
    </ul>

    <h2>5. Visitors and gate alerts</h2>
    <ul>
        <li>The security guard may record a visitor's name, mobile number, vehicle number, purpose and photo so that you can approve or deny entry. Use this information only for that purpose, and do not share it.</li>
        <li>If you keep visitor alerts on after logging out, anyone holding that phone can see your visitors' names and photos. You can turn alerts off on the login screen.</li>
        <li>Alerts need internet and the right phone settings, and can be delayed or missed. They do not replace your society's security arrangements. In an emergency, call the police or the society directly.</li>
    </ul>

    <h2>6. Acceptable use</h2>
    <p>
        Do not use the Services for anything unlawful, enter false information, try to see another flat's or society's data,
        or disturb, copy or break into the Services.
    </p>

    <h2>7. Society data</h2>
    <p>
        Each society owns the data it enters and is responsible for its accuracy. We process it to provide the Services, as
        described in our <a href="{{ route('privacy') }}">Privacy Policy</a>.
    </p>

    <h2>8. Subscription fees for societies</h2>
    <p>
        Where a society or reseller pays us for the Services, the fees and billing terms are as agreed in its subscription or
        order. Such fees are non-refundable except where required by law or expressly agreed.
    </p>

    <h2>9. Availability</h2>
    <p>
        We work to keep the Services running, but we cannot promise that they will never be interrupted. We may carry out
        maintenance, updates or changes from time to time.
    </p>

    <h2>10. Limitation of liability</h2>
    <p>
        To the extent permitted by law, we are not liable for any indirect, incidental or consequential damages arising from
        your use of the Services. Nothing in these Terms limits liability or consumer rights that cannot be limited under
        applicable law.
    </p>

    <h2>11. Changes to these Terms</h2>
    <p>
        We may update these Terms. The date at the top shows the latest version. If you keep using the Services after a
        change takes effect, you accept the updated Terms.
    </p>

    <h2>12. Governing law</h2>
    <p>These Terms are governed by the laws of India.</p>

    <h2>13. Contact and complaints</h2>
    <p>
        Easy Logics Technology, 2nd Floor, Office No. 214, Gaury Commercial Complex, Nagar Road,
        Near Vasai Station (East)<br>
        Phone: +91 8108107496 / +91 8208902649<br>
        E-mail: <a href="mailto:info@easylogicstechnology.com">info@easylogicstechnology.com</a>
    </p>
@endsection
