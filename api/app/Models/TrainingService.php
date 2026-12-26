<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TrainingService extends Model
{
    protected $fillable = ['gym_id', 'branch_id', 'name', 'type', 'is_active', 'external_id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function trainers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'training_service_user');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'type' => $this->type,
            'is_active' => $this->is_active,
            'trainers' => $this->relationLoaded('trainers')
                ? $this->trainers->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->values()->all()
                : [],
        ];
    }
}
