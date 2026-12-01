<?php
/**
 * deploy.sh runs this BEFORE it touches the site: is there a valid APP_KEY in .env (or .env.secrets)?
 * Without one every page would 500 ("Unsupported cipher or incorrect key length") after config:cache,
 * so the deploy stops and the site keeps running on its current code and config.
 *
 *   php .github/scripts/check-env-key.php /home/<user>/htdocs/<domain>/easylogics-laravel
 *
 * Plain PHP with no vendor/ (it runs from the workflow's own checkout). Same rules as app/Support/EnvGuard.php.
 * Never prints a key - only its length. Exit 0 = OK, 1 = broken.
 */

$dir = rtrim($argv[1] ?? getcwd(), '/');

function strip_marks(string $t): string
{
    return preg_replace(['/(\x1b|\^\[)?\[20[01]~/', '/\r/'], '', $t) ?? $t;
}

function file_key(string $path): ?string
{
    if (!is_file($path)) {
        return null;
    }
    foreach (preg_split('/\n/', strip_marks((string) file_get_contents($path))) as $line) {
        if (preg_match('/^\s*(?:export\s+)?APP_KEY\s*=(.*)$/', $line, $m)) {
            $v = trim($m[1]);
            if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) {
                $end = strpos($v, $v[0], 1);
                return $end === false ? trim(substr($v, 1)) : substr($v, 1, $end - 1);
            }
            return trim((string) preg_replace('/\s+#.*$/', '', $v));
        }
    }
    return null;
}

function key_problem(?string $key): ?string
{
    $key = trim((string) $key);
    if ($key === '') {
        return 'empty or missing';
    }
    if (str_starts_with($key, 'base64:')) {
        $raw = base64_decode(substr($key, 7), true);
        if ($raw === false) {
            return 'not valid base64';
        }
        return strlen($raw) === 32 ? null : 'decodes to ' . strlen($raw) . ' bytes, 32 are needed';
    }
    return strlen($key) === 32 ? null : 'must start with "base64:"';
}

$secrets = file_key("$dir/.env.secrets");
$env = file_key("$dir/.env");
// an invalid key in .env.secrets is skipped by EnvGuard, so .env's is used then
$use = ($secrets !== null && key_problem($secrets) === null) ? ['.env.secrets', $secrets] : ['.env', $env];
$problem = key_problem($use[1]);

if ($problem !== null) {
    fwrite(STDERR, "ERROR: APP_KEY in {$use[0]} is {$problem}. Deploy stopped - the site keeps its current code and config.\n");
    fwrite(STDERR, "       Put the ORIGINAL key back in .env (APP_KEY=base64:...). Do NOT run key:generate.\n");
    exit(1);
}
echo "APP_KEY OK ({$use[0]}, length " . strlen(trim($use[1])) . ")\n";
exit(0);
