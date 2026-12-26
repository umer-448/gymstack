<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Branch extends Model
{
    protected $fillable = [
        'gym_id', 'name', 'code', 'phone', 'email', 'address', 'short_address', 'domain',
        'opens_at', 'closes_at', 'visitor_fee', 'lock_defaulters', 'is_active',
        'invoice_name', 'invoice_phone', 'invoice_address', 'member_seq', 'receipt_seq',
    ];

    protected function casts(): array
    {
        return [
            'visitor_fee' => 'decimal:2',
            'lock_defaulters' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'gym_id' => $this->gym_id,
            'name' => $this->name,
            'code' => $this->code,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'short_address' => $this->short_address,
            'domain' => $this->domain,
            'opens_at' => $this->opens_at,
            'closes_at' => $this->closes_at,
            'visitor_fee' => (float) $this->visitor_fee,
            'lock_defaulters' => $this->lock_defaulters,
            'is_active' => $this->is_active,
            'invoice_name' => $this->invoice_name,
            'invoice_phone' => $this->invoice_phone,
            'invoice_address' => $this->invoice_address,
            'join_path' => '/join/'.$this->code,
        ];
    }
}
