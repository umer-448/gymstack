<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = [
        'gym_id', 'name', 'slug', 'description', 'is_system', 'sees_all_branches',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'sees_all_branches' => 'boolean',
        ];
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_system' => $this->is_system,
            'sees_all_branches' => $this->sees_all_branches,
            'permissions' => $this->relationLoaded('permissions')
                ? $this->permissions->pluck('key')->values()->all()
                : [],
        ];
    }
}
