<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Society Parameters -> "Online Payment Bank": the society bank account (society_banks.id) that the
 * receipts of member app online payments (TrustPe) are posted to. Empty = online receipts are not posted yet.
 * Additive only: one nullable column, no existing data is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('society_parameters') && !Schema::hasColumn('society_parameters', 'online_payment_bank_id')) {
            Schema::table('society_parameters', function (Blueprint $t) {
                $t->integer('online_payment_bank_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('society_parameters') && Schema::hasColumn('society_parameters', 'online_payment_bank_id')) {
            Schema::table('society_parameters', function (Blueprint $t) {
                $t->dropColumn('online_payment_bank_id');
            });
        }
    }
};
