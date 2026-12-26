<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Package extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'name', 'color', 'package_type', 'duration_type', 'duration_value',
        'fee', 'registration_fee', 'freezing_days', 'member_limit', 'is_active', 'external_id',
    ];

    protected function casts(): array
    {
        return [
            'fee' => 'decimal:2',
            'registration_fee' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'color' => $this->color,
            'package_type' => $this->package_type,
            'duration_type' => $this->duration_type,
            'duration_value' => $this->duration_value,
            'fee' => (float) $this->fee,
            'registration_fee' => (float) $this->registration_fee,
            'freezing_days' => $this->freezing_days,
            'member_limit' => $this->member_limit,
            'is_active' => $this->is_active,
            'external_id' => $this->external_id,
        ];
    }
}
