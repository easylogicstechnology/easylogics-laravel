<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppPayment;
use App\Services\Payments\OnlineReceipt;
use App\Services\Payments\SocietyGateways;
use App\Services\Payments\TrustPeGateway;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Admin > Payment Gateway: each society's own TrustPe account (MID, Secret Key, Salt Key). Only Admin can see or
 * change these (route group EnsureRole:Admin). The two keys are kept encrypted and never shown again - only their
 * last 4 characters - and are never written to the log or the session.
 */
class SocietyGatewayController extends Controller
{
    /** The MID printed in TrustPe's sample kit. */
    private const SAMPLE_MID = '900000000000001';

    private const MIGRATION = 'database/migrations/2026_12_25_000001_create_society_payment_gateways.php';

    /** Direct UPI (member app): 3 new tables - society_payment_settings, elt_upi_payments, elt_upi_payment_logs. */
    private const UPI_MIGRATIONS = [
        'database/migrations/2027_01_02_000001_create_society_payment_settings.php',
        'database/migrations/2027_01_02_000002_create_elt_upi_payments.php',
    ];

    public function index(Request $request)
    {
        $ready = SocietyGateways::tableReady();
        $search = trim((string) $request->query('q', ''));
        $filter = (string) $request->query('show', '');

        $query = DB::table('societies as s')->where('s.status', 1)->where('s.society_name', '!=', '')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id');
        if ($search !== '') {
            $query->where(function ($w) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $w->where('s.society_name', 'like', $like)->orWhere('u.username', 'like', $like);
                if (ctype_digit($search)) {
                    $w->orWhere('s.id', (int) $search);
                }
            });
        }
        $columns = ['s.id', 's.society_name', 'u.username'];
        if ($ready) {
            $query->leftJoin('society_payment_gateways as g', 'g.society_id', '=', 's.id');
            array_push($columns, 'g.mid', 'g.secret_key_enc', 'g.secret_key_last4', 'g.salt_key_enc', 'g.salt_key_last4', 'g.status as gateway_status', 'g.updated_at');
            match ($filter) {
                'ACTIVE', 'OFF' => $query->where('g.status', $filter),
                'NONE' => $query->whereNull('g.id'),
                default => null,
            };
            $query->orderByRaw('CASE WHEN g.id IS NULL THEN 1 ELSE 0 END');   // societies with keys first
        }
        $societies = $query->orderBy('s.society_name')->orderBy('s.id')->select($columns)->paginate(25)->withQueryString();

        $societies->getCollection()->transform(function ($s) use ($ready) {
            $s->has_keys = $ready && $s->mid !== null;
            $s->keys_readable = $s->has_keys && SocietyGateways::decrypt($s->secret_key_enc) !== '' && SocietyGateways::decrypt($s->salt_key_enc) !== '';
            $s->bank_set = OnlineReceipt::bankId((int) $s->id) !== null;
            unset($s->secret_key_enc, $s->salt_key_enc);   // not even the encrypted keys go to the page

            return $s;
        });

        return view('admin.payment-gateway.index', [
            'ready' => $ready,
            'societies' => $societies,
            'search' => $search,
            'filter' => $filter,
            'fallback' => (bool) config('trustpe.common_fallback') && TrustPeGateway::ready(),
            'sampleMid' => self::SAMPLE_MID,
        ]);
    }

    /** Create or update one society's TrustPe account. A blank Secret / Salt Key keeps the saved one. */
    public function save(Request $request, int $societyId)
    {
        $back = redirect()->route('admin.paymentGateway', array_filter(['q' => $request->input('q'), 'show' => $request->input('show'), 'page' => $request->input('page')]));
        if (!SocietyGateways::tableReady()) {
            return $back->with('error', 'The payment gateway table is not created yet.');
        }
        $society = DB::table('societies')->where('id', $societyId)->where('status', 1)->first(['id', 'society_name']);
        if (!$society) {
            return $back->with('error', 'Society not found.');
        }

        // spaces or quote marks copied along with a key are removed
        $input = [
            'mid' => WhatsAppService::cleanSecret($request->input('mid')),
            'secret_key' => WhatsAppService::cleanSecret($request->input('secret_key')),
            'salt_key' => WhatsAppService::cleanSecret($request->input('salt_key')),
            'status' => $request->input('status'),
        ];
        // checked by hand: Laravel's own redirect would keep the typed keys in the session as "old input"
        $check = Validator::make($input, [
            'mid' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'secret_key' => ['nullable', 'string', 'max:500'],
            'salt_key' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'in:' . implode(',', SocietyGateways::STATUSES)],
        ], ['mid.regex' => 'MID can have only letters and digits.'], ['mid' => 'MID', 'secret_key' => 'Secret Key', 'salt_key' => 'Salt Key']);
        if ($check->fails()) {
            return $back->with('error', $society->society_name . ': ' . implode(' ', $check->errors()->all()));
        }

        $existing = DB::table('society_payment_gateways')->where('society_id', $societyId)->first();
        $secret = (string) $input['secret_key'];
        $salt = (string) $input['salt_key'];
        $sameMid = $existing && $existing->mid === $input['mid'];

        $other = DB::table('society_payment_gateways as g')->join('societies as s', 's.id', '=', 'g.society_id')
            ->where('g.mid', $input['mid'])->where('g.society_id', '!=', $societyId)->value('s.society_name');
        if ($other !== null) {
            return $back->with('error', $society->society_name . ': this MID is already saved for ' . $other . '. Each society needs its own MID, or its money goes to the other society.');
        }
        if (!$sameMid && ($secret === '' || $salt === '')) {
            return $back->with('error', $society->society_name . ': Secret Key and Salt Key are both needed with a new MID.');
        }
        if ($sameMid && (($secret === '' && SocietyGateways::decrypt($existing->secret_key_enc) === '') || ($salt === '' && SocietyGateways::decrypt($existing->salt_key_enc) === ''))) {
            return $back->with('error', $society->society_name . ': the saved keys cannot be read any more. Please enter the Secret Key and Salt Key again.');
        }
        if ($existing && !$sameMid) {
            // the old MID is the only way to learn the result of these payments
            $open = AppPayment::where('society_id', $societyId)->where('mid', $existing->mid)->where('created_at', '>', now()->subDays(3))
                ->get()->filter(fn ($p) => \App\Http\Controllers\Api\V1\PaymentController::stillOpen($p))->count();
            if ($open) {
                return $back->with('error', $society->society_name . ': ' . $open . ' payment(s) of the old MID are still pending at the bank. Set it OFF now, and change the MID when they are settled (at most 3 days).');
            }
        }

        $row = ['gateway' => 'trustpe', 'mid' => $input['mid'], 'status' => $input['status'], 'updated_by' => Auth::id(), 'updated_at' => now()->format('Y-m-d H:i:s')];
        if ($secret !== '') {
            $row += ['secret_key_enc' => Crypt::encryptString($secret), 'secret_key_last4' => substr($secret, -4)];
        }
        if ($salt !== '') {
            $row += ['salt_key_enc' => Crypt::encryptString($salt), 'salt_key_last4' => substr($salt, -4)];
        }
        if ($existing) {
            DB::table('society_payment_gateways')->where('id', $existing->id)->update($row);
        } else {
            DB::table('society_payment_gateways')->insert($row + ['society_id' => $societyId, 'created_at' => $row['updated_at']]);
        }
        Log::info('Payment gateway of society ' . $societyId . ' saved by user ' . Auth::id() . ': ' . $input['status']
            . ($sameMid ? '' : ', MID changed') . ($secret !== '' ? ', secret key changed' : '') . ($salt !== '' ? ', salt key changed' : ''));

        return $back->with('success', $society->society_name . ': TrustPe keys saved. Online payment is ' . ($input['status'] === 'ACTIVE' ? 'ON.' : 'OFF.'));
    }

    /** "Create table" button: runs only this page's own migration (adds one table and one column, drops nothing). */
    public function migrate()
    {
        try {
            Artisan::call('migrate', ['--path' => self::MIGRATION, '--force' => true]);
        } catch (\Throwable $e) {
            Log::error('Payment gateway migration failed: ' . $e->getMessage());

            return redirect()->route('admin.paymentGateway')->with('error', 'The table could not be created. The reason is in the log.');
        }

        return redirect()->route('admin.paymentGateway')->with('success', 'Payment gateway table is ready.');
    }

    /** "Create UPI tables" button: runs only the two Direct UPI migrations (3 new tables; nothing is dropped or changed). */
    public function migrateUpi()
    {
        try {
            foreach (self::UPI_MIGRATIONS as $path) {
                Artisan::call('migrate', ['--path' => $path, '--force' => true]);
            }
        } catch (\Throwable $e) {
            Log::error('Direct UPI migration failed: ' . $e->getMessage());

            return redirect()->route('admin.paymentGateway')->with('error', 'The UPI tables could not be created. The reason is in the log.');
        }

        return redirect()->route('admin.paymentGateway')->with('success', 'Direct UPI tables are ready. Each society can now switch UPI on in Society Parameters.');
    }
}
