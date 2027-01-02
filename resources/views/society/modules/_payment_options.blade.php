{{-- Society Parameters -> Member App Payment Options (TrustPe / Direct UPI). Own form, saved by PaymentOptionsController. --}}
@php
    $po = \App\Services\Payments\PaymentOptions::forSettingsPage((int) auth()->id());
    $poRow = $po['row'];
    $badge = fn ($s) => match ($s) { 'ACTIVE' => '#15803d', 'NOT READY' => '#b45309', default => '#6b7280' };
@endphp
<div class="card" id="payment-options" style="margin-top:20px;">
    <h3 style="margin-bottom:6px;">Member App Payment Options</h3>
    <div class="text-muted" style="font-size:12px; margin-bottom:14px;">Choose how members of this society can pay from the ELT Society app. Only the options set to Yes are shown to members.</div>

    @if(!$po['ready'])
        <div class="text-danger" style="font-size:13px;"><b>Not available yet:</b> this database has not been updated for payment options (Direct UPI). Please contact support.</div>
    @else
    <form method="POST" action="{{ route('society.paymentOptions') }}" enctype="multipart/form-data">
        @csrf
        <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 14px 20px;">
            <div class="form-group">
                <label>TrustPe Online Payment (UPI / card / net banking)</label>
                @php $tp = (string) old('trustpe_enabled', $po['trustpe_enabled']); @endphp
                <select name="trustpe_enabled" class="form-control">
                    <option value="1" {{ $tp === '1' ? 'selected' : '' }}>Yes</option>
                    <option value="0" {{ $tp === '0' ? 'selected' : '' }}>No</option>
                </select>
                <div class="text-muted" style="font-size:12px; margin-top:4px;">
                    TrustPe account (set by Admin):
                    <b>{{ $po['trustpe_account'] === 'ACTIVE' ? 'Active' : ($po['trustpe_account'] === 'OFF' ? 'Off' : 'Not set') }}</b>.
                    TrustPe is shown to members only when this is Yes and the account is Active.
                </div>
            </div>

            <div class="form-group">
                <label>Direct UPI Payment (no gateway charges)</label>
                @php $up = (string) old('upi_enabled', $po['upi_enabled']); @endphp
                <select name="upi_enabled" class="form-control">
                    <option value="0" {{ $up !== '1' ? 'selected' : '' }}>No</option>
                    <option value="1" {{ $up === '1' ? 'selected' : '' }}>Yes</option>
                </select>
                <div style="font-size:12px; margin-top:4px;">UPI Payment Status:
                    <span style="color:#fff; background:{{ $badge($po['upi_status']) }}; padding:1px 8px; border-radius:10px;">{{ $po['upi_status'] }}</span>
                </div>
            </div>

            <div class="form-group">
                <label>Society UPI ID</label>
                <input type="text" name="upi_id" class="form-control" maxlength="100" placeholder="societyname@okhdfcbank" value="{{ old('upi_id', $poRow->upi_id ?? '') }}">
                @error('upi_id')<div class="text-danger" style="font-size:12px;">{{ $message }}</div>@enderror
                <div class="text-muted" style="font-size:12px; margin-top:4px;">The society's OWN UPI ID, linked to the society's bank account. Money goes straight to it.</div>
            </div>

            <div class="form-group">
                <label>Society Payee Name</label>
                <input type="text" name="upi_payee_name" class="form-control" maxlength="100" placeholder="As on the bank account" value="{{ old('upi_payee_name', $poRow->upi_payee_name ?? '') }}">
                @error('upi_payee_name')<div class="text-danger" style="font-size:12px;">{{ $message }}</div>@enderror
            </div>

            <div class="form-group">
                <label>Society UPI QR Code (optional)</label>
                @if($po['qr_url'])
                    <div><img src="{{ $po['qr_url'] }}" alt="UPI QR" style="height:110px; width:110px; object-fit:contain; display:block; margin-bottom:6px;"></div>
                    <label style="font-weight:normal; font-size:12px;"><input type="checkbox" name="remove_upi_qr" value="1"> Remove this QR</label>
                @endif
                <input type="file" name="upi_qr" class="form-control" accept=".jpg,.jpeg,.png">
                @error('upi_qr')<div class="text-danger" style="font-size:12px;">{{ $message }}</div>@enderror
                <div class="text-muted" style="font-size:12px; margin-top:4px;">The app also makes its own QR with the exact amount for every payment.</div>
            </div>

            <div class="form-group">
                <label>Payment Instructions (shown to members)</label>
                <textarea name="upi_instructions" class="form-control" rows="4" maxlength="1000" placeholder="e.g. After paying, enter the 12-digit UTR from your UPI app.">{{ old('upi_instructions', $poRow->upi_instructions ?? '') }}</textarea>
                @error('upi_instructions')<div class="text-danger" style="font-size:12px;">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="text-muted" style="font-size:12px; margin:6px 0 12px;">
            Direct UPI: the member pays from any UPI app and enters the UTR; the receipt is then added to the member's ledger at once,
            on the Online Payment Bank chosen above (no receipt is posted while that bank is not set). The UTR is typed by the member:
            please match it with the society's bank statement.
        </div>
        <button type="submit" class="btn btn-primary">Save Payment Options</button>
    </form>
    @endif
</div>
