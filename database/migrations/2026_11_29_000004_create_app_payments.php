<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ELT Society app - online payments (TrustPe). Additive only: one NEW table. Accounting tables are not touched:
 * a successful online payment is listed for the society, which posts the receipt in its accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_payments')) {
            Schema::create('app_payments', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->integer('member_id');                          // flat (members.id)
                $t->integer('user_id');
                $t->string('gateway', 20)->default('trustpe');
                $t->string('order_id', 40)->unique();               // our order no. sent to TrustPe
                $t->decimal('amount', 12, 2);
                $t->string('status', 20)->default('created');       // created | pending | success | failed
                $t->string('txn_ref_id', 60)->nullable();
                $t->string('utr', 60)->nullable();
                $t->string('rrn', 60)->nullable();
                $t->string('response_code', 20)->nullable();
                $t->string('response_message', 255)->nullable();
                $t->decimal('pay_amount', 12, 2)->nullable();
                $t->dateTime('paid_at')->nullable();
                $t->dateTime('checked_at')->nullable();
                $t->string('note', 255)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'status'], 'idx_app_payments_society');
                $t->index(['member_id', 'created_at'], 'idx_app_payments_member');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_payments');
    }
};
