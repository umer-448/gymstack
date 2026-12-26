<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Enquiry;
use App\Models\Fee;
use App\Models\ImportBatch;
use App\Models\Member;
use App\Models\Package;
use App\Models\TrainingService;
use App\Models\User;
use App\Models\Visitor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TecGymImporter
{
    public function __construct(
        private readonly MemberAccess $access,
        private readonly AttendanceRecorder $attendance,
        private readonly GymProvisioner $provisioner,
    ) {}

    public function import(User $actor, array $payload): array
    {
        return DB::transaction(function () use ($actor, $payload) {
            $gym = $actor->gym;
            $branch = Branch::query()->find($actor->branch_id) ?? $gym->branches()->first();
            $this->provisioner->rolesFor($gym);
            $summary = [
                'packages' => 0,
                'members' => 0,
                'fees' => 0,
                'visitors' => 0,
                'enquiries' => 0,
                'attendance' => 0,
                'staff' => 0,
                'skipped' => 0,
            ];
            $staffPasswords = [];

            foreach ($payload['packages'] ?? $payload['packageBuilders'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $external = $this->external($row);
                if ($external && Package::query()->where('gym_id', $gym->id)->where('external_id', $external)->exists()) {
                    $summary['skipped']++;

                    continue;
                }
                $package = new Package([
                    'gym_id' => $gym->id,
                    'external_id' => $external,
                ]);
                $package->fill([
                    'branch_id' => $branch->id,
                    'name' => $row['packageName'] ?? $row['name'] ?? 'Package',
                    'color' => $row['color'] ?? '#1f6a4a',
                    'package_type' => $row['packageType'] ?? 'membership',
                    'duration_type' => $this->durationType($row),
                    'duration_value' => $this->durationValue($row),
                    'fee' => $row['packageFee'] ?? $row['fee'] ?? 0,
                    'registration_fee' => $row['registerationFee'] ?? $row['registrationFee'] ?? $row['registration_fee'] ?? 0,
                    'freezing_days' => $row['freezingDays'] ?? 0,
                    'member_limit' => $row['noOfMembers'] ?? 1,
                    'is_active' => ! (bool) ($row['isDelete'] ?? false),
                ]);
                $package->save();
                $summary['packages']++;
            }

            $packageByExternal = Package::query()->where('gym_id', $gym->id)->whereNotNull('external_id')->get()->keyBy('external_id');
            $packageByName = Package::query()->where('gym_id', $gym->id)->get()->keyBy(fn ($p) => mb_strtolower($p->name));

            foreach ($payload['users'] ?? $payload['trainers'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $email = $row['email'] ?? null;
                if (! $email || User::query()->where('email', $email)->exists()) {
                    $summary['skipped']++;

                    continue;
                }
                $roleSlug = strtolower((string) ($row['role'] ?? 'trainer')) === 'admin' ? 'operator' : 'trainer';
                if (in_array(strtolower((string) ($row['role'] ?? '')), ['operator', 'trainer', 'admin'], true)) {
                    $roleSlug = strtolower((string) $row['role']) === 'admin' ? 'admin' : strtolower((string) $row['role']);
                }
                $role = $gym->roles()->where('slug', $roleSlug)->first() ?? $gym->roles()->where('slug', 'trainer')->first();
                $temp = 'Import-'.Str::upper(Str::random(8));
                User::query()->create([
                    'gym_id' => $gym->id,
                    'branch_id' => $branch->id,
                    'role_id' => $role?->id,
                    'name' => $row['name'] ?? 'Staff',
                    'email' => $email,
                    'phone' => $row['phone'] ?? null,
                    'password' => $temp,
                    'staff_type' => $roleSlug,
                    'user_code' => $row['userCode'] ?? null,
                    'gym_share_percent' => $row['gymSharePercentage'] ?? null,
                    'trainer_share_percent' => $row['trainerSharePercentage'] ?? null,
                    'card_no' => $row['cardNo'] ?? null,
                    'external_id' => $this->external($row),
                    'is_active' => ! (bool) ($row['isDelete'] ?? false),
                ]);
                $staffPasswords[] = ['email' => $email, 'temporary_password' => $temp];
                $summary['staff']++;
            }

            foreach ($payload['members'] ?? $payload['customers'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $external = $this->external($row);
                if ($external && Member::query()->where('gym_id', $gym->id)->where('external_id', $external)->exists()) {
                    $summary['skipped']++;

                    continue;
                }
                $package = null;
                $packageExternal = (string) ($row['packageId'] ?? '');
                if ($packageExternal !== '' && $packageByExternal->has($packageExternal)) {
                    $package = $packageByExternal->get($packageExternal);
                } elseif (! empty($row['packageName'])) {
                    $package = $packageByName->get(mb_strtolower((string) $row['packageName']));
                }
                $membershipNo = (string) ($row['tagNumber'] ?? $row['membership_no'] ?? '');
                if ($membershipNo === '' || Member::query()->where('gym_id', $gym->id)->where('membership_no', $membershipNo)->exists()) {
                    $branch->member_seq = (int) $branch->member_seq + 1;
                    $branch->save();
                    $membershipNo = 'M-'.$branch->member_seq;
                }
                $status = 'active';
                if (! empty($row['isDelete']) || ! empty($row['inactive'])) {
                    $status = 'inactive';
                } elseif (! empty($row['isFreeze']) || ! empty($row['freezeDetail']['isFreeze'])) {
                    $status = 'frozen';
                }
                $trainer = null;
                $trainerExternal = $row['customerstrainer']['trainerId'] ?? null;
                if ($trainerExternal) {
                    $trainer = User::query()->where('gym_id', $gym->id)->where('external_id', (string) $trainerExternal)->first();
                }
                $member = Member::query()->create([
                    'gym_id' => $gym->id,
                    'branch_id' => $branch->id,
                    'membership_no' => $membershipNo,
                    'name' => $row['name'] ?? 'Member',
                    'gender' => $this->gender($row['gender'] ?? null),
                    'phone' => $row['contactDetail']['contact'] ?? $row['phone'] ?? $row['mobile'] ?? null,
                    'email' => $row['email'] ?? $row['contactDetail']['email'] ?? null,
                    'cnic' => $row['CNIC'] ?? $row['cnic'] ?? null,
                    'blood_group' => $row['bloodGroup'] ?? null,
                    'address' => is_array($row['contactDetail']['address'] ?? null)
                        ? ($row['contactDetail']['address']['street'] ?? $row['contactDetail']['address']['country'] ?? null)
                        : ($row['address'] ?? null),
                    'joining_date' => $this->date($row['joiningDate'] ?? null),
                    'status' => $status,
                    'package_id' => $package?->id,
                    'due_date' => $this->date($row['settings']['dueDate'] ?? $row['dueDate'] ?? null),
                    'bio_fingerprint' => (bool) ($row['Biometrics']['fingerprint'] ?? false),
                    'bio_face' => (bool) ($row['Biometrics']['face'] ?? false),
                    'bio_palm_left' => (bool) ($row['Biometrics']['palmLeft'] ?? false),
                    'bio_palm_right' => (bool) ($row['Biometrics']['palmRight'] ?? false),
                    'card_no' => $row['cardNo'] ?? null,
                    'emergency_phone' => $row['emergencyContact']['contact'] ?? null,
                    'medical_notes' => $row['emergencyContact']['medicalDetail'] ?? null,
                    'trainer_id' => $trainer?->id,
                    'monthly_fee' => $row['monthFee'] ?? $package?->fee ?? 0,
                    'registration_fee' => $row['registerationFee'] ?? 0,
                    'referral' => $row['question1'] ?? null,
                    'notes' => $row['question3'] ?? null,
                    'pay_token' => Str::random(40),
                    'external_id' => $external,
                    'created_by' => $actor->id,
                    'is_synced' => (bool) ($row['isSynced'] ?? false),
                ]);
                $this->access->refreshMember($member, queueDevice: false);
                $summary['members']++;

                foreach ($row['feeDetails'] ?? [] as $feeRow) {
                    if (! is_array($feeRow)) {
                        continue;
                    }
                    $this->storeFee($gym->id, $branch->id, $member, $package, $feeRow);
                    $summary['fees']++;
                }
            }

            foreach ($payload['fees'] ?? [] as $feeRow) {
                if (! is_array($feeRow)) {
                    continue;
                }
                $external = $this->external($feeRow);
                if ($external && Fee::query()->where('gym_id', $gym->id)->where('external_id', $external)->exists()) {
                    $summary['skipped']++;

                    continue;
                }
                $member = null;
                $memberExternal = (string) ($feeRow['memberId'] ?? $feeRow['customerId'] ?? '');
                if ($memberExternal !== '') {
                    $member = Member::query()->where('gym_id', $gym->id)->where('external_id', $memberExternal)->first();
                }
                if (! $member && ! empty($feeRow['tagNumber'])) {
                    $member = Member::query()->where('gym_id', $gym->id)->where('membership_no', (string) $feeRow['tagNumber'])->first();
                }
                if (! $member) {
                    $summary['skipped']++;

                    continue;
                }
                $this->storeFee($gym->id, $branch->id, $member, $member->package, $feeRow);
                $summary['fees']++;
            }

            foreach ($payload['visitors'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                Visitor::query()->create([
                    'gym_id' => $gym->id,
                    'branch_id' => $branch->id,
                    'name' => $row['name'] ?? 'Visitor',
                    'phone' => $row['phone'] ?? $row['contact'] ?? null,
                    'visited_on' => $this->date($row['date'] ?? $row['visited_on'] ?? null) ?? today()->toDateString(),
                    'visitor_type' => $row['type'] ?? $row['visitorType'] ?? 'Day pass',
                    'fee' => $row['fee'] ?? $row['fees'] ?? 0,
                    'payment_mode' => $row['paymentMode'] ?? 'cash',
                    'notes' => $row['notes'] ?? null,
                    'created_by' => $actor->id,
                    'external_id' => $this->external($row),
                ]);
                $summary['visitors']++;
            }

            foreach ($payload['enquiries'] ?? $payload['enquiry'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                Enquiry::query()->create([
                    'gym_id' => $gym->id,
                    'branch_id' => $branch->id,
                    'name' => $row['name'] ?? 'Enquiry',
                    'phone' => $row['phone'] ?? $row['contact'] ?? null,
                    'email' => $row['email'] ?? null,
                    'source' => $row['source'] ?? 'import',
                    'interest' => $row['interest'] ?? $row['package'] ?? null,
                    'status' => $row['status'] ?? 'new',
                    'notes' => $row['notes'] ?? $row['message'] ?? null,
                    'external_id' => $this->external($row),
                ]);
                $summary['enquiries']++;
            }

            foreach ($payload['services'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                TrainingService::query()->firstOrCreate(
                    ['gym_id' => $gym->id, 'name' => $row['name'] ?? 'Service'],
                    [
                        'branch_id' => $branch->id,
                        'type' => $row['type'] ?? 'personal',
                        'is_active' => true,
                        'external_id' => $this->external($row),
                    ],
                );
            }

            foreach ($payload['attendance'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $at = $this->dateTime($row['punched_at'] ?? $row['checkTime'] ?? $row['time'] ?? null);
                if (! $at) {
                    continue;
                }
                $this->attendance->punch(
                    gymId: $gym->id,
                    branchId: $branch->id,
                    at: $at,
                    direction: ($row['direction'] ?? 'in') === 'out' ? 'out' : 'in',
                    source: 'import',
                    pin: isset($row['pin']) ? (string) $row['pin'] : (isset($row['tagNumber']) ? (string) $row['tagNumber'] : null),
                    externalId: $this->external($row),
                );
                $summary['attendance']++;
            }

            $batch = ImportBatch::query()->create([
                'gym_id' => $gym->id,
                'user_id' => $actor->id,
                'source' => 'tecgym',
                'status' => 'completed',
                'summary' => [
                    'packages' => $summary['packages'],
                    'members' => $summary['members'],
                    'fees' => $summary['fees'],
                    'visitors' => $summary['visitors'],
                    'enquiries' => $summary['enquiries'],
                    'attendance' => $summary['attendance'],
                    'staff' => $summary['staff'],
                    'skipped' => $summary['skipped'],
                ],
            ]);

            return ['batch' => $batch, 'passwords' => $staffPasswords];
        });
    }

    public function responseSummary(ImportBatch $batch, array $passwords = []): array
    {
        $data = $batch->toApi();
        if ($passwords !== []) {
            $data['staff_temporary_passwords'] = $passwords;
        }

        return $data;
    }

    private function storeFee(int $gymId, int $branchId, Member $member, ?Package $package, array $feeRow): void
    {
        $external = $this->external($feeRow);
        if ($external && Fee::query()->where('gym_id', $gymId)->where('external_id', $external)->exists()) {
            return;
        }
        $amount = (float) ($feeRow['amount'] ?? $feeRow['pay'] ?? $feeRow['fee'] ?? 0);
        Fee::query()->create([
            'gym_id' => $gymId,
            'branch_id' => $branchId,
            'member_id' => $member->id,
            'package_id' => $package?->id,
            'kind' => $feeRow['kind'] ?? 'subscription',
            'period_month' => $feeRow['month'] ?? $feeRow['period_month'] ?? null,
            'period_year' => $feeRow['year'] ?? $feeRow['period_year'] ?? null,
            'amount' => $amount,
            'discount' => $feeRow['discount'] ?? 0,
            'tax' => 0,
            'net_amount' => $feeRow['net'] ?? $amount,
            'payment_mode' => $feeRow['paymentMode'] ?? $feeRow['payment_mode'] ?? 'cash',
            'status' => $feeRow['status'] ?? 'paid',
            'paid_at' => $this->dateTime($feeRow['paidAt'] ?? $feeRow['date'] ?? null) ?? now(),
            'note' => $feeRow['comment'] ?? $feeRow['note'] ?? null,
            'external_id' => $external,
        ]);
    }

    private function external(array $row): ?string
    {
        $id = $row['_id'] ?? $row['id'] ?? $row['external_id'] ?? null;
        if ($id === null || $id === '') {
            return null;
        }

        return (string) $id;
    }

    private function durationType(array $row): string
    {
        $given = strtolower((string) ($row['durationType'] ?? ''));
        if (in_array($given, ['days', 'weeks', 'months'], true)) {
            return $given;
        }
        if (! empty($row['noOfDays'])) {
            return 'days';
        }
        if (! empty($row['noOfWeeks'])) {
            return 'weeks';
        }

        return 'months';
    }

    private function durationValue(array $row): int
    {
        $type = $this->durationType($row);

        return match ($type) {
            'days' => max(1, (int) ($row['noOfDays'] ?? $row['duration_value'] ?? 1)),
            'weeks' => max(1, (int) ($row['noOfWeeks'] ?? $row['duration_value'] ?? 1)),
            default => max(1, (int) ($row['noOfMonths'] ?? $row['duration_value'] ?? 1)),
        };
    }

    private function gender(mixed $value): ?string
    {
        $v = strtolower((string) $value);
        if ($v === '') {
            return null;
        }

        return match ($v) {
            'm', 'male' => 'male',
            'f', 'female' => 'female',
            default => 'other',
        };
    }

    private function date(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function dateTime(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
