<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Http;

/**
 * TrustPe non-seamless gateway, ported from TrustPe's PHP kit (TrustPeConfig.php, docs/trustpe-kit):
 * AES-256-CBC with a PBKDF2 key from the secret key, comma-joined fields in TrustPe's fixed order, and an
 * HMAC-SHA512 checksum with the salt key. Amounts go to TrustPe in paise.
 */
class TrustPeGateway
{
    private const KEY_LEN = 35;
    private const KDF_SALT = 'Asdf@1234';   // fixed in TrustPe's kit
    private const CIPHER = 'aes-256-cbc';

    private const REQUEST_SEQ = ['mid', 'orderId', 'amount', 'currency', 'txnReqType', 'undefinedField1', 'undefinedField2', 'undefinedField3',
        'undefinedField4', 'undefinedField5', 'undefinedField6', 'undefinedField7', 'undefinedField8', 'undefinedField9', 'undefinedField10',
        'emailId', 'mobileNo', 'address', 'city', 'state', 'pincode', 'source', 'emailInvoice', 'mobileInvoice', 'customerName', 'respUrl',
        'optional1', 'optional2', 'longitude', 'latitude'];

    private const RESPONSE_SEQ = ['mid', 'orderId', 'txnRefId', 'amount', 'currency', 'txnReqType', 'undefinedField1', 'undefinedField2',
        'undefinedField3', 'undefinedField4', 'undefinedField5', 'undefinedField6', 'undefinedField7', 'undefinedField8', 'undefinedField9',
        'undefinedField10', 'emailId', 'mobileNo', 'address', 'city', 'state', 'pincode', 'responseCode', 'responseMessage', 'payAmount',
        'txnRespDate', 'upiString', 'customerVpaId', 'rrn', 'utr', 'respErrorMessage'];

    private const STATUS_SEQ = ['mid', 'amount', 'txnRefId', 'orderId'];

    /** Why the last readResponse() / status() gave null - for the log only (never contains a key or the raw data). */
    public ?string $lastError = null;

    /** MID and keys this object works with: a society's own (SocietyGateways) or the common account in .env. */
    private array $account;

    /** @param array{mid: string, secret_key: string, salt_key: string}|null $account */
    public function __construct(?array $account = null)
    {
        $this->account = $account ?? [
            'mid' => (string) config('trustpe.mid'),
            'secret_key' => (string) config('trustpe.secret_key'),
            'salt_key' => (string) config('trustpe.salt_key'),
        ];
    }

    public function mid(): string
    {
        return $this->account['mid'];
    }

    /** The common account in .env. What a society uses is decided by SocietyGateways. */
    public static function ready(): bool
    {
        return config('trustpe.enabled') && config('trustpe.mid') !== '' && config('trustpe.secret_key') !== '' && config('trustpe.salt_key') !== '';
    }

    public static function paise(float $rupees): int
    {
        return (int) round($rupees * 100);
    }

    /** The three fields the browser posts to TrustPe's payment page. */
    public function paymentForm(array $f): array
    {
        $f += ['mid' => $this->mid(), 'currency' => 'INR', 'txnReqType' => 'S'];
        $plain = implode(',', array_map(fn ($k) => $this->clean($f[$k] ?? ''), self::REQUEST_SEQ));

        return [
            'action' => config('trustpe.pay_url'),
            'encryptReq' => $this->encrypt($plain),
            'checkSum' => $this->checksum($f['orderId'] . ',' . $f['amount']),
            'mid' => $this->mid(),
        ];
    }

    /** TrustPe's response (posted to our return URL): decrypted fields, or null when the MID or checksum is wrong. */
    public function readResponse(string $respData, string $checkSum, string $mid): ?array
    {
        $this->lastError = null;
        if (!hash_equals($this->mid(), trim($mid))) {
            $this->lastError = $mid === '' ? 'no mid in the response' : 'MID mismatch';

            return null;
        }

        return $this->verified((string) $this->decrypt($respData), $checkSum);
    }

    /** Decrypted response fields if the checksum matches; sets lastError otherwise. */
    private function verified(string $plain, string $checkSum): ?array
    {
        if ($plain === '') {
            $this->lastError = 'respData could not be decrypted (wrong secret key, or empty / damaged data)';

            return null;
        }
        $r = $this->fields($plain, self::RESPONSE_SEQ);
        if ($r === null) {
            $this->lastError = 'decrypted data has no order id';

            return null;
        }
        $expected = $this->checksum($r['orderId'] . ',' . $r['payAmount'] . ',' . $r['responseCode'] . ',' . $r['responseMessage']);
        if (!hash_equals($expected, strtoupper(trim($checkSum)))) {
            $this->lastError = 'checksum mismatch (wrong salt key, or the data was changed) for ' . $r['orderId'];

            return null;
        }

        return $r;
    }

    /**
     * Asks TrustPe for the transaction status (server to server). Null when it cannot be read or verified.
     * As in TrustPe's kit only the order id is required: txnRefId may be '' (member closed the browser before
     * TrustPe sent them back, so we never got it) - that is how stuck "pending" payments get settled.
     */
    public function status(string $orderId, int $amountPaise, string $txnRefId = ''): ?array
    {
        $this->lastError = null;
        $f = ['mid' => $this->mid(), 'amount' => $amountPaise, 'txnRefId' => $txnRefId, 'orderId' => $orderId];
        $plain = implode(',', array_map(fn ($k) => $this->clean($f[$k]), self::STATUS_SEQ));
        try {
            $res = Http::timeout(25)->acceptJson()->asJson()->post(config('trustpe.status_url'), [
                'encryptStatus' => $this->encrypt($plain),
                'statusCheckSum' => $this->checksum($orderId),
                'mid' => $this->mid(),
            ]);
        } catch (\Throwable $e) {
            $this->lastError = 'status API not reachable';

            return null;
        }
        $d = $res->json('data');
        if (!is_array($d) || !hash_equals($this->mid(), (string) ($d['mid'] ?? ''))) {
            $this->lastError = 'status API: HTTP ' . $res->status() . ', no answer for this order / MID';

            return null;
        }
        $r = $this->verified((string) $this->decrypt((string) ($d['respData'] ?? '')), (string) ($d['checkSum'] ?? ''));
        if ($r !== null && $r['orderId'] !== $orderId) {
            $this->lastError = 'status API answered for another order';

            return null;
        }

        return $r;
    }

    /**
     * TrustPe answered, but the bank has not decided yet ("Pending From Bank", seen on 05-12-2026): not paid and
     * not failed - keep asking the status API. Codes from TRUSTPE_PENDING_CODES, or a message that says so.
     */
    public static function isPending(array $r): bool
    {
        if (self::isSuccess($r)) {
            return false;
        }
        $codes = array_map('strtoupper', config('trustpe.pending_codes', []));
        if ($codes && in_array(strtoupper(trim((string) ($r['responseCode'] ?? ''))), $codes, true)) {
            return true;
        }

        return self::looksPending((string) ($r['responseMessage'] ?? '')) || self::looksPending((string) ($r['respErrorMessage'] ?? ''));
    }

    public static function looksPending(?string $message): bool
    {
        return (bool) preg_match('/pending|processing|in[\s-]?progress|awaiting|under\s?process/i', (string) $message);
    }

    public static function isSuccess(array $r): bool
    {
        $codes = array_map('strtoupper', config('trustpe.success_codes', []));

        return in_array(strtoupper(trim((string) ($r['responseCode'] ?? ''))), $codes, true);
    }

    // ---- TrustPe kit crypto ----

    private function clean($v): string
    {
        return str_replace([',', "\r", "\n"], ' ', (string) $v);   // a comma would shift TrustPe's fields
    }

    private function fields(string $plain, array $seq): ?array
    {
        if ($plain === '') {
            return null;
        }
        $parts = explode(',', $plain);
        $out = [];
        foreach ($seq as $i => $k) {
            $out[$k] = $parts[$i] ?? '';
        }

        return $out['orderId'] !== '' ? $out : null;
    }

    private function key(): string
    {
        $k = $this->account['secret_key'];
        $k = strlen($k) < self::KEY_LEN ? str_pad($k, self::KEY_LEN, '0') : substr($k, 0, self::KEY_LEN);

        return hash_pbkdf2('sha256', $k, self::KDF_SALT, 65536, 32, true);
    }

    private function encrypt(string $data): string
    {
        return base64_encode((string) openssl_encrypt($data, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, str_repeat("\0", 16)));
    }

    private function decrypt(string $data): string|false
    {
        // a "+" in the base64 can arrive as a space when the form post is not encoded - put it back first,
        // then decode strictly, or leniently like TrustPe's own kit does
        $data = str_replace(' ', '+', trim($data));
        $raw = base64_decode($data, true);
        if ($raw === false) {
            $raw = base64_decode($data);
        }
        if ($raw === false || $raw === '') {
            return false;
        }

        return openssl_decrypt($raw, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, str_repeat("\0", 16));
    }

    private function checksum(string $data): string
    {
        return strtoupper(bin2hex(hash_hmac('sha512', $data, base64_encode($this->account['salt_key']), true)));
    }
}
