<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One online payment a member started in the app (TrustPe). The society posts the receipt in its accounts. */
class AppPayment extends Model
{
    protected $table = 'app_payments';

    protected $fillable = ['society_id', 'member_id', 'user_id', 'gateway', 'mid', 'order_id', 'amount', 'status', 'txn_ref_id', 'utr', 'rrn',
        'response_code', 'response_message', 'pay_amount', 'paid_at', 'checked_at', 'note'];

    protected $casts = ['amount' => 'decimal:2', 'pay_amount' => 'decimal:2', 'paid_at' => 'datetime', 'checked_at' => 'datetime'];

    public const STATUSES = ['created', 'pending', 'success', 'failed'];
}
