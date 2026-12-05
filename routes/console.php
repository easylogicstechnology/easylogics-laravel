<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Developer-only admin password reset, run on the server over SSH:
 *     php artisan admin:password admin
 * The password is typed at a hidden prompt (never in code, git, or shell history) and saved with the
 * same CakePHP sha1+salt hash the login uses. There is no web page that changes the admin password,
 * so only someone with server access can change it.
 */
Artisan::command('admin:password {username=admin}', function (string $username) {
    $user = \App\Models\User::where('username', $username)->first();

    if (!$user) {
        $this->error("No user with username '{$username}'.");
        $admins = \App\Models\User::where('role', 'Admin')->pluck('username')->all();
        $this->line($admins ? 'Admin usernames in this database: ' . implode(', ', $admins) : 'This database has no user with role Admin.');
        return 1;
    }

    $this->info("Found user #{$user->id} '{$user->username}', role '{$user->role}', status '" . ($user->status ?? '-') . "'.");
    if ($user->role !== 'Admin') {
        $this->warn("Role is not 'Admin', so this login will not open the admin panel.");
    }

    $password = (string) $this->secret('New password (hidden)');
    if (strlen($password) < 8) {
        $this->error('Use at least 8 characters. Nothing was changed.');
        return 1;
    }
    if ($password !== (string) $this->secret('Type it again')) {
        $this->error('The two passwords do not match. Nothing was changed.');
        return 1;
    }

    \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)
        ->update(['password' => (new \App\Hashing\LegacyCakeHasher())->make($password)]);

    $this->info("Password updated for '{$user->username}'. Log in at the site with this username and the new password.");
    return 0;
})->purpose('Developer-only: reset a login password from the server (default user: admin)');

/*
 * Set up the e-mail that sends the Forgot password codes, on the server:
 *     php artisan mail:setup
 * Asks only for the Gmail App Password (hidden), writes the gitignored .env.secrets (kept by every deploy), sends a
 * test mail, rebuilds the config cache, and can save the e-mail on the admin login. Nothing is printed of the password.
 */
Artisan::command('mail:setup {email=akhileshchoudhary843@gmail.com} {--admin=admin : username whose login gets this e-mail}', function (string $email) {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Not a valid e-mail address.');
        return 1;
    }
    $this->info("Sender e-mail: {$email} (Gmail, smtp.gmail.com:465)");
    $this->line('Gmail App Password: myaccount.google.com > Security > 2-Step Verification ON > App passwords > Create.');
    // the web terminal wraps a paste in [200~ ... [201~ - drop that, and the spaces Google shows in the password
    $pass = preg_replace(['/\e?\[20[01]~/', '/\s+/'], '', (string) $this->secret('Paste or type the 16-letter App Password (hidden)'));
    if (strlen($pass) !== 16) {
        $this->error('An App Password has exactly 16 letters (got ' . strlen($pass) . '). Nothing was changed.');
        return 1;
    }

    $settings = [
        'MAIL_MAILER' => 'smtp', 'MAIL_SCHEME' => 'smtps', 'MAIL_HOST' => 'smtp.gmail.com', 'MAIL_PORT' => '465',
        'MAIL_USERNAME' => $email, 'MAIL_PASSWORD' => $pass, 'MAIL_FROM_ADDRESS' => $email, 'MAIL_FROM_NAME' => '"Easy Logics"',
        'SESSION_PATH' => '/',
    ];

    // 1. try the settings first: a test mail with exactly these values
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.scheme' => 'smtps', 'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.port' => 465,
        'mail.mailers.smtp.username' => $email, 'mail.mailers.smtp.password' => $pass,
        'mail.from.address' => $email, 'mail.from.name' => 'Easy Logics',
    ]);
    app('mail.manager')->forgetMailers();
    try {
        \Illuminate\Support\Facades\Mail::mailer('smtp')->raw(
            "Easy Logics: e-mail for password reset codes is working.\n\nSent by php artisan mail:setup on " . gethostname() . '.',
            fn ($m) => $m->to($email)->subject('Easy Logics test mail')
        );
    } catch (\Throwable $e) {
        $this->error('Gmail did not accept the mail: ' . mb_substr($e->getMessage(), 0, 300));
        $this->line('Usually: wrong App Password, or 2-Step Verification is off. Nothing was changed.');
        return 1;
    }
    $this->info("Test mail sent to {$email} - check the inbox (and Spam).");

    // 2. write .env.secrets, keeping any other key already in it
    $file = base_path('.env.secrets');
    $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
    $lines = array_values(array_filter($lines, fn ($l) => !preg_match('/^\s*(' . implode('|', array_keys($settings)) . ')\s*=/', $l)));
    foreach ($settings as $k => $v) {
        $lines[] = "{$k}={$v}";
    }
    file_put_contents($file, implode(PHP_EOL, $lines) . PHP_EOL);
    @chmod($file, 0640);
    @chown($file, fileowner(base_path()));
    @chgrp($file, filegroup(base_path()));
    $this->info('Saved .env.secrets (not in git, kept by every deploy).');

    // 3. rebuild the cached config in a fresh process so the website reads the new file
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(base_path('artisan')) . ' config:cache 2>&1', $out, $code);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(base_path('artisan')) . ' config:show mail.default 2>&1', $show);
    $this->line(trim(implode(' ', $show)));
    if ($code !== 0) {
        $this->warn('config:cache said: ' . implode(' ', $out));
    }

    // 4. the admin login's e-mail (Forgot password sends the code only to an e-mail saved on the login)
    $admin = \App\Models\User::where('username', (string) $this->option('admin'))->first();
    if ($admin) {
        $current = (string) \Illuminate\Support\Facades\DB::table('users')->where('id', $admin->id)->value('email');
        if (strtolower(trim($current)) === $email) {
            $this->info("Login '{$admin->username}' already has {$email} saved.");
        } elseif ($this->confirm("Save {$email} on login '{$admin->username}' (now: " . ($current ?: 'empty') . ')?', true)) {
            \Illuminate\Support\Facades\DB::table('users')->where('id', $admin->id)->update(['email' => $email]);
            $this->info("Saved. Forgot password for '{$admin->username}' now sends the code to {$email}.");
        }
    }
    $this->info('Done. Try Forgot password on the website now.');
    return 0;
})->purpose('Set up Gmail for Forgot password codes (writes .env.secrets, sends a test mail)');

/*
 * Is the APP_KEY good? (A broken key = every website page 500 "Unsupported cipher or incorrect key length".)
 *     php artisan env:check            report .env, .env.secrets and the key the site really uses (cached config)
 *     php artisan env:check --files    only the two files (deploy.sh, before it rebuilds the cache)
 *     php artisan env:check --repair   if the site's key is broken but the files are fine: rebuild the config cache
 * Run it as the site user:  sudo -u societynew1 php artisan env:check
 * Never prints a key, only its length and a fingerprint. Never makes a new key: a new APP_KEY would make the
 * saved encrypted settings (WhatsApp API keys) unreadable - the ORIGINAL key must be put back instead.
 * Exit code 0 = OK, 1 = broken.
 */
Artisan::command('env:check {--files : check only .env and .env.secrets} {--repair : rebuild the config cache when only the cache is broken}', function () {
    $cipher = (string) (config('app.cipher') ?: 'AES-256-CBC');
    $show = function (string $label, array $s) {
        $line = sprintf('%-22s %s  length=%d  fingerprint=%s', $label, $s['ok'] ? 'OK    ' : 'BROKEN', $s['length'], $s['fingerprint']);
        $s['ok'] ? $this->info($line) : $this->error($line . '  - ' . $s['reason']);
    };

    // 1. the files (an invalid APP_KEY in .env.secrets is skipped by EnvGuard, so .env's is used then)
    $secrets = \App\Support\EnvGuard::fileKey(base_path('.env.secrets'));
    $env = \App\Support\EnvGuard::fileKey(base_path('.env'));
    $effective = null;
    foreach (['.env.secrets' => $secrets, '.env' => $env] as $name => $f) {
        if (!$f['exists']) {
            $this->line(sprintf('%-22s (no file)', $name));
            continue;
        }
        if ($f['paste_marks']) {
            $this->warn("{$name}: contains terminal paste marks ([200~) - they are ignored, but please remove them.");
        }
        if ($f['count'] > 1) {
            $this->warn("{$name}: APP_KEY is written {$f['count']} times - the first one is used. Keep only one line.");
        }
        if ($f['count'] === 0) {
            $this->line(sprintf('%-22s (no APP_KEY line)', $name));
            continue;
        }
        $s = \App\Support\EnvGuard::keyStatus($f['value'], $cipher);
        $show($name, $s);
        if ($effective === null && ($s['ok'] || $name === '.env')) {
            $effective = $s;
        }
    }
    if ($effective === null || !$effective['ok']) {
        $this->error('No valid APP_KEY in .env / .env.secrets. Put the ORIGINAL key back in .env (one line: APP_KEY=base64:...).');
        $this->error('Do NOT run key:generate - a new key makes the saved encrypted settings unreadable.');
        \Illuminate\Support\Facades\Log::error('env:check: no valid APP_KEY in .env / .env.secrets');

        return 1;
    }
    if ($this->option('files')) {
        return 0;
    }

    // 2. the key the website really uses (from bootstrap/cache/config.php when the config is cached)
    $cachedFile = app()->getCachedConfigPath();
    $cached = is_file($cachedFile);
    $running = \App\Support\EnvGuard::keyStatus((string) config('app.key'), $cipher);
    $show($cached ? 'site (cached config)' : 'site (no cache)', $running);

    if ($running['ok']) {
        if ($running['fingerprint'] !== $effective['fingerprint']) {
            $this->warn('The site uses a different key than the files. If the key in .env was changed on purpose, run: php artisan config:cache');
        }
        $this->info('OK - the website key is fine.');

        return 0;
    }

    if (!$this->option('repair')) {
        $this->error('The website key is broken but the files are fine. Fix: php artisan env:check --repair  (or: php artisan config:cache)');

        return 1;
    }

    // 3. repair: rebuild the cache in a fresh process, so it reads the files again
    $php = escapeshellarg(PHP_BINARY);
    $artisan = escapeshellarg(base_path('artisan'));
    exec("$php $artisan config:clear 2>&1", $o1, $c1);
    exec("$php $artisan config:cache 2>&1", $o2, $c2);
    $fresh = is_file($cachedFile) ? (require $cachedFile) : null;
    $after = \App\Support\EnvGuard::keyStatus(is_array($fresh) ? (string) ($fresh['app']['key'] ?? '') : '', $cipher);
    if ($c2 !== 0 || !$after['ok']) {
        // a broken cache is worse than none: without it the site reads .env directly
        exec("$php $artisan config:clear 2>&1");
        $this->error('Rebuilding the config cache did not give a good key - cache removed, the site now reads .env directly.');
        \Illuminate\Support\Facades\Log::error('env:check --repair: config:cache did not give a valid key; config cache cleared');

        return 1;
    }
    $show('site (rebuilt cache)', $after);
    $this->info('Repaired - the config cache was rebuilt from .env / .env.secrets.');
    \Illuminate\Support\Facades\Log::warning('env:check --repair: the cached APP_KEY was broken; config cache rebuilt (fingerprint ' . $after['fingerprint'] . ')');

    return 0;
})->purpose('Check the APP_KEY in .env, .env.secrets and the cached config (--repair rebuilds a broken cache)');

/*
 * Settle online (TrustPe) payments that are still open:
 *  - "pending" (member went to TrustPe but we have no final answer, e.g. they closed the browser): ask TrustPe's
 *    status API by order id. A verified success becomes "success"; a verified "not paid" becomes "failed" only
 *    after PaymentController::FINAL_AFTER_MINUTES (the member may still be paying).
 *  - "created" for a day (the pay page was never opened, so no money can have been taken): "expired".
 * Never writes the accounting tables. Runs every 10 minutes from the scheduler (needs the site user's cron line
 * `* * * * * cd <site> && php artisan schedule:run`), or by hand:  php artisan payments:reconcile
 */
Artisan::command('payments:reconcile {--days=3 : only payments from the last N days}', function () {
    if (!\Illuminate\Support\Facades\Schema::hasTable('app_payments')) {
        $this->line('No app_payments table - nothing to do.');

        return 0;
    }
    // receipts of successful payments not posted yet (e.g. Online Payment Bank was set later) - last 30 days
    if (\Illuminate\Support\Facades\Schema::hasTable('member_payments')) {
        $posted = 0;
        foreach (\App\Models\AppPayment::where('status', 'success')->where('paid_at', '>=', now()->subDays(30))->orderBy('id')->limit(500)->get() as $paid) {
            $r = \App\Services\Payments\OnlineReceipt::postSafely($paid);
            if ($r['new']) {
                $posted++;
                $this->line(sprintf('%s  Rs.%s  -> receipt %s', $paid->order_id, number_format((float) $paid->pay_amount, 2), $r['receipt_id']));
            }
        }
        if ($posted) {
            $this->info("posted $posted receipt(s)");
            \Illuminate\Support\Facades\Log::info("payments:reconcile posted $posted receipt(s)");
        }
    }

    if (!\App\Services\Payments\TrustPeGateway::ready()) {
        $this->line('TrustPe is switched off - nothing to do.');

        return 0;
    }

    $expired = \App\Models\AppPayment::where('status', 'created')->where('created_at', '<', now()->subDay())
        ->update(['status' => 'expired', 'note' => 'Pay page never opened', 'updated_at' => now()]);

    $open = \App\Models\AppPayment::where(fn ($q) => $q->where('status', 'pending')
            // a "failed" that TrustPe only reported as pending at the bank (saved so before 05-12-2026)
            ->orWhere(fn ($f) => $f->where('status', 'failed')->where(fn ($m) => $m->where('response_message', 'like', '%pending%')
                ->orWhere('response_message', 'like', '%processing%')->orWhere('response_message', 'like', '%progress%'))))
        ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
        ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(5)))
        ->orderBy('id')->limit(200)->get();

    $count = ['success' => 0, 'failed' => 0, 'pending' => 0];
    $ctl = app(\App\Http\Controllers\Api\V1\PaymentController::class);
    foreach ($open as $p) {
        $new = $ctl->reconcile($p);
        $count[$new] = ($count[$new] ?? 0) + 1;
        $this->line(sprintf('%s  Rs.%s  -> %s', $p->order_id, number_format((float) $p->amount, 2), $new));
    }

    $summary = sprintf('checked %d: %d success, %d failed, %d still pending; %d expired (never opened)',
        $open->count(), $count['success'], $count['failed'], $count['pending'], $expired);
    $this->info($summary);
    if ($open->count() || $expired) {
        \Illuminate\Support\Facades\Log::info('payments:reconcile ' . $summary);
    }

    return 0;
})->purpose('Settle open TrustPe payments with the status API (pending -> success / failed, old unopened -> expired) and post missing receipts');

\Illuminate\Support\Facades\Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping();

/*
 * Visitor photo retention (society-wise, gate_photo_settings; defaults 30 days approved / 7 days rejected).
 * Deletes the photo FILES that are older than the limit and marks the row "deleted" - the visitor entry,
 * its approval and IN/OUT history are kept. Photos of visitors still waiting for approval are never deleted.
 * Runs daily from the scheduler, or by hand:   php artisan visitors:photos-cleanup --dry-run
 */
Artisan::command('visitors:photos-cleanup {--dry-run : only count, delete nothing} {--society= : only this society id}', function () {
    if (!\App\Services\Gate\VisitorPhoto::enabled()) {
        $this->line('Visitor photos are not set up (migration 2026_12_02_000001 not run) - nothing to do.');
        return 0;
    }
    $dry = (bool) $this->option('dry-run');
    $done = \App\Services\Gate\VisitorPhoto::cleanup($dry, $this->option('society') ? (int) $this->option('society') : null);
    $this->info(($dry ? '[dry run] would delete' : 'Deleted') . " {$done['approved']} approved and {$done['rejected']} rejected visitor photo(s).");
    if (!$dry && ($done['approved'] + $done['rejected']) > 0) {
        \Illuminate\Support\Facades\Log::info('visitors:photos-cleanup', $done);
    }
    return 0;
})->purpose('Delete visitor photos older than the society retention (approved 30 days / rejected 7 days by default)');

\Illuminate\Support\Facades\Schedule::command('visitors:photos-cleanup')->dailyAt('02:30')->timezone('Asia/Kolkata')->withoutOverlapping();

/*
 * Owner approval deadline (society-wise gate_settings; default reminder every 2 min, timeout 10 min).
 * - no answer after the reminder interval -> reminder counted (push reminder in phase 2)
 * - no answer by approval_due_at          -> status "expired": no entry, parking reservation released
 * The first state change wins (UPDATE ... WHERE status = 'waiting'), so it never overrides an owner's answer.
 */
Artisan::command('visitors:approval-timeout', function () {
    if (!\App\Models\GateVisitor::hasVms()) {
        return 0;
    }
    $expired = 0;
    $reminded = 0;
    \App\Models\GateVisitor::where('status', 'waiting')->whereNotNull('approval_due_at')->where('approval_due_at', '<=', now())
        ->orderBy('id')->chunkById(200, function ($rows) use (&$expired) {
            foreach ($rows as $v) {
                $n = \App\Models\GateVisitor::where('id', $v->id)->where('status', 'waiting')
                    ->update(['status' => 'expired', 'decided_via' => 'timeout', 'decided_at' => now()]);
                if ($n === 1) {
                    \App\Services\Gate\Parking::release($v->fresh(), 'expired');
                    \App\Services\Gate\VisitorAlerts::guardAnswer($v);   // red "no answer" on the guard's phone
                    \App\Services\Gate\VisitorAlerts::ownerCancel($v);   // stop the ring
                    $expired++;
                }
            }
        });
    $settings = [];
    \App\Models\GateVisitor::where('status', 'waiting')->whereNotNull('approval_due_at')->where('approval_due_at', '>', now())
        ->orderBy('id')->chunkById(200, function ($rows) use (&$reminded, &$settings) {
            foreach ($rows as $v) {
                $s = $settings[$v->society_id] ??= \App\Services\Gate\GateSettings::for((int) $v->society_id);
                $last = $v->reminder_at ?? $v->created_at;
                if ($last && $last->lte(now()->subMinutes($s['reminder_min']))) {
                    $v->forceFill(['reminder_at' => now(), 'reminders' => (int) $v->reminders + 1])->save();
                    \App\Services\Gate\VisitorAlerts::ownerRing($v, true);   // ring again
                    $reminded++;
                }
            }
        });
    $this->info("Expired $expired, reminded $reminded visitor approval(s).");

    return 0;
})->purpose('Visitor approvals: send reminders and expire requests the owner did not answer in time');

\Illuminate\Support\Facades\Schedule::command('visitors:approval-timeout')->everyMinute()->withoutOverlapping();
