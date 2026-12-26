<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\Device;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;

class AttendanceRecorder
{
    public function punch(
        int $gymId,
        int $branchId,
        Carbon $at,
        string $direction,
        string $source,
        ?Device $device = null,
        ?string $pin = null,
        ?int $memberId = null,
        ?int $staffId = null,
        ?string $externalId = null,
    ): ?AttendanceLog {
        $personType = 'unknown';
        $personId = null;

        if ($memberId) {
            $personType = 'member';
            $personId = $memberId;
        } elseif ($staffId) {
            $personType = 'staff';
            $personId = $staffId;
        } elseif ($pin) {
            $member = Member::query()->where('gym_id', $gymId)
                ->where(function ($q) use ($pin) {
                    $q->where('membership_no', $pin)->orWhere('card_no', $pin);
                })->first();
            if ($member) {
                $personType = 'member';
                $personId = $member->id;
            } else {
                $staff = User::query()->where('gym_id', $gymId)
                    ->where(function ($q) use ($pin) {
                        $q->where('user_code', $pin)->orWhere('card_no', $pin);
                    })->first();
                if ($staff) {
                    $personType = 'staff';
                    $personId = $staff->id;
                }
            }
        }

        $existing = AttendanceLog::query()
            ->where('device_id', $device?->id)
            ->where('raw_pin', $pin)
            ->where('punched_at', $at->format('Y-m-d H:i:s'))
            ->first();
        if ($existing) {
            return $existing;
        }

        return AttendanceLog::query()->create([
            'gym_id' => $gymId,
            'branch_id' => $branchId,
            'person_type' => $personType,
            'person_id' => $personId,
            'punched_at' => $at,
            'direction' => $direction === 'out' ? 'out' : 'in',
            'source' => $source,
            'device_id' => $device?->id,
            'raw_pin' => $pin,
            'external_id' => $externalId,
        ]);
    }
}
