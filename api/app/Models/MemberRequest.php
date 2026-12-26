<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberRequest extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'type', 'member_id', 'name', 'phone', 'email', 'amount',
        'payload', 'proof_path', 'status', 'reviewed_by', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'amount' => 'decimal:2',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'type' => $this->type,
            'member_id' => $this->member_id,
            'member_name' => $this->member?->name,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'amount' => $this->amount !== null ? (float) $this->amount : null,
            'payload' => $this->payload,
            'proof_path' => $this->proof_path,
            'status' => $this->status,
            'review_note' => $this->review_note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
