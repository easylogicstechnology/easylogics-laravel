<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - advanced visitor management (phase 1): owner approval with timeout, parking, gates, settings.
 * Additive only: new nullable columns on gate_visitors / society_guards and four new tables. No existing data changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gate_visitors')) {
            Schema::table('gate_visitors', function (Blueprint $t) {
                if (!Schema::hasColumn('gate_visitors', 'visit_no')) {
                    $t->string('visit_no', 24)->nullable();                 // readable visit ID (entry + exit share it)
                    $t->integer('gate_id')->nullable();
                    $t->string('company', 40)->nullable();                  // Flipkart, Swiggy, Uber ...
                    $t->string('parking_type', 12)->nullable();             // none | two_wheeler | four_wheeler
                    $t->unsignedBigInteger('parking_slot_id')->nullable();
                    $t->string('parking_status', 12)->nullable();           // reserved | occupied | released | no_slot | refused
                    $t->dateTime('approval_due_at')->nullable();            // owner must answer before this
                    $t->dateTime('reminder_at')->nullable();                // last reminder
                    $t->unsignedTinyInteger('reminders')->default(0);
                    $t->string('decided_via', 12)->nullable();              // app | guard_call | timeout
                    $t->index(['society_id', 'gate_id', 'created_at'], 'idx_visitors_society_gate');
                    $t->index(['status', 'approval_due_at'], 'idx_visitors_status_due');
                }
            });
        }
        if (Schema::hasTable('society_guards') && !Schema::hasColumn('society_guards', 'gate_id')) {
            Schema::table('society_guards', fn (Blueprint $t) => $t->integer('gate_id')->nullable());
        }

        if (!Schema::hasTable('society_gates')) {
            Schema::create('society_gates', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('society_id');
                $t->string('name', 60);
                $t->boolean('active')->default(true);
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id'], 'idx_gates_society');
            });
        }

        if (!Schema::hasTable('parking_slots')) {
            Schema::create('parking_slots', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->string('type', 12);                                     // two_wheeler | four_wheeler
                $t->string('code', 20);                                     // 2W-01, 4W-05
                $t->string('label', 60)->nullable();                        // location, e.g. "Basement B1"
                $t->string('status', 12)->default('available');             // available | reserved | occupied | blocked
                $t->unsignedBigInteger('visitor_id')->nullable();           // current visitor
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->unique(['society_id', 'code'], 'uq_parking_slot_code');
                $t->index(['society_id', 'type', 'status'], 'idx_parking_free');
            });
        }

        if (!Schema::hasTable('parking_allocations')) {
            Schema::create('parking_allocations', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->unsignedBigInteger('slot_id');
                $t->unsignedBigInteger('visitor_id');
                $t->string('type', 12);
                $t->string('vehicle_no', 20)->nullable();
                $t->string('method', 8)->default('auto');                   // auto | manual
                $t->string('status', 10)->default('reserved');              // reserved | occupied | released
                $t->dateTime('reserved_at')->nullable();
                $t->dateTime('occupied_at')->nullable();
                $t->dateTime('released_at')->nullable();
                $t->string('release_reason', 16)->nullable();               // out | denied | cancelled | expired | refused | admin
                $t->unsignedBigInteger('guard_id')->nullable();
                $t->unsignedBigInteger('released_by_guard_id')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'reserved_at'], 'idx_parkalloc_society_date');
                $t->index(['visitor_id'], 'idx_parkalloc_visitor');
                $t->index(['slot_id'], 'idx_parkalloc_slot');
            });
        }

        if (!Schema::hasTable('gate_settings')) {
            Schema::create('gate_settings', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->integer('society_id')->primary();
                $t->unsignedSmallInteger('approval_timeout_min')->default(10);
                $t->unsignedSmallInteger('reminder_min')->default(2);
                $t->boolean('allow_guard_call')->default(false);            // guard may approve after a phone call (admin decides)
                $t->boolean('parking_needs_owner')->default(false);         // owner must also approve parking
                $t->boolean('notify_photo')->default(true);                 // photo inside the push notification (phase 2)
                $t->string('sound', 20)->default('bell');                   // bell | chime | ring (phase 2)
                $t->boolean('ring')->default(true);
                $t->boolean('vibrate')->default(true);
                $t->boolean('insistent')->default(false);                   // ring repeats until opened
                $t->dateTime('updated_at')->nullable();
            });
            // Societies already using the gate keep today's behaviour ("member said yes on call" stays ON);
            // their admin can switch it off in Gate setup. New societies start with it OFF.
            $existing = collect();
            foreach (['society_guards', 'gate_visitors'] as $tbl) {
                if (Schema::hasTable($tbl)) {
                    $existing = $existing->merge(DB::table($tbl)->distinct()->pluck('society_id'));
                }
            }
            foreach ($existing->filter()->unique() as $sid) {
                DB::table('gate_settings')->insertOrIgnore(['society_id' => (int) $sid, 'allow_guard_call' => true, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_settings');
        Schema::dropIfExists('parking_allocations');
        Schema::dropIfExists('parking_slots');
        Schema::dropIfExists('society_gates');
        if (Schema::hasTable('society_guards') && Schema::hasColumn('society_guards', 'gate_id')) {
            Schema::table('society_guards', fn (Blueprint $t) => $t->dropColumn('gate_id'));
        }
        if (Schema::hasTable('gate_visitors') && Schema::hasColumn('gate_visitors', 'visit_no')) {
            Schema::table('gate_visitors', function (Blueprint $t) {
                $t->dropIndex('idx_visitors_society_gate');
                $t->dropIndex('idx_visitors_status_due');
                $t->dropColumn(['visit_no', 'gate_id', 'company', 'parking_type', 'parking_slot_id', 'parking_status',
                    'approval_due_at', 'reminder_at', 'reminders', 'decided_via']);
            });
        }
    }
};
