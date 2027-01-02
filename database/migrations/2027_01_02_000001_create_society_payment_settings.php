<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Society Parameters -> "Member App Payment Options": which way members of THIS society can pay from the app.
 *  - trustpe_enabled: TrustPe online payment (it also needs the society's own TrustPe account ACTIVE in
 *    Admin > Payment Gateway, exactly as before). Default 1, so a society without a row works as before.
 *  - upi_enabled + upi_id / upi_payee_name / upi_qr_path / upi_instructions: Direct UPI to the society's own
 *    UPI ID, no gateway; the member submits the UTR and the society verifies the bank credit.
 *
 * A NEW table (society_parameters is shared with the old CakePHP site, so no column is added there).
 * Only ADDS what is missing; nothing is dropped or changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('society_payment_settings')) {
            Schema::create('society_payment_settings', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->increments('id');
                $t->integer('society_id')->unique();
                $t->unsignedTinyInteger('trustpe_enabled')->default(1);
                $t->unsignedTinyInteger('upi_enabled')->default(0);
                $t->string('upi_id', 100)->nullable();
                $t->string('upi_payee_name', 100)->nullable();
                $t->string('upi_qr_path', 255)->nullable();
                $t->text('upi_instructions')->nullable();
                $t->integer('updated_by')->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
            });
        }
    }

    /** Never drops: the table holds each society's payment settings. */
    public function down(): void
    {
    }
};
