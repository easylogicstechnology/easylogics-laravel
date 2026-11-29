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
        $f += ['mid' => config('trustpe.mid'), 'currency' => 'INR', 'txnReqType' => 'S'];
        $plain = implode(',', array_map(fn ($k) => $this->clean($f[$k] ?? ''), self::REQUEST_SEQ));

        return [
            'action' => config('trustpe.pay_url'),
            'encryptReq' => $this->encrypt($plain),
            'checkSum' => $this->checksum($f['orderId'] . ',' . $f['amount']),
            'mid' => config('trustpe.mid'),
        ];
    }

    /** TrustPe's response (posted to our return URL): decrypted fields, or null when the MID or checksum is wrong. */
    public function readResponse(string $respData, string $checkSum, string $mid): ?array
    {
        if (!hash_equals((string) config('trustpe.mid'), $mid)) {
            return null;
        }
        $r = $this->fields((string) $this->decrypt($respData), self::RESPONSE_SEQ);
        if ($r === null) {
            return null;
        }
        $expected = $this->checksum($r['orderId'] . ',' . $r['payAmount'] . ',' . $r['responseCode'] . ',' . $r['responseMessage']);

        return hash_equals($expected, strtoupper(trim($checkSum))) ? $r : null;
    }

    /** Asks TrustPe for the transaction status (server to server). Null when it cannot be read or verified. */
    public function status(string $orderId, int $amountPaise, string $txnRefId): ?array
    {
        $f = ['mid' => config('trustpe.mid'), 'amount' => $amountPaise, 'txnRefId' => $txnRefId, 'orderId' => $orderId];
        $plain = implode(',', array_map(fn ($k) => $this->clean($f[$k]), self::STATUS_SEQ));
        try {
            $res = Http::timeout(25)->acceptJson()->asJson()->post(config('trustpe.status_url'), [
                'encryptStatus' => $this->encrypt($plain),
                'statusCheckSum' => $this->checksum($orderId),
                'mid' => config('trustpe.mid'),
            ]);
        } catch (\Throwable $e) {
            return null;
        }
        $d = $res->json('data');
        if (!is_array($d) || !hash_equals((string) config('trustpe.mid'), (string) ($d['mid'] ?? ''))) {
            return null;
        }
        $r = $this->fields((string) $this->decrypt((string) ($d['respData'] ?? '')), self::RESPONSE_SEQ);
        if ($r === null) {
            return null;
        }
        $expected = $this->checksum($r['orderId'] . ',' . $r['payAmount'] . ',' . $r['responseCode'] . ',' . $r['responseMessage']);

        return hash_equals($expected, strtoupper(trim((string) ($d['checkSum'] ?? '')))) ? $r : null;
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
        $k = (string) config('trustpe.secret_key');
        $k = strlen($k) < self::KEY_LEN ? str_pad($k, self::KEY_LEN, '0') : substr($k, 0, self::KEY_LEN);

        return hash_pbkdf2('sha256', $k, self::KDF_SALT, 65536, 32, true);
    }

    private function encrypt(string $data): string
    {
        return base64_encode((string) openssl_encrypt($data, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, str_repeat("\0", 16)));
    }

    private function decrypt(string $data): string|false
    {
        return openssl_decrypt((string) base64_decode($data, true), self::CIPHER, $this->key(), OPENSSL_RAW_DATA, str_repeat("\0", 16));
    }

    private function checksum(string $data): string
    {
        return strtoupper(bin2hex(hash_hmac('sha512', $data, base64_encode((string) config('trustpe.salt_key')), true)));
    }
}
