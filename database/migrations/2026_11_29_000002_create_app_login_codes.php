<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - login with e-mail + 6-digit code.
 * Additive only: one NEW table (app_login_codes) and one new nullable column society_guards.email.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_login_codes')) {
            Schema::create('app_login_codes', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->string('email', 190);
                $t->char('code_hash', 64);                       // sha256(email|code); the code itself is never stored
                $t->unsignedTinyInteger('attempts')->default(0); // wrong tries (max 5)
                $t->dateTime('expires_at');
                $t->dateTime('used_at')->nullable();
                $t->string('ip', 45)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['email', 'created_at'], 'idx_login_codes_email');
            });
        }

        if (Schema::hasTable('society_guards') && !Schema::hasColumn('society_guards', 'email')) {
            Schema::table('society_guards', function (Blueprint $t) {
                $t->string('email', 190)->nullable()->after('mobile');
                $t->index('email', 'idx_guards_email');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_login_codes');
        if (Schema::hasTable('society_guards') && Schema::hasColumn('society_guards', 'email')) {
            Schema::table('society_guards', function (Blueprint $t) {
                $t->dropIndex('idx_guards_email');
                $t->dropColumn('email');
            });
        }
    }
};
