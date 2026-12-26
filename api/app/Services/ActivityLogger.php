<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityLogger
{
    public function log(?User $user, string $action, string $description, ?string $subjectType = null, ?int $subjectId = null, array $meta = []): void
    {
        $request = request();
        ActivityLog::query()->create([
            'gym_id' => $user?->gym_id,
            'branch_id' => $user?->branch_id,
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'description' => $description,
            'meta' => $meta === [] ? null : $this->safeMeta($meta),
            'ip' => $request instanceof Request ? $request->ip() : null,
        ]);
    }

    private function safeMeta(array $meta): array
    {
        unset($meta['password'], $meta['token'], $meta['proof']);

        return $meta;
    }
}
