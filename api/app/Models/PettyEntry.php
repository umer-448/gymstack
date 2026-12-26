<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PettyEntry extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'user_id', 'direction', 'category', 'amount', 'note', 'spent_on',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'spent_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user_name' => $this->user?->name,
            'direction' => $this->direction,
            'category' => $this->category,
            'amount' => (float) $this->amount,
            'note' => $this->note,
            'spent_on' => $this->spent_on?->toDateString(),
        ];
    }
}
