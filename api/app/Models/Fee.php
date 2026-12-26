<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fee extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'member_id', 'visitor_id', 'package_id', 'kind', 'period_month',
        'period_year', 'amount', 'discount', 'tax', 'net_amount', 'payment_mode', 'status',
        'paid_at', 'due_on', 'receipt_no', 'note', 'collected_by', 'proof_path', 'external_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'due_on' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'member_id' => $this->member_id,
            'member_name' => $this->member?->name,
            'membership_no' => $this->member?->membership_no,
            'visitor_id' => $this->visitor_id,
            'package_id' => $this->package_id,
            'package_name' => $this->package?->name,
            'kind' => $this->kind,
            'period_month' => $this->period_month,
            'period_year' => $this->period_year,
            'amount' => (float) $this->amount,
            'discount' => (float) $this->discount,
            'tax' => (float) $this->tax,
            'net_amount' => (float) $this->net_amount,
            'payment_mode' => $this->payment_mode,
            'status' => $this->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'due_on' => $this->due_on?->toDateString(),
            'receipt_no' => $this->receipt_no,
            'note' => $this->note,
            'collected_by' => $this->collector?->name,
            'proof_path' => $this->proof_path,
        ];
    }
}
