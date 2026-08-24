<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundPayoutDetail extends Model
{
    protected $fillable = [
        'refund_id', 'bank_name', 'account_holder_name', 'account_number', 'account_number_last4',
        'status', 'correction_reason', 'submitted_at', 'verified_by', 'verified_at',
        'correction_requested_by', 'correction_requested_at',
    ];

    protected $hidden = ['account_number'];

    protected $casts = [
        'account_holder_name' => 'encrypted',
        'account_number' => 'encrypted',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
        'correction_requested_at' => 'datetime',
    ];

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
