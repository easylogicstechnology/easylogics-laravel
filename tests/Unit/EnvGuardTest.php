<?php

namespace Tests\Unit;

use App\Support\EnvGuard;
use PHPUnit\Framework\TestCase;

/**
 * APP_KEY safety (the 500 "Unsupported cipher or incorrect key length"): key check, reading env files,
 * .env.secrets loading, and the deploy's own check script. Plain PHP - no database, no Laravel app.
 */
class EnvGuardTest extends TestCase
{
    private string $dir;

    private string $goodKey;

    private string $otherKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/envguard-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->goodKey = 'base64:' . base64_encode(random_bytes(32));
        $this->otherKey = 'base64:' . base64_encode(random_bytes(32));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,.}*', GLOB_BRACE) as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
        @rmdir($this->dir);
        foreach (['ENVGUARD_T1', 'ENVGUARD_T2', 'ENVGUARD_EMPTY', 'APP_KEY'] as $k) {
            unset($_ENV[$k], $_SERVER[$k]);
        }
        parent::tearDown();
    }

    private function put(string $name, string $text): string
    {
        file_put_contents($this->dir . '/' . $name, $text);

        return $this->dir . '/' . $name;
    }

    public function test_a_real_laravel_key_is_ok_and_broken_ones_are_explained(): void
    {
        $this->assertTrue(EnvGuard::keyStatus($this->goodKey)['ok']);
        $this->assertSame(51, EnvGuard::keyStatus($this->goodKey)['length']);
        $this->assertTrue(EnvGuard::keyStatus(str_repeat('a', 32))['ok']);                         // raw 32-byte key

        $this->assertStringContainsString('empty', EnvGuard::keyStatus('')['reason']);
        $this->assertStringContainsString('empty', EnvGuard::keyStatus(null)['reason']);
        $this->assertFalse(EnvGuard::keyStatus(substr($this->goodKey, 0, 40))['ok']);              // cut-off paste
        $this->assertFalse(EnvGuard::keyStatus($this->goodKey . 'x')['ok']);                       // extra character
        $this->assertFalse(EnvGuard::keyStatus('base64:' . base64_encode(random_bytes(16)))['ok']); // 16 bytes for AES-256
        $this->assertTrue(EnvGuard::keyStatus('base64:' . base64_encode(random_bytes(16)), 'AES-128-CBC')['ok']);
        $this->assertFalse(EnvGuard::keyStatus('my-secret-key')['ok']);
        $this->assertFalse(EnvGuard::keyStatus($this->goodKey, 'des')['ok']);
    }

    public function test_the_key_itself_is_never_in_the_status(): void
    {
        $s = EnvGuard::keyStatus($this->goodKey);
        $this->assertStringNotContainsString(substr($this->goodKey, 7, 20), json_encode($s));
        $this->assertSame(8, strlen($s['fingerprint']));
        $this->assertNotSame($s['fingerprint'], EnvGuard::keyStatus($this->otherKey)['fingerprint']);
    }

    public function test_env_file_key_is_read_like_dotenv_with_quotes_comments_and_paste_marks(): void
    {
        $f = $this->put('.env', "APP_NAME=x\nAPP_KEY=\"{$this->goodKey}\" # live key\r\nAPP_DEBUG=false\n");
        $k = EnvGuard::fileKey($f);
        $this->assertSame([true, 1, $this->goodKey, false], [$k['exists'], $k['count'], $k['value'], $k['paste_marks']]);

        $f = $this->put('.env', "\e[200~APP_KEY={$this->goodKey}\e[201~\n");
        $k = EnvGuard::fileKey($f);
        $this->assertSame($this->goodKey, $k['value']);
        $this->assertTrue($k['paste_marks']);
        $this->assertTrue(EnvGuard::keyStatus($k['value'])['ok']);

        $f = $this->put('.env', "APP_KEY={$this->goodKey}\nAPP_KEY={$this->otherKey}\n");
        $this->assertSame([2, $this->goodKey], [EnvGuard::fileKey($f)['count'], EnvGuard::fileKey($f)['value']]);

        $this->assertFalse(EnvGuard::fileKey($this->dir . '/missing')['exists']);
        $this->assertSame(0, EnvGuard::fileKey($this->put('.env', "APP_NAME=x\n"))['count']);
    }

    public function test_secrets_load_skips_a_broken_key_empty_values_and_paste_marks(): void
    {
        if (!class_exists(\Dotenv\Dotenv::class)) {
            $this->markTestSkipped('phpdotenv not installed');
        }
        $f = $this->put('.env.secrets', "[200~ENVGUARD_T1=hello\nAPP_KEY=base64:broken==\nENVGUARD_EMPTY=\nENVGUARD_T2=\"two words\"[201~\n");
        $skipped = EnvGuard::loadSecrets($f);

        $this->assertSame('hello', $_ENV['ENVGUARD_T1'] ?? null);
        $this->assertSame('two words', $_ENV['ENVGUARD_T2'] ?? null);
        $this->assertArrayNotHasKey('APP_KEY', $_ENV, 'a broken APP_KEY must not override the one in .env');
        $this->assertArrayNotHasKey('ENVGUARD_EMPTY', $_ENV);
        $this->assertEqualsCanonicalizing(['APP_KEY', 'ENVGUARD_EMPTY'], $skipped);
    }

    public function test_secrets_load_survives_a_line_dotenv_cannot_read_and_does_not_overwrite(): void
    {
        if (!class_exists(\Dotenv\Dotenv::class)) {
            $this->markTestSkipped('phpdotenv not installed');
        }
        $_ENV['ENVGUARD_T2'] = $_SERVER['ENVGUARD_T2'] = 'already set';
        $f = $this->put('.env.secrets', "ENVGUARD_T1=ok\nTHIS IS NOT A SETTING \"\nENVGUARD_T2=new\nAPP_KEY={$this->goodKey}\n");
        EnvGuard::loadSecrets($f);

        $this->assertSame('ok', $_ENV['ENVGUARD_T1'] ?? null);
        $this->assertSame('already set', $_ENV['ENVGUARD_T2'], 'immutable: a value already set wins');
        $this->assertSame($this->goodKey, $_ENV['APP_KEY'] ?? null, 'a valid key in .env.secrets still wins');
        $this->assertSame([], EnvGuard::loadSecrets($this->dir . '/no-such-file'));
    }

    /** .github/scripts/check-env-key.php - what deploy.sh runs before it changes anything */
    private function deployCheck(): array
    {
        $script = dirname(__DIR__, 2) . '/.github/scripts/check-env-key.php';
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($this->dir) . ' 2>&1', $out, $code);

        return [$code, implode("\n", $out)];
    }

    public function test_deploy_check_passes_a_good_key_and_stops_on_a_broken_one(): void
    {
        $this->put('.env', "APP_KEY={$this->goodKey}\n");
        [$code, $out] = $this->deployCheck();
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString(substr($this->goodKey, 7), $out);

        $this->put('.env.secrets', "APP_KEY=\n");                                 // empty in secrets -> .env is used
        $this->assertSame(0, $this->deployCheck()[0]);

        $this->put('.env', "APP_KEY=\n");
        [$code, $out] = $this->deployCheck();
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Deploy stopped', $out);

        $this->put('.env', "APP_KEY=" . substr($this->goodKey, 0, 30) . "\n");    // cut-off paste
        $this->assertSame(1, $this->deployCheck()[0]);

        $this->put('.env.secrets', "APP_KEY={$this->goodKey}\n");                 // a good key in secrets is used
        $this->assertSame(0, $this->deployCheck()[0]);

        unlink($this->dir . '/.env.secrets');
        unlink($this->dir . '/.env');
        $this->assertSame(1, $this->deployCheck()[0]);                            // no .env at all
    }
}
