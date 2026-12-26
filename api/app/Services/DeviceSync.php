<?php

namespace App\Services;

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Member;

class DeviceSync
{
    public function queue(Member $member, string $state): void
    {
        if (! in_array($state, ['allowed', 'blocked'], true)) {
            return;
        }

        if ($member->device_state === $state) {
            return;
        }

        $member->device_state = $state;
        $member->is_synced = false;

        $pin = $member->membership_no;
        $name = str_replace(["\t", "\n", "\r"], ' ', $member->name);
        $body = $state === 'allowed'
            ? "DATA UPDATE USERINFO PIN={$pin}\tName={$name}\tPri=0"
            : "DATA DELETE USERINFO PIN={$pin}";

        Device::query()->where('branch_id', $member->branch_id)->each(function (Device $device) use ($body) {
            DeviceCommand::query()->create([
                'device_id' => $device->id,
                'body' => $body,
                'status' => 'pending',
            ]);
        });
    }
}
