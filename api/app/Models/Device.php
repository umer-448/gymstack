<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'name', 'serial_number', 'vendor', 'protocol', 'ip_address', 'status', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }

    public function commands(): HasMany
    {
        return $this->hasMany(DeviceCommand::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'serial_number' => $this->serial_number,
            'vendor' => $this->vendor,
            'protocol' => $this->protocol,
            'ip_address' => $this->ip_address,
            'status' => $this->status,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'pending_commands' => $this->commands()->where('status', 'pending')->count(),
        ];
    }
}
