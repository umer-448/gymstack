<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Enquiry extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'name', 'phone', 'email', 'source', 'interest', 'status',
        'follow_up_on', 'notes', 'assigned_to', 'external_id',
    ];

    protected function casts(): array
    {
        return [
            'follow_up_on' => 'date',
        ];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'source' => $this->source,
            'interest' => $this->interest,
            'status' => $this->status,
            'follow_up_on' => $this->follow_up_on?->toDateString(),
            'notes' => $this->notes,
            'assigned_to' => $this->assigned_to,
        ];
    }
}
