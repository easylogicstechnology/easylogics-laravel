<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TrustPe account per society (Admin > Payment Gateway): each society's own MID, Secret Key and Salt Key. The two
 * keys are stored encrypted (Crypt / APP_KEY). app_payments.mid remembers which account an order was opened with, so
 * an open order is always checked against that account even after the society's keys are set or changed.
 *
 * Only ADDS what is missing; nothing is dropped or changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('society_payment_gateways')) {
            Schema::create('society_payment_gateways', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('society_id')->unique();
                $t->string('gateway', 20)->default('trustpe');
                $t->string('mid', 64)->unique();
                $t->text('secret_key_enc');
                $t->string('secret_key_last4', 4)->nullable();
                $t->text('salt_key_enc');
                $t->string('salt_key_last4', 4)->nullable();
                $t->string('status', 10)->default('OFF')->index();   // ACTIVE / OFF
                $t->integer('updated_by')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
            });
        }

        if (Schema::hasTable('app_payments') && !Schema::hasColumn('app_payments', 'mid')) {
            Schema::table('app_payments', fn (Blueprint $t) => $t->string('mid', 64)->nullable());
        }
    }

    public function down(): void
    {
    }
};
