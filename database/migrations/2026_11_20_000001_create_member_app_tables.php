<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Member mobile app (Phase 1): login tokens, society notices and member complaints.
 *
 * Additive only: three NEW tables, each created only when it is missing. No existing table is
 * read, changed or dropped here, so the CakePHP app sharing this database is not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_api_tokens')) {
            Schema::create('app_api_tokens', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('user_id');
                $t->integer('member_id')->nullable();          // flat chosen at login (can be switched per request)
                $t->string('name', 100);                        // device name, e.g. "Rahul's Redmi Note 12"
                $t->char('token_hash', 64)->unique();           // sha256 of the token; the token itself is never stored
                $t->dateTime('last_used_at')->nullable();
                $t->dateTime('expires_at')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index('user_id', 'idx_app_tokens_user');
            });
        }

        if (!Schema::hasTable('app_notices')) {
            Schema::create('app_notices', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');                      // = users.id of the Society login
                $t->string('title', 200);
                $t->text('body');
                $t->string('category', 30)->default('General'); // General | Maintenance | Meeting | Event | Urgent
                $t->boolean('is_pinned')->default(false);
                $t->dateTime('published_at');
                $t->dateTime('expires_at')->nullable();
                $t->integer('created_by')->nullable();
                $t->tinyInteger('status')->default(1);          // 1 = visible, 0 = removed
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'status', 'published_at'], 'idx_app_notices_society');
            });
        }

        if (!Schema::hasTable('app_complaints')) {
            Schema::create('app_complaints', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->integer('member_id');
                $t->integer('user_id');
                $t->string('category', 40);                     // Plumbing | Electrical | Cleaning | Security | Lift | Parking | Other
                $t->string('title', 150);
                $t->text('description');
                $t->string('status', 20)->default('Open');      // Open | In Progress | Resolved | Closed
                $t->text('resolution')->nullable();
                $t->dateTime('resolved_at')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'status'], 'idx_app_complaints_society');
                $t->index('member_id', 'idx_app_complaints_member');
            });
        }
    }

    public function down(): void
    {
        // Only the member-app tables; nothing else.
        Schema::dropIfExists('app_complaints');
        Schema::dropIfExists('app_notices');
        Schema::dropIfExists('app_api_tokens');
    }
};
