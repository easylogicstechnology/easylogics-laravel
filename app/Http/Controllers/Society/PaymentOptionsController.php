<?php

namespace App\Http\Controllers\Society;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Society Parameters -> Member App Payment Options: the society chooses which ways its members can pay from the app.
 *  - TrustPe on / off (TrustPe also needs the society's own account ACTIVE in Admin > Payment Gateway, as before);
 *  - Direct UPI on / off, with the society's OWN UPI ID, payee name, QR image and instructions.
 * Saved for the logged-in society only (Auth::id() = society id), never for another society.
 */
class PaymentOptionsController extends Controller
{
    public function save(Request $request)
    {
        $societyId = (int) Auth::id();
        if (!PaymentOptions::tableReady()) {
            return redirect()->route('society.parameters')->with('error', 'Payment options are not available yet: this database has not been updated for them. Please contact support.');
        }

        $data = $request->validate([
            'trustpe_enabled' => ['required', 'in:0,1'],
            'upi_enabled' => ['required', 'in:0,1'],
            'upi_id' => ['nullable', 'string', 'max:100'],
            'upi_payee_name' => ['nullable', 'string', 'max:100'],
            'upi_instructions' => ['nullable', 'string', 'max:1000'],
            'upi_qr' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'remove_upi_qr' => ['nullable', 'in:1'],
        ], [], ['upi_id' => 'UPI ID', 'upi_qr' => 'QR code image']);

        $upiId = trim((string) ($data['upi_id'] ?? ''));
        if ($upiId !== '' && !PaymentOptions::validUpiId($upiId)) {
            return back()->withInput()->withErrors(['upi_id' => 'Please enter a valid UPI ID, for example societyname@okhdfcbank.']);
        }
        if ((int) $data['upi_enabled'] === 1 && $upiId === '') {
            return back()->withInput()->withErrors(['upi_id' => 'Please enter the society\'s own UPI ID to switch on Direct UPI.']);
        }

        $row = PaymentOptions::row($societyId);
        $qrPath = $row->upi_qr_path ?? null;
        if (!empty($data['remove_upi_qr'])) {
            $qrPath = null;
        }
        if ($file = $request->file('upi_qr')) {
            if (@getimagesize($file->getRealPath()) === false) {
                return back()->withInput()->withErrors(['upi_qr' => 'The QR code must be a JPG or PNG picture.']);
            }
            $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
            $ext = $ext === 'jpeg' ? 'jpg' : $ext;
            $folder = public_path('img/payment_upi/' . $societyId);
            File::ensureDirectoryExists($folder);
            $name = $societyId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $file->move($folder, $name);
            $qrPath = 'img/payment_upi/' . $societyId . '/' . $name;
        }

        $values = [
            'trustpe_enabled' => (int) $data['trustpe_enabled'],
            'upi_enabled' => (int) $data['upi_enabled'],
            'upi_id' => $upiId !== '' ? $upiId : null,
            'upi_payee_name' => trim((string) ($data['upi_payee_name'] ?? '')) ?: null,
            'upi_instructions' => trim((string) ($data['upi_instructions'] ?? '')) ?: null,
            'upi_qr_path' => $qrPath,
            'updated_by' => (int) Auth::id(),
            'updated_at' => now(),
        ];
        if ($row) {
            DB::table('society_payment_settings')->where('society_id', $societyId)->update($values);
        } else {
            DB::table('society_payment_settings')->insert($values + ['society_id' => $societyId, 'created_at' => now()]);
        }

        return redirect()->route('society.parameters')->with('success', 'Member app payment options have been saved.');
    }
}
