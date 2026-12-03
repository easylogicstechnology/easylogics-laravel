<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT APP rights: Super Admin -> Reseller (maximum) -> Society.
 *
 * Additive only - no existing table is changed and no data is inserted. A missing row means the right is ON,
 * so after this migration every reseller and society keeps exactly what it has today (all 16 rights ON) until
 * the Super Admin switches something off.
 *
 *  reseller_app_rights   one row per (reseller login users.id, feature) - the reseller's maximum
 *  society_app_rights    one row per (society id, feature) - can only narrow the reseller's maximum
 *  app_rights_audit_logs insert-only history of every rights change (who, reseller, society, old, new, when)
 *  app_activity_logs     app logins / logouts / blocked attempts / revoked sessions
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('reseller_app_rights')) {
            Schema::create('reseller_app_rights', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->integer('reseller_user_id');                    // users.id of the Reseller login (= reseller_societies.reseller_id)
                $t->string('feature_key', 40);
                $t->boolean('enabled')->default(true);
                $t->integer('updated_by')->nullable();              // users.id
                $t->timestamps();
                $t->unique(['reseller_user_id', 'feature_key'], 'uq_reseller_feature');
            });
        }

        if (!Schema::hasTable('society_app_rights')) {
            Schema::create('society_app_rights', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->integer('society_id');                          // societies.id (= the Society login users.id)
                $t->string('feature_key', 40);
                $t->boolean('enabled')->default(true);
                $t->integer('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['society_id', 'feature_key'], 'uq_society_feature');
            });
        }

        if (!Schema::hasTable('app_rights_audit_logs')) {
            Schema::create('app_rights_audit_logs', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->integer('actor_user_id')->nullable();
                $t->string('actor_role', 20)->nullable();
                $t->string('actor_name', 100)->nullable();
                $t->string('scope', 10);                            // reseller | society
                $t->integer('reseller_user_id')->nullable();
                $t->integer('society_id')->nullable();
                $t->string('feature_key', 40);
                $t->boolean('old_value');
                $t->boolean('new_value');
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->dateTime('created_at');
                $t->index(['reseller_user_id', 'created_at'], 'idx_rights_audit_reseller');
                $t->index(['society_id', 'created_at'], 'idx_rights_audit_society');
            });
        }

        if (!Schema::hasTable('app_activity_logs')) {
            Schema::create('app_activity_logs', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->string('action', 20);                           // login | logout | blocked | revoked
                $t->string('token_kind', 10)->nullable();           // member | admin | guard
                $t->integer('user_id')->nullable();
                $t->integer('guard_id')->nullable();
                $t->integer('society_id')->nullable();
                $t->integer('reseller_user_id')->nullable();
                $t->string('detail', 255)->nullable();
                $t->string('device', 100)->nullable();
                $t->string('ip', 45)->nullable();
                $t->integer('actor_user_id')->nullable();           // who revoked (Super Admin)
                $t->dateTime('created_at');
                $t->index(['society_id', 'created_at'], 'idx_app_act_society');
                $t->index(['action', 'created_at'], 'idx_app_act_action');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_activity_logs');
        Schema::dropIfExists('app_rights_audit_logs');
        Schema::dropIfExists('society_app_rights');
        Schema::dropIfExists('reseller_app_rights');
    }
};
