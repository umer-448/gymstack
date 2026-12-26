<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = [
        'name', 'slug', 'max_branches', 'max_members', 'max_staff', 'monthly_price', 'description', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'monthly_price' => 'decimal:2',
        ];
    }

    public function gyms(): HasMany
    {
        return $this->hasMany(Gym::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'max_branches' => $this->max_branches,
            'max_members' => $this->max_members,
            'max_staff' => $this->max_staff,
            'monthly_price' => (float) $this->monthly_price,
            'description' => $this->description,
            'is_active' => $this->is_active,
        ];
    }
}
