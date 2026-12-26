<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    protected $fillable = ['gym_id', 'user_id', 'source', 'status', 'summary'];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
        ];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'status' => $this->status,
            'summary' => $this->summary,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
