<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\InteractsWithGym;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\Member;
use App\Models\MemberPackageHistory;
use App\Models\Package;
use App\Services\ActivityLogger;
use App\Services\FeeCollector;
use App\Services\MemberAccess;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Group('Members', weight: 2)]
class MemberController extends Controller
{
    use InteractsWithGym;

    public function __construct(
        private readonly MemberAccess $access,
        private readonly FeeCollector $fees,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * Active, inactive, or frozen members.
     */
    public function index(Request $request)
    {
        $gymId = $this->gymId($request);
        $query = Member::query()->with(['package', 'trainer', 'gym'])->where('gym_id', $gymId);
        $user = $this->actor($request);
        if ($user->role && ! $user->role->sees_all_branches) {
            $query->where('branch_id', $user->branch_id);
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('q')) {
            $q = '%'.$request->string('q').'%';
            $query->where(function ($inner) use ($q) {
                $inner->where('name', 'like', $q)
                    ->orWhere('phone', 'like', $q)
                    ->orWhere('membership_no', 'like', $q)
                    ->orWhere('cnic', 'like', $q);
            });
        }

        return response()->json($this->pagePayload($query->latest(), $request, function (Member $member) {
            $this->access->refreshMember($member);

            return $member->toApi();
        }));
    }

    /**
     * Register a member. Optionally collect the first fee in the same call.
     */
    public function store(Request $request)
    {
        $gymId = $this->gymId($request);
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other', 'm', 'f'])],
            'cnic' => ['nullable', 'string', 'max:20'],
            'blood_group' => ['nullable', 'string', 'max:8'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'package_id' => ['nullable', 'integer'],
            'trainer_id' => ['nullable', 'integer'],
            'joining_date' => ['nullable', 'date'],
            'referral' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string'],
            'emergency_name' => ['nullable', 'string', 'max:160'],
            'emergency_phone' => ['nullable', 'string', 'max:40'],
            'medical_notes' => ['nullable', 'string'],
            'card_no' => ['nullable', 'string', 'max:40'],
            'waiver_accepted' => ['nullable', 'boolean'],
            'collect_fee' => ['nullable', 'boolean'],
            'payment_mode' => ['nullable', 'string', 'max:40'],
            'discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $package = null;
        if (! empty($data['package_id'])) {
            $package = Package::query()->where('gym_id', $gymId)->findOrFail($data['package_id']);
        }

        $branch->member_seq = (int) $branch->member_seq + 1;
        $branch->save();

        $member = Member::query()->create([
            'gym_id' => $gymId,
            'branch_id' => $branch->id,
            'membership_no' => 'M-'.$branch->member_seq,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'gender' => $this->gender($data['gender'] ?? null),
            'cnic' => $data['cnic'] ?? null,
            'blood_group' => $data['blood_group'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'package_id' => $package?->id,
            'trainer_id' => $data['trainer_id'] ?? null,
            'joining_date' => $data['joining_date'] ?? today()->toDateString(),
            'status' => 'active',
            'monthly_fee' => $package?->fee ?? 0,
            'registration_fee' => $package?->registration_fee ?? 0,
            'referral' => $data['referral'] ?? null,
            'notes' => $data['notes'] ?? null,
            'emergency_name' => $data['emergency_name'] ?? null,
            'emergency_phone' => $data['emergency_phone'] ?? null,
            'medical_notes' => $data['medical_notes'] ?? null,
            'card_no' => $data['card_no'] ?? null,
            'waiver_accepted' => (bool) ($data['waiver_accepted'] ?? false),
            'pay_token' => Str::random(40),
            'created_by' => $request->user()->id,
            'due_date' => today()->toDateString(),
        ]);

        if ($package) {
            MemberPackageHistory::query()->create([
                'member_id' => $member->id,
                'package_id' => $package->id,
                'package_name' => $package->name,
                'started_on' => $member->joining_date?->toDateString() ?? today()->toDateString(),
            ]);
        }

        if ($request->boolean('collect_fee') && $package) {
            if ((float) $package->registration_fee > 0) {
                $this->fees->collect($request->user(), $member, [
                    'kind' => 'registration',
                    'amount' => $package->registration_fee,
                    'payment_mode' => $data['payment_mode'] ?? 'cash',
                    'package_id' => $package->id,
                ]);
            }
            $this->fees->collect($request->user(), $member->fresh(), [
                'kind' => 'subscription',
                'package_id' => $package->id,
                'payment_mode' => $data['payment_mode'] ?? 'cash',
                'discount' => $data['discount'] ?? 0,
            ]);
        } else {
            $this->access->refreshMember($member);
        }

        $this->activity->log($request->user(), 'member.created', 'Registered '.$member->name.' '.$member->membership_no, 'member', $member->id);

        return response()->json(['data' => $member->fresh()->load(['package', 'trainer', 'gym', 'fees.package', 'fees.collector', 'histories'])->toApi(true)], 201);
    }

    /**
     * Member profile, fees, and recent attendance.
     */
    public function show(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $this->access->refreshMember($member);
        $member->load(['package', 'trainer', 'gym', 'fees.package', 'fees.collector', 'histories']);
        $data = $member->toApi(true);
        $data['attendance'] = AttendanceLog::query()
            ->where('person_type', 'member')
            ->where('person_id', $member->id)
            ->latest('punched_at')
            ->limit(20)
            ->get()
            ->map->toApi()
            ->values();

        return response()->json(['data' => $data]);
    }

    /**
     * Update profile fields.
     */
    public function update(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'phone' => ['sometimes', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'gender' => ['nullable', 'string'],
            'cnic' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'trainer_id' => ['nullable', 'integer'],
            'card_no' => ['nullable', 'string', 'max:40'],
            'due_date' => ['nullable', 'date'],
            'emergency_name' => ['nullable', 'string'],
            'emergency_phone' => ['nullable', 'string'],
            'medical_notes' => ['nullable', 'string'],
            'package_id' => ['nullable', 'integer'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);
        if (isset($data['gender'])) {
            $data['gender'] = $this->gender($data['gender']);
        }
        $member->fill($data);
        if (! empty($data['package_id'])) {
            $package = Package::query()->where('gym_id', $member->gym_id)->findOrFail($data['package_id']);
            $member->package_id = $package->id;
            $member->monthly_fee = $package->fee;
        }
        if ($request->hasFile('photo')) {
            $member->photo_path = $request->file('photo')->store('members', 'public');
        }
        $member->save();
        $this->access->refreshMember($member);
        $this->activity->log($request->user(), 'member.updated', 'Updated '.$member->name, 'member', $member->id);

        return response()->json(['data' => $member->fresh()->load(['package', 'trainer', 'gym'])->toApi()]);
    }

    /**
     * Activate an inactive member.
     */
    public function activate(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $member->status = 'active';
        $member->save();
        $this->access->refreshMember($member);

        return response()->json(['data' => $member->fresh()->load(['package', 'trainer', 'gym'])->toApi()]);
    }

    /**
     * Deactivate a member and remove them from the door device.
     */
    public function deactivate(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $member->status = 'inactive';
        $member->save();
        $this->access->refreshMember($member);
        $this->activity->log($request->user(), 'member.deactivated', 'Deactivated '.$member->name, 'member', $member->id);

        return response()->json(['data' => $member->fresh()->load(['package', 'trainer', 'gym'])->toApi()]);
    }

    /**
     * Freeze a membership and push the due date forward.
     */
    public function freeze(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
        $member->status = 'frozen';
        $member->freeze_starts_on = today()->toDateString();
        $member->freeze_ends_on = today()->addDays((int) $data['days'])->toDateString();
        $member->freeze_days_total = (int) $member->freeze_days_total + (int) $data['days'];
        if ($member->due_date) {
            $member->due_date = $member->due_date->addDays((int) $data['days'])->toDateString();
        }
        $member->save();
        $this->access->refreshMember($member);

        return response()->json(['data' => $member->fresh()->load(['package', 'trainer', 'gym'])->toApi()]);
    }

    /**
     * End a freeze early.
     */
    public function unfreeze(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $member->status = 'active';
        $member->freeze_starts_on = null;
        $member->freeze_ends_on = null;
        $member->save();
        $this->access->refreshMember($member);

        return response()->json(['data' => $member->fresh()->load(['package', 'trainer', 'gym'])->toApi()]);
    }

    /**
     * Remove a member and the fees and history tied to them.
     */
    public function destroy(Request $request, Member $member)
    {
        $this->owns($request, $member);
        $this->activity->log($request->user(), 'member.deleted', 'Deleted '.$member->name, 'member', $member->id);
        $member->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function owns(Request $request, Member $member): void
    {
        abort_unless((int) $member->gym_id === $this->gymId($request), 404);
        $user = $this->actor($request);
        if ($user->role && ! $user->role->sees_all_branches) {
            abort_unless((int) $member->branch_id === (int) $user->branch_id, 404);
        }
    }

    private function gender(?string $value): ?string
    {
        return match (strtolower((string) $value)) {
            'm', 'male' => 'male',
            'f', 'female' => 'female',
            '', null => null,
            default => 'other',
        };
    }
}
