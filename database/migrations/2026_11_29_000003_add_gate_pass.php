<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - Gate Pass: a member invites a guest in advance; the guest shows a 6-digit code / QR at the gate.
 * Additive only: two new nullable columns on gate_visitors (pass_code, valid_on) and one index.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gate_visitors') && !Schema::hasColumn('gate_visitors', 'pass_code')) {
            Schema::table('gate_visitors', function (Blueprint $t) {
                $t->string('pass_code', 8)->nullable()->after('note');   // 6 digits, only for passes made by the member
                $t->date('valid_on')->nullable()->after('pass_code');   // the day the pass works
                $t->index(['society_id', 'pass_code'], 'idx_visitors_pass');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('gate_visitors') && Schema::hasColumn('gate_visitors', 'pass_code')) {
            Schema::table('gate_visitors', function (Blueprint $t) {
                $t->dropIndex('idx_visitors_pass');
                $t->dropColumn(['pass_code', 'valid_on']);
            });
        }
    }
};
