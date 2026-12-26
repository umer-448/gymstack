<?php

namespace App\Services;

use App\Models\Gym;
use App\Models\Member;

class MemberAccess
{
    public function __construct(private readonly DeviceSync $devices) {}

    public function refreshMember(Member $member, bool $queueDevice = true): Member
    {
        $member->loadMissing('branch');
        $lock = (bool) ($member->branch?->lock_defaulters ?? true);

        if ($member->status === 'frozen' && $member->freeze_ends_on && $member->freeze_ends_on->endOfDay()->isPast()) {
            $member->status = 'active';
            $member->freeze_starts_on = null;
            $member->freeze_ends_on = null;
        }

        $overdue = $member->status === 'active'
            && $member->due_date !== null
            && $member->due_date->endOfDay()->isPast();

        $member->is_defaulter = $overdue;
        $allowed = $member->status === 'active' && ! ($overdue && $lock);
        $member->is_locked = ! $allowed;

        if ($queueDevice) {
            $this->devices->queue($member, $allowed ? 'allowed' : 'blocked');
        }

        $member->save();

        return $member;
    }

    public function refreshGym(Gym $gym): int
    {
        $count = 0;
        Member::query()->where('gym_id', $gym->id)->orderBy('id')->each(function (Member $member) use (&$count) {
            $this->refreshMember($member);
            $count++;
        });

        return $count;
    }
}
