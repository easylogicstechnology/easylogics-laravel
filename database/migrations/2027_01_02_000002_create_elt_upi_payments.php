<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Direct UPI payments from the member app (no payment gateway):
 *  - elt_upi_payments: one row per "Pay Now" by UPI. The member pays the society's own UPI ID and submits the UTR;
 *    ONE member_payments receipt is then posted to the member's ledger (its id is kept in member_payment_id).
 *    The society can later mark it VERIFIED (matched with the bank statement) or REJECTED.
 *    Amount in whole paise. A UTR can be used once across all societies (unique index).
 *  - elt_upi_payment_logs: every status change, who made it and when (audit history).
 *
 * No foreign keys to the accounting tables: they are shared with the old CakePHP site (some are MyISAM, and a key
 * would block its deletes); society, member and bill are checked in code on every request, as the other app tables do.
 * Only ADDS what is missing; nothing is dropped or changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('elt_upi_payments')) {
            Schema::create('elt_upi_payments', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->integer('society_id');
                $t->integer('member_id');                       // flat (members.id)
                $t->integer('member_transfer')->default(0);     // the owner the payment is for
                $t->integer('user_id');                         // member login that started it
                $t->integer('bill_id')->nullable();             // member_bill_summaries.id (reference)
                $t->integer('bill_no')->nullable();
                $t->string('payment_reference', 30)->unique();  // ELT... - sent as tr / in tn
                $t->unsignedBigInteger('amount_paise');
                $t->string('society_upi_id', 100);              // the UPI ID shown to the member at that time
                $t->string('payee_name', 100)->nullable();
                $t->string('utr_number', 30)->nullable()->unique();
                $t->date('transaction_date')->nullable();
                $t->string('payment_status', 20)->default('INITIATED');
                $t->dateTime('submitted_at')->nullable();
                $t->integer('verified_by')->nullable();
                $t->dateTime('verified_at')->nullable();
                $t->integer('member_payment_id')->nullable()->unique();
                $t->integer('receipt_id')->nullable();
                $t->string('rejection_reason', 255)->nullable();
                $t->string('remarks', 255)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
                $t->index(['society_id', 'payment_status'], 'idx_elt_upi_society_status');
                $t->index(['member_id', 'created_at'], 'idx_elt_upi_member');
            });
        }

        if (!Schema::hasTable('elt_upi_payment_logs')) {
            Schema::create('elt_upi_payment_logs', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedBigInteger('id', true);
                $t->unsignedBigInteger('upi_payment_id');
                $t->integer('society_id');
                $t->string('action', 30);
                $t->string('from_status', 20)->nullable();
                $t->string('to_status', 20)->nullable();
                $t->integer('user_id')->nullable();
                $t->string('note', 255)->nullable();
                $t->string('ip', 45)->nullable();
                $t->dateTime('created_at')->nullable();
                $t->index('upi_payment_id', 'idx_elt_upi_logs_payment');
                $t->index(['society_id', 'created_at'], 'idx_elt_upi_logs_society');
            });
        }
    }

    /** Never drops: payment and audit history. */
    public function down(): void
    {
    }
};
