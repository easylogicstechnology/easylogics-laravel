<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Firebase Cloud Messaging (HTTP v1) without extra packages.
 * - OAuth access token: a JWT signed with the service account key (RS256, openssl), cached 50 minutes.
 * - Sends DATA-ONLY, high-priority messages: the app itself builds the ringing notification (photo, sound,
 *   Approve / Deny buttons), also when the app is closed.
 * - Tokens that Firebase reports as not registered are deleted.
 * Without the two config files (see config/push.php) every call is a quiet no-op.
 */
class Fcm
{
    public static function enabled(): bool
    {
        return self::serviceAccount() !== null && Schema::hasTable('app_push_tokens');
    }

    /** Public Android client settings for the app (from google-services.json; these are not secrets). */
    public static function clientConfig(): ?array
    {
        $path = config('push.android_config');
        if (!$path || !is_readable($path)) {
            return null;
        }
        $j = json_decode((string) file_get_contents($path), true);
        if (!is_array($j)) {
            return null;
        }
        $pkg = config('push.android_package');
        $client = collect($j['client'] ?? [])->first(fn ($c) => ($c['client_info']['android_client_info']['package_name'] ?? null) === $pkg) ?? ($j['client'][0] ?? null);
        $appId = $client['client_info']['mobilesdk_app_id'] ?? null;
        $apiKey = $client['api_key'][0]['current_key'] ?? null;
        $projectId = $j['project_info']['project_id'] ?? null;
        $sender = $j['project_info']['project_number'] ?? null;
        if (!$appId || !$apiKey || !$projectId || !$sender) {
            return null;
        }

        return ['app_id' => $appId, 'api_key' => $apiKey, 'project_id' => $projectId, 'sender_id' => (string) $sender];
    }

    private static ?array $sa = null;
    private static bool $saLoaded = false;

    private static function serviceAccount(): ?array
    {
        if (self::$saLoaded) {
            return self::$sa;
        }
        self::$saLoaded = true;
        $path = config('push.service_account');
        $j = ($path && is_readable($path)) ? json_decode((string) file_get_contents($path), true) : null;

        return self::$sa = (is_array($j) && !empty($j['client_email']) && !empty($j['private_key']) && !empty($j['project_id'])) ? $j : null;
    }

    /** Forget the cached service account (tests, or after the file is replaced in a long-running process). */
    public static function reset(): void
    {
        self::$saLoaded = false;
        self::$sa = null;
    }

    private static function accessToken(array $sa): ?string
    {
        return Cache::remember('fcm_access_token_' . md5($sa['client_email']), 3000, function () use ($sa) {
            $now = time();
            $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $b64(json_encode(['iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
            $sig = '';
            if (!openssl_sign("$head.$claims", $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
                Log::warning('FCM: could not sign the access token request (bad private key?)');

                return null;
            }
            $res = Http::asForm()->timeout((int) config('push.timeout', 5))->post($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "$head.$claims." . $b64($sig),
            ]);
            if (!$res->ok() || !$res->json('access_token')) {
                Log::warning('FCM: access token refused', ['status' => $res->status()]);

                return null;
            }

            return $res->json('access_token');
        }) ?: null;
    }

    /**
     * Sends $data (string values) to every token. Returns the number of phones that accepted it.
     * $ttl = seconds Firebase keeps trying while the phone is offline (a ring is useless after the deadline).
     */
    public static function send(array $tokens, array $data, int $ttl = 600): int
    {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if (!$tokens || !self::enabled()) {
            return 0;
        }
        $sa = self::serviceAccount();
        $access = self::accessToken($sa);
        if (!$access) {
            Cache::forget('fcm_access_token_' . md5($sa['client_email']));

            return 0;
        }
        $data = array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : (string) ($v ?? ''), $data);
        $url = "https://fcm.googleapis.com/v1/projects/{$sa['project_id']}/messages:send";
        $ok = 0;
        foreach ($tokens as $token) {
            try {
                $res = Http::withToken($access)->timeout((int) config('push.timeout', 5))->post($url, ['message' => [
                    'token' => $token,
                    'data' => $data,
                    'android' => ['priority' => 'HIGH', 'ttl' => max(30, $ttl) . 's'],
                    'apns' => ['headers' => ['apns-priority' => '10'], 'payload' => ['aps' => ['content-available' => 1]]],
                ]]);
            } catch (\Throwable $e) {
                Log::warning('FCM: send failed', ['error' => $e->getMessage()]);

                continue;
            }
            if ($res->ok()) {
                $ok++;
                DB::table('app_push_tokens')->where('token', $token)->update(['failures' => 0, 'last_seen_at' => now()]);
            } elseif ($res->status() === 404 || ($res->status() === 400 && str_contains($res->body(), 'UNREGISTERED'))) {
                DB::table('app_push_tokens')->where('token', $token)->delete();   // app uninstalled / token changed
            } else {
                DB::table('app_push_tokens')->where('token', $token)->increment('failures');
                if ($res->status() === 401) {
                    Cache::forget('fcm_access_token_' . md5($sa['client_email']));
                }
            }
        }

        return $ok;
    }
}
