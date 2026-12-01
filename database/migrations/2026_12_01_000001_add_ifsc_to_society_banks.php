<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Society bank account: IFSC code (Ledger Heads form -> Bank Balances head), shown to members in the app for
 * NEFT / IMPS. Additive only: ONE new nullable column on society_banks - CakePHP never reads it, so the CakePHP
 * app is not affected. Safe to run more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('society_banks') && !Schema::hasColumn('society_banks', 'ifsc_code')) {
            Schema::table('society_banks', function (Blueprint $t) {
                $t->string('ifsc_code', 11)->nullable()->after('account_no');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('society_banks') && Schema::hasColumn('society_banks', 'ifsc_code')) {
            Schema::table('society_banks', function (Blueprint $t) {
                $t->dropColumn('ifsc_code');
            });
        }
    }
};
