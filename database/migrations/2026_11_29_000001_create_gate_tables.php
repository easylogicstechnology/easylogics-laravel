<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - security guard logins, visitor gate entries, daily-help / staff list and attendance.
 *
 * Additive only: four NEW tables (each created only when missing) and two new nullable columns on the
 * member-app token table (app_api_tokens, itself new in 2026_11_20). No existing accounting table is read,
 * changed or dropped, so the CakePHP app sharing this database is not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('society_guards')) {
            Schema::create('society_guards', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');                       // = users.id of the Society login
                $t->string('name', 100);
                $t->string('mobile', 20)->nullable();
                $t->string('username', 60)->unique();            // separate from users.username (checked on create)
                $t->string('password', 255);                     // bcrypt
                $t->string('shift', 30)->nullable();             // e.g. Day, Night
                $t->tinyInteger('status')->default(1);           // 1 = active, 0 = disabled
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'status'], 'idx_guards_society');
            });
        }

        if (!Schema::hasTable('gate_visitors')) {
            Schema::create('gate_visitors', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->integer('member_id');                        // flat visited (members.id)
                $t->string('visitor_name', 100);
                $t->string('mobile', 20)->nullable();
                $t->string('purpose', 30)->default('Guest');     // Guest | Delivery | Cab | Service | Other
                $t->string('vehicle_no', 20)->nullable();
                $t->unsignedTinyInteger('people')->default(1);
                $t->string('status', 20)->default('waiting');    // waiting | allowed | denied | inside | out | cancelled
                $t->string('approved_by', 20)->nullable();       // member | guard (member agreed on a call)
                $t->unsignedBigInteger('created_by_guard_id')->nullable();
                $t->integer('decided_by_user_id')->nullable();
                $t->dateTime('decided_at')->nullable();
                $t->dateTime('in_at')->nullable();
                $t->unsignedBigInteger('in_guard_id')->nullable();
                $t->dateTime('out_at')->nullable();
                $t->unsignedBigInteger('out_guard_id')->nullable();
                $t->string('note', 255)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'status'], 'idx_visitors_society_status');
                $t->index(['society_id', 'created_at'], 'idx_visitors_society_date');
                $t->index(['member_id', 'status'], 'idx_visitors_member');
            });
        }

        if (!Schema::hasTable('gate_staff')) {
            Schema::create('gate_staff', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->string('name', 100);
                $t->string('mobile', 20)->nullable();
                $t->string('staff_type', 30)->default('Maid');   // Maid | Cook | Driver | Nanny | Society staff | Other
                $t->integer('member_id')->nullable();            // flat they work for (null = society staff)
                $t->tinyInteger('status')->default(1);
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'status'], 'idx_staff_society');
            });
        }

        if (!Schema::hasTable('gate_attendance')) {
            Schema::create('gate_attendance', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->string('person_type', 10);                   // staff | guard
                $t->unsignedBigInteger('person_id');             // gate_staff.id or society_guards.id
                $t->date('att_date');
                $t->dateTime('in_at');
                $t->dateTime('out_at')->nullable();
                $t->unsignedBigInteger('marked_by_guard_id')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'att_date'], 'idx_att_society_date');
                $t->index(['person_type', 'person_id', 'att_date'], 'idx_att_person');
            });
        }

        if (Schema::hasTable('app_api_tokens')) {
            Schema::table('app_api_tokens', function (Blueprint $t) {
                if (!Schema::hasColumn('app_api_tokens', 'kind')) {
                    $t->string('kind', 10)->nullable()->after('member_id');   // member | admin | guard (null = member)
                }
                if (!Schema::hasColumn('app_api_tokens', 'guard_id')) {
                    $t->unsignedBigInteger('guard_id')->nullable()->after('kind');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_attendance');
        Schema::dropIfExists('gate_staff');
        Schema::dropIfExists('gate_visitors');
        Schema::dropIfExists('society_guards');
        if (Schema::hasTable('app_api_tokens')) {
            Schema::table('app_api_tokens', function (Blueprint $t) {
                foreach (['guard_id', 'kind'] as $c) {
                    if (Schema::hasColumn('app_api_tokens', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
    }
};
