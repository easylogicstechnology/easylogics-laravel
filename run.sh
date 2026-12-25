#!/bin/bash
# One-time: new database password + new APP_KEY for societynew.in. Run as root on the server. Prints no secret.
trap '' HUP
S=${SITE_DIR:-/home/societynew1/htdocs/societynew.in/easylogics-laravel}
L=/root/rotate.log
if grep -q '^DONE' "$L" 2>/dev/null; then echo "Already done earlier - nothing changed now:"; cat "$L"; exit 0; fi
cat > /root/rotate.php <<'EOF'
<?php
// New APP_KEY + new DB password for one Laravel site. Prints no key and no password.
$dir = rtrim($argv[1], '/'); $bak = rtrim($argv[2], '/'); $env = "$dir/.env";
require "$dir/app/Support/EnvGuard.php";
function stop($m) { echo "STOP: $m\n"; exit(1); }
function val($text, $k) {
    if (preg_match_all('/^' . $k . '=(.*)$/m', $text, $m) !== 1) { stop("$k must be in .env exactly once - nothing changed"); }
    return App\Support\EnvGuard::cleanValue($m[1][0]);
}
function raw($k) { return str_starts_with($k, 'base64:') ? base64_decode(substr($k, 7)) : $k; }
function dec($v, $k) {
    $p = json_decode((string) base64_decode((string) $v), true);
    if (empty($p['iv']) || empty($p['value']) || empty($p['mac'])) { return null; }
    if (hash_equals(hash_hmac('sha256', $p['iv'] . $p['value'], $k), $p['mac']) === false) { return null; }
    $t = openssl_decrypt($p['value'], 'aes-256-cbc', $k, 0, base64_decode($p['iv']));
    return $t === false ? null : $t;
}
function enc($t, $k) {
    $b = random_bytes(16); $iv = base64_encode($b);
    $v = openssl_encrypt($t, 'aes-256-cbc', $k, 0, $b);
    return base64_encode(json_encode(['iv' => $iv, 'value' => $v, 'mac' => hash_hmac('sha256', $iv . $v, $k), 'tag' => ''], JSON_UNESCAPED_SLASHES));
}
$old = file_get_contents($env);
if (is_file("$dir/.env.secrets") && preg_match('/^(APP_KEY|DB_PASSWORD)=/m', file_get_contents("$dir/.env.secrets"))) { stop('.env.secrets also has APP_KEY or DB_PASSWORD - nothing changed'); }
$oldKey = val($old, 'APP_KEY'); $oldPw = val($old, 'DB_PASSWORD');
$dsn = 'mysql:host=' . val($old, 'DB_HOST') . ';port=' . val($old, 'DB_PORT') . ';dbname=' . val($old, 'DB_DATABASE') . ';charset=utf8mb4';
$user = val($old, 'DB_USERNAME'); $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
try { $db = new PDO($dsn, $user, $oldPw, $opt); } catch (Throwable $e) { stop('cannot connect with the password in .env - nothing changed'); }
$newPw = 'Ek7_' . bin2hex(random_bytes(20)); $newKey = 'base64:' . base64_encode(random_bytes(32));
$cols = ['reseller_whatsapp_senders' => ['api_key_enc', 'webhook_secret_enc'], 'society_payment_gateways' => ['secret_key_enc', 'salt_key_enc']];
$rows = []; $jobs = []; $skip = 0;
foreach ($cols as $t => $list) {
    if ($db->query("SHOW TABLES LIKE '$t'")->fetchColumn() === false) { continue; }
    foreach ($db->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[$t][] = $r;
        foreach ($list as $c) {
            if ((string) $r[$c] === '') { continue; }
            $plain = dec($r[$c], raw($oldKey));
            if ($plain === null) { $skip++; continue; }
            $jobs[] = [$t, $c, $r['id'], $plain];
        }
    }
}
if (file_put_contents("$bak/env.old", $old) === false || file_put_contents("$bak/rows.json", json_encode($rows)) === false) { stop('backup failed - nothing changed'); }
$new = preg_replace(['/^APP_KEY=.*$/m', '/^DB_PASSWORD=.*$/m'], ["APP_KEY=$newKey", "DB_PASSWORD=$newPw"], $old);
$changed = false;
try {
    $db->exec("ALTER USER USER() IDENTIFIED BY '$newPw'"); $changed = true;
    new PDO($dsn, $user, $newPw, $opt);
    $db->beginTransaction();
    foreach ($jobs as [$t, $c, $id, $plain]) {
        $e = enc($plain, raw($newKey));
        if (dec($e, raw($newKey)) !== $plain) { throw new Exception('encryption check failed'); }
        $db->prepare("UPDATE $t SET $c = ? WHERE id = ?")->execute([$e, $id]);
    }
    if (file_put_contents($env, $new) !== strlen($new) || file_get_contents($env) !== $new) { throw new Exception('.env could not be written'); }
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    file_put_contents($env, $old);
    if ($changed) { $db->exec('ALTER USER USER() IDENTIFIED BY ' . $db->quote($oldPw)); }
    stop('failed, everything put back: ' . get_class($e) . ' ' . $e->getCode());
}
echo 'DONE: DB password and APP_KEY changed. Re-encrypted values: ' . count($jobs) . ', unreadable (left as they were): ' . $skip . "\n";
EOF
main() {
  cd "$S" || { echo "STOP: site folder not found"; return; }
  rm -f './[api_key_enc,' './[secret_key_enc,'
  B=/root/rotate-backup-$(date +%Y%m%d-%H%M%S); mkdir -m 700 "$B" || return
  A="sudo -u societynew1 php artisan"
  $A down --retry=60
  php /root/rotate.php "$S" "$B" && { $A config:cache || $A config:clear; }
  $A up
  $A env:check
  curl -s -o /dev/null -w 'site: %{http_code}\n' https://societynew.in
  ufw status | grep -E 'Status|3306'
}
main > "$L" 2>&1
rm -f /root/rotate.php
cat "$L"
