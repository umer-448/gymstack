<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'person_type', 'person_id', 'punched_at', 'direction', 'source',
        'device_id', 'raw_pin', 'external_id',
    ];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function toApi(): array
    {
        $name = null;
        if ($this->person_type === 'member' && $this->person_id) {
            $name = Member::query()->whereKey($this->person_id)->value('name');
        } elseif ($this->person_type === 'staff' && $this->person_id) {
            $name = User::query()->whereKey($this->person_id)->value('name');
        }

        return [
            'id' => $this->id,
            'person_type' => $this->person_type,
            'person_id' => $this->person_id,
            'person_name' => $name,
            'punched_at' => $this->punched_at?->toIso8601String(),
            'direction' => $this->direction,
            'source' => $this->source,
            'device_id' => $this->device_id,
            'device_name' => $this->device?->name,
            'raw_pin' => $this->raw_pin,
        ];
    }
}
