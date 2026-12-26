<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Fee;
use App\Models\Member;
use App\Models\MemberPackageHistory;
use App\Models\Package;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FeeCollector
{
    public function __construct(
        private readonly MemberAccess $access,
        private readonly ActivityLogger $activity,
    ) {}

    public function collect(User $actor, Member $member, array $input): Fee
    {
        return DB::transaction(function () use ($actor, $member, $input) {
            $package = null;
            if (! empty($input['package_id'])) {
                $package = Package::query()
                    ->where('gym_id', $member->gym_id)
                    ->find($input['package_id']);
                if (! $package) {
                    throw ValidationException::withMessages(['package_id' => 'Package not found in this gym.']);
                }
                if ((int) $member->package_id !== (int) $package->id) {
                    MemberPackageHistory::query()
                        ->where('member_id', $member->id)
                        ->whereNull('ended_on')
                        ->update(['ended_on' => today()->toDateString()]);
                    MemberPackageHistory::query()->create([
                        'member_id' => $member->id,
                        'package_id' => $package->id,
                        'package_name' => $package->name,
                        'started_on' => today()->toDateString(),
                    ]);
                    $member->package_id = $package->id;
                }
            } elseif ($member->package_id) {
                $package = Package::query()->find($member->package_id);
            }

            $kind = $input['kind'] ?? 'subscription';
            $month = (int) ($input['period_month'] ?? now()->month);
            $year = (int) ($input['period_year'] ?? now()->year);

            if ($kind === 'subscription' && empty($input['allow_duplicate'])) {
                $exists = Fee::query()
                    ->where('member_id', $member->id)
                    ->where('kind', 'subscription')
                    ->where('status', 'paid')
                    ->where('period_month', $month)
                    ->where('period_year', $year)
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages([
                        'period_month' => 'Fees already paid for this month.',
                    ]);
                }
            }

            $amount = round((float) ($input['amount'] ?? ($kind === 'registration' ? ($package->registration_fee ?? 0) : ($package->fee ?? $member->monthly_fee))), 2);
            $discount = round((float) ($input['discount'] ?? 0), 2);
            $tax = round((float) ($input['tax'] ?? 0), 2);
            $net = round(max(0, $amount - $discount + $tax), 2);

            $branch = Branch::query()->lockForUpdate()->find($member->branch_id);
            $branch->receipt_seq = (int) $branch->receipt_seq + 1;
            $branch->save();

            $dueOn = $this->nextDue($member, $package, $kind);

            $fee = Fee::query()->create([
                'gym_id' => $member->gym_id,
                'branch_id' => $member->branch_id,
                'member_id' => $member->id,
                'package_id' => $package?->id,
                'kind' => $kind,
                'period_month' => $month,
                'period_year' => $year,
                'amount' => $amount,
                'discount' => $discount,
                'tax' => $tax,
                'net_amount' => $net,
                'payment_mode' => $input['payment_mode'] ?? 'cash',
                'status' => 'paid',
                'paid_at' => now(),
                'due_on' => $dueOn->toDateString(),
                'receipt_no' => 'R-'.$branch->receipt_seq,
                'note' => $input['note'] ?? null,
                'collected_by' => $actor->id,
                'external_id' => $input['external_id'] ?? null,
            ]);

            if ($kind === 'subscription') {
                $member->due_date = $dueOn->toDateString();
                $member->monthly_fee = $package?->fee ?? $amount;
            }
            if ($kind === 'registration') {
                $member->registration_fee = $amount;
            }
            if ($member->status === 'inactive' && ! empty($input['reactivate'])) {
                $member->status = 'active';
            }
            $member->save();
            $this->access->refreshMember($member);
            $this->activity->log($actor, 'fee.collected', 'Collected '.$kind.' fee '.$fee->receipt_no.' for '.$member->name, 'member', $member->id);

            return $fee->load(['member', 'package', 'collector']);
        });
    }

    private function nextDue(Member $member, ?Package $package, string $kind): Carbon
    {
        if ($kind !== 'subscription') {
            return $member->due_date ? $member->due_date->copy() : today();
        }

        $start = $member->due_date && $member->due_date->gte(today())
            ? $member->due_date->copy()
            : today();

        $value = max(1, (int) ($package?->duration_value ?? 1));

        return match ($package?->duration_type ?? 'months') {
            'days' => $start->addDays($value),
            'weeks' => $start->addWeeks($value),
            default => $start->addMonths($value),
        };
    }
}
