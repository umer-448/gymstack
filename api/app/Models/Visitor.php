<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visitor extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'name', 'phone', 'email', 'gender', 'visited_on', 'visitor_type',
        'fee', 'payment_mode', 'status', 'member_id', 'notes', 'created_by', 'external_id',
    ];

    protected function casts(): array
    {
        return [
            'visited_on' => 'date',
            'fee' => 'decimal:2',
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
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'gender' => $this->gender,
            'visited_on' => $this->visited_on?->toDateString(),
            'visitor_type' => $this->visitor_type,
            'fee' => (float) $this->fee,
            'payment_mode' => $this->payment_mode,
            'status' => $this->status,
            'member_id' => $this->member_id,
            'notes' => $this->notes,
        ];
    }
}
