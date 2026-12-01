<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - live photo of a visitor taken by the security guard at the gate.
 * Additive only: three new nullable columns on gate_visitors. The picture itself is a file in
 * storage/app/private/visitor-photos/{society_id}/... (never under public/, so it cannot be opened by URL);
 * the app and the society website show it only through login-checked, society-scoped routes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gate_visitors') && !Schema::hasColumn('gate_visitors', 'photo_path')) {
            Schema::table('gate_visitors', function (Blueprint $t) {
                $t->string('photo_path', 255)->nullable()->after('note');             // relative path on the private disk
                $t->dateTime('photo_at')->nullable()->after('photo_path');            // when it was taken / saved
                $t->unsignedBigInteger('photo_guard_id')->nullable()->after('photo_at'); // guard who took it
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('gate_visitors') && Schema::hasColumn('gate_visitors', 'photo_path')) {
            Schema::table('gate_visitors', function (Blueprint $t) {
                $t->dropColumn(['photo_path', 'photo_at', 'photo_guard_id']);
            });
        }
    }
};
