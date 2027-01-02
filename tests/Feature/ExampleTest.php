<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The public home page opens. Runs on the in-memory SQLite test database of phpunit.xml: SwitchDatabaseConnection
 * (which points every web request at MySQL) is left out, the "at a glance" counters are given from the cache, and the
 * two tables the page reads (site_founder, site_partners) are made empty.
 */
class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Not on the in-memory SQLite test database - refusing to run.');
        }
        $this->withoutMiddleware(\App\Http\Middleware\SwitchDatabaseConnection::class);
        Cache::put('home_glance_stats', ['societies' => 1, 'members' => 1, 'bills' => 1, 'resellers' => 1, 'buildings' => 1, 'wings' => 1], 60);
        foreach (['site_founder' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('display_status')->default(1)],
            'site_partners' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('display_status')->default(1), $t->integer('sort_order')->default(0)]] as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }

        $this->get('/')->assertStatus(200);
    }
}
