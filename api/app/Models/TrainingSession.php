<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingSession extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'training_service_id', 'member_id', 'trainer_id', 'scheduled_at', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(TrainingService::class, 'training_service_id');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'training_service_id' => $this->training_service_id,
            'service_name' => $this->service?->name,
            'member_id' => $this->member_id,
            'member_name' => $this->member?->name,
            'trainer_id' => $this->trainer_id,
            'trainer_name' => $this->trainer?->name,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'status' => $this->status,
            'notes' => $this->notes,
        ];
    }
}
