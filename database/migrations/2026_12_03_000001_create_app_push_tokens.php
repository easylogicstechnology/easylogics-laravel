<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone push tokens (Firebase Cloud Messaging) for the member and guard apps.
 * One row per phone: the visitor ring goes to the phones of the visitor's flat, the guard's green / red answer to the society's guards.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_push_tokens')) {
            Schema::create('app_push_tokens', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->string('token', 255)->unique();
                $t->string('platform', 12)->default('android');   // android | ios
                $t->string('role', 10);                            // member | guard
                $t->integer('society_id');
                $t->integer('member_id')->nullable();               // members.id (flat) for role member
                $t->integer('guard_id')->nullable();                // society_guards.id for role guard
                $t->unsignedBigInteger('user_id')->nullable();
                $t->dateTime('last_seen_at')->nullable();
                $t->unsignedSmallInteger('failures')->default(0);
                $t->timestamps();
                $t->index(['role', 'member_id'], 'idx_push_member');
                $t->index(['role', 'society_id'], 'idx_push_society');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_push_tokens');
    }
};
