<?php

namespace App\Support;

/**
 * Keeps a broken APP_KEY from taking the website down (500 "Unsupported cipher or incorrect key length").
 *
 * Plain PHP on purpose: bootstrap/app.php uses it before Laravel is running. It never prints or logs a key -
 * only its length and a short fingerprint (first 8 hex characters of its sha256) to compare two keys.
 *
 *  - loadSecrets(): loads .env.secrets like before (a value there wins over .env), but drops the web terminal's
 *    paste markers ([200~ ... [201~), skips empty values and an APP_KEY that is not a valid key, and skips a
 *    broken line instead of crashing the whole site.
 *  - keyStatus() / fileKey(): used by `php artisan env:check`.
 */
final class EnvGuard
{
    /** bytes of key each cipher needs (config/app.php: AES-256-CBC) */
    private const KEY_BYTES = ['aes-128-cbc' => 16, 'aes-256-cbc' => 32, 'aes-128-gcm' => 16, 'aes-256-gcm' => 32];

    /** Remove what a paste into the web terminal adds: ESC[200~ / [200~ / ^[[200~ ... [201~, and a stray CR. */
    public static function stripPasteMarks(string $text): string
    {
        return preg_replace(['/(\x1b|\^\[)?\[20[01]~/', '/\r/'], '', $text) ?? $text;
    }

    /**
     * @return array{ok: bool, reason: string, length: int, fingerprint: string}
     */
    public static function keyStatus(?string $key, string $cipher = 'aes-256-cbc'): array
    {
        $key = trim((string) $key);
        $out = ['ok' => false, 'reason' => '', 'length' => strlen($key), 'fingerprint' => $key === '' ? '-' : substr(hash('sha256', $key), 0, 8)];
        $need = self::KEY_BYTES[strtolower($cipher)] ?? null;

        if ($need === null) {
            $out['reason'] = "cipher '{$cipher}' is not supported";
        } elseif ($key === '') {
            $out['reason'] = 'APP_KEY is empty';
        } elseif (str_starts_with($key, 'base64:')) {
            $raw = base64_decode(substr($key, 7), true);
            if ($raw === false) {
                $out['reason'] = 'APP_KEY is not valid base64 (extra characters, a space or a cut-off paste?)';
            } elseif (strlen($raw) !== $need) {
                $out['reason'] = 'APP_KEY decodes to ' . strlen($raw) . " bytes, {$need} are needed";
            } else {
                $out['ok'] = true;
            }
        } elseif (strlen($key) === $need) {
            $out['ok'] = true;
        } else {
            $out['reason'] = 'APP_KEY must start with "base64:" (a Laravel key is 51 characters)';
        }

        return $out;
    }

    /**
     * The APP_KEY line(s) of an env file, read like phpdotenv does (quotes and an inline "# comment" removed).
     *
     * @return array{exists: bool, count: int, value: ?string, paste_marks: bool}
     */
    public static function fileKey(string $path): array
    {
        $out = ['exists' => is_file($path), 'count' => 0, 'value' => null, 'paste_marks' => false];
        if (!$out['exists']) {
            return $out;
        }
        $text = (string) @file_get_contents($path);
        $out['paste_marks'] = self::stripPasteMarks($text) !== str_replace("\r", '', $text);
        foreach (preg_split('/\n/', self::stripPasteMarks($text)) as $line) {
            if (preg_match('/^\s*(?:export\s+)?APP_KEY\s*=(.*)$/', $line, $m)) {
                $out['count']++;
                $out['value'] ??= self::cleanValue($m[1]);   // the first one wins (immutable loading)
            }
        }

        return $out;
    }

    /** "value", 'value', value # comment -> value */
    public static function cleanValue(string $raw): string
    {
        $v = trim($raw);
        if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
            $q = $v[0];
            $end = strpos($v, $q, 1);

            return $end === false ? trim(substr($v, 1)) : substr($v, 1, $end - 1);
        }

        return trim((string) preg_replace('/\s+#.*$/', '', $v));
    }

    /**
     * Load .env.secrets before Laravel reads .env. Same rule as before - a value set here wins - but a bad file
     * can no longer break the site: paste marks are removed, empty values and an invalid APP_KEY are skipped
     * (so the APP_KEY from .env is used), and a line phpdotenv cannot read is skipped instead of throwing.
     *
     * @return string[] names of the variables that were skipped, for env:check
     */
    public static function loadSecrets(string $file): array
    {
        if (!is_file($file) || !class_exists(\Dotenv\Dotenv::class)) {
            return [];
        }
        $text = self::stripPasteMarks((string) @file_get_contents($file));

        try {
            $values = \Dotenv\Dotenv::parse($text);
        } catch (\Throwable) {
            $values = [];
            foreach (preg_split('/\n/', $text) as $line) {
                try {
                    $values += \Dotenv\Dotenv::parse($line);
                } catch (\Throwable) {
                    // a broken line is skipped; env:check reports the file
                }
            }
        }

        $skipped = [];
        $repo = \Dotenv\Repository\RepositoryBuilder::createWithDefaultAdapters()->immutable()->make();
        foreach ($values as $name => $value) {
            $value = $value === null ? '' : trim($value);
            if ($value === '' || ($name === 'APP_KEY' && !self::keyStatus($value)['ok'])) {
                $skipped[] = $name;
                continue;
            }
            $repo->set($name, $value);
        }

        return $skipped;
    }
}
