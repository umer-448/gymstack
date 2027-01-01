<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\InteractsWithGym;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AttendanceLog;
use App\Models\BankAccount;
use App\Models\Device;
use App\Models\Enquiry;
use App\Models\Fee;
use App\Models\Member;
use App\Models\MemberRequest;
use App\Models\Package;
use App\Models\Permission;
use App\Models\PettyEntry;
use App\Models\Role;
use App\Models\TrainingService;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AttendanceRecorder;
use App\Services\FeeCollector;
use App\Services\GymProvisioner;
use App\Services\MemberAccess;
use App\Support\PermissionCatalog;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

#[Group('Gym desk', weight: 4)]
class OpsController extends Controller
{
    use InteractsWithGym;

    public function __construct(
        private readonly AttendanceRecorder $attendance,
        private readonly MemberAccess $access,
        private readonly GymProvisioner $provisioner,
    ) {}

    /**
     * Counts for the gym desk: members, dues, check-ins, and today's money.
     */
    public function dashboard(Request $request)
    {
        $gymId = $this->gymId($request);
        $today = today()->toDateString();
        $monthStart = now()->startOfMonth();

        return response()->json(['data' => [
            'active_members' => Member::query()->where('gym_id', $gymId)->where('status', 'active')->count(),
            'frozen_members' => Member::query()->where('gym_id', $gymId)->where('status', 'frozen')->count(),
            'inactive_members' => Member::query()->where('gym_id', $gymId)->where('status', 'inactive')->count(),
            'defaulters' => Member::query()->where('gym_id', $gymId)->where('status', 'active')->whereDate('due_date', '<', $today)->count(),
            'checkins_today' => AttendanceLog::query()->where('gym_id', $gymId)->whereDate('punched_at', $today)->where('direction', 'in')->count(),
            'fees_this_month' => (float) Fee::query()->where('gym_id', $gymId)->where('status', 'paid')->where('paid_at', '>=', $monthStart)->sum('net_amount'),
            'visitors_today' => Visitor::query()->where('gym_id', $gymId)->whereDate('visited_on', $today)->count(),
            'pending_requests' => MemberRequest::query()->where('gym_id', $gymId)->where('status', 'pending')->count(),
            'upcoming_dues' => Member::query()->where('gym_id', $gymId)->where('status', 'active')->whereBetween('due_date', [$today, today()->addDays(7)->toDateString()])->count(),
        ]]);
    }

    /**
     * Named reports: defaulters, upcoming, new-members, check-ins, daily-closing, sales, billing.
     */
    public function report(Request $request, string $report)
    {
        $gymId = $this->gymId($request);
        $from = $request->date('from') ?? today()->startOfMonth();
        $to = $request->date('to') ?? today();

        $data = match ($report) {
            'defaulters' => Member::query()->with('package')->where('gym_id', $gymId)->where('status', 'active')->whereDate('due_date', '<', today())->orderBy('due_date')->limit(500)->get()->map->toApi()->values(),
            'upcoming' => Member::query()->with('package')->where('gym_id', $gymId)->where('status', 'active')->whereBetween('due_date', [today()->toDateString(), today()->addDays((int) $request->input('days', 7))->toDateString()])->orderBy('due_date')->limit(500)->get()->map->toApi()->values(),
            'new-members' => Member::query()->with('package')->where('gym_id', $gymId)->whereBetween('joining_date', [$from->toDateString(), $to->toDateString()])->latest('joining_date')->limit(500)->get()->map->toApi()->values(),
            'check-ins' => AttendanceLog::query()->with('device')->where('gym_id', $gymId)->whereBetween('punched_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->latest('punched_at')->limit(500)->get()->map->toApi()->values(),
            'sales' => Fee::query()->with('package')->where('gym_id', $gymId)->where('status', 'paid')->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get()->groupBy(fn (Fee $fee) => $fee->package?->name ?? 'No package')->map(fn ($rows, $name) => [
                'package' => $name,
                'count' => $rows->count(),
                'amount' => round((float) $rows->sum('net_amount'), 2),
            ])->values(),
            'billing' => Fee::query()->with(['member', 'package', 'collector'])->where('gym_id', $gymId)->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->latest('paid_at')->limit(500)->get()->map->toApi()->values(),
            'daily-closing' => $this->dailyClosing($gymId, $from->toDateString()),
            default => abort(404, 'Unknown report.'),
        };

        return response()->json(['data' => $data]);
    }

    public function packages(Request $request)
    {
        return response()->json($this->pagePayload(
            Package::query()->where('gym_id', $this->gymId($request))->orderBy('name'),
            $request,
            fn (Package $row) => $row->toApi(),
        ));
    }

    public function savePackage(Request $request)
    {
        $gymId = $this->gymId($request);
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'color' => ['nullable', 'string', 'max:16'],
            'package_type' => ['nullable', 'in:membership,training,day_pass'],
            'duration_type' => ['required', 'in:days,weeks,months'],
            'duration_value' => ['required', 'integer', 'min:1'],
            'fee' => ['required', 'numeric', 'min:0'],
            'registration_fee' => ['nullable', 'numeric', 'min:0'],
            'freezing_days' => ['nullable', 'integer', 'min:0'],
            'member_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $package = isset($data['id'])
            ? Package::query()->where('gym_id', $gymId)->findOrFail($data['id'])
            : new Package(['gym_id' => $gymId, 'branch_id' => $branch->id]);
        $package->fill([
            'name' => $data['name'],
            'color' => $data['color'] ?? '#1f6a4a',
            'package_type' => $data['package_type'] ?? 'membership',
            'duration_type' => $data['duration_type'],
            'duration_value' => $data['duration_value'],
            'fee' => $data['fee'],
            'registration_fee' => $data['registration_fee'] ?? 0,
            'freezing_days' => $data['freezing_days'] ?? 0,
            'member_limit' => $data['member_limit'] ?? 1,
            'is_active' => $data['is_active'] ?? true,
        ]);
        $package->save();

        return response()->json(['data' => $package->toApi()], $request->filled('id') ? 200 : 201);
    }

    public function visitors(Request $request)
    {
        return response()->json($this->pagePayload(
            Visitor::query()->where('gym_id', $this->gymId($request))->latest('visited_on'),
            $request,
            fn (Visitor $row) => $row->toApi(),
        ));
    }

    public function saveVisitor(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'gender' => ['nullable', 'string'],
            'visited_on' => ['nullable', 'date'],
            'visitor_type' => ['nullable', 'string', 'max:80'],
            'fee' => ['nullable', 'numeric', 'min:0'],
            'payment_mode' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string'],
        ]);
        $visitor = isset($data['id'])
            ? Visitor::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new Visitor(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id, 'created_by' => $request->user()->id]);
        $visitor->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'] ?? null,
            'visited_on' => $data['visited_on'] ?? $visitor->visited_on ?? today()->toDateString(),
            'visitor_type' => $data['visitor_type'] ?? 'Day pass',
            'fee' => $data['fee'] ?? $visitor->fee ?? $branch->visitor_fee,
            'payment_mode' => $data['payment_mode'] ?? $visitor->payment_mode ?? 'cash',
            'notes' => $data['notes'] ?? null,
        ]);
        $visitor->save();

        return response()->json(['data' => $visitor->toApi()], $request->filled('id') ? 200 : 201);
    }

    public function enquiries(Request $request)
    {
        return response()->json($this->pagePayload(
            Enquiry::query()->where('gym_id', $this->gymId($request))->latest(),
            $request,
            fn (Enquiry $row) => $row->toApi(),
        ));
    }

    public function saveEnquiry(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'source' => ['nullable', 'string', 'max:80'],
            'interest' => ['nullable', 'string', 'max:160'],
            'status' => ['nullable', 'in:new,contacted,converted,lost'],
            'follow_up_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);
        $row = isset($data['id'])
            ? Enquiry::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new Enquiry(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id]);
        $row->fill($data);
        $row->save();

        return response()->json(['data' => $row->toApi()]);
    }

    public function requests(Request $request)
    {
        return response()->json($this->pagePayload(
            MemberRequest::query()->with('member')->where('gym_id', $this->gymId($request))->latest(),
            $request,
            fn (MemberRequest $row) => $row->toApi(),
        ));
    }

    public function reviewRequest(Request $request, MemberRequest $memberRequest)
    {
        abort_unless((int) $memberRequest->gym_id === $this->gymId($request), 404);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string'],
        ]);
        $memberRequest->status = $data['status'];
        $memberRequest->review_note = $data['review_note'] ?? null;
        $memberRequest->reviewed_by = $request->user()->id;
        $memberRequest->save();

        if ($data['status'] === 'approved' && $memberRequest->type === 'fee_proof' && $memberRequest->member_id) {
            $member = Member::query()->find($memberRequest->member_id);
            if ($member) {
                app(FeeCollector::class)->collect($request->user(), $member, [
                    'kind' => 'subscription',
                    'amount' => $memberRequest->amount,
                    'payment_mode' => 'online',
                    'note' => 'Approved payment proof #'.$memberRequest->id,
                ]);
            }
        }

        return response()->json(['data' => $memberRequest->fresh('member')->toApi()]);
    }

    public function services(Request $request)
    {
        return response()->json($this->pagePayload(
            TrainingService::query()->with('trainers')->where('gym_id', $this->gymId($request))->orderBy('name'),
            $request,
            fn (TrainingService $row) => $row->toApi(),
        ));
    }

    public function saveService(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['nullable', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
            'trainer_ids' => ['nullable', 'array'],
            'trainer_ids.*' => ['integer'],
        ]);
        $row = isset($data['id'])
            ? TrainingService::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new TrainingService(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id]);
        $row->fill([
            'name' => $data['name'],
            'type' => $data['type'] ?? 'personal',
            'is_active' => $data['is_active'] ?? true,
        ]);
        $row->save();
        if (isset($data['trainer_ids'])) {
            $ids = User::query()->where('gym_id', $branch->gym_id)->whereIn('id', $data['trainer_ids'])->pluck('id');
            $row->trainers()->sync($ids);
        }

        return response()->json(['data' => $row->load('trainers')->toApi()]);
    }

    public function sessions(Request $request)
    {
        return response()->json($this->pagePayload(
            TrainingSession::query()->with(['member', 'trainer', 'service'])->where('gym_id', $this->gymId($request))->latest('scheduled_at'),
            $request,
            fn (TrainingSession $row) => $row->toApi(),
        ));
    }

    public function saveSession(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'member_id' => ['required', 'integer'],
            'trainer_id' => ['nullable', 'integer'],
            'training_service_id' => ['nullable', 'integer'],
            'scheduled_at' => ['required', 'date'],
            'status' => ['nullable', 'in:scheduled,present,absent,cancelled'],
            'notes' => ['nullable', 'string'],
        ]);
        Member::query()->where('gym_id', $branch->gym_id)->findOrFail($data['member_id']);
        $row = isset($data['id'])
            ? TrainingSession::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new TrainingSession(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id]);
        $row->fill($data);
        $row->status = $data['status'] ?? $row->status ?? 'scheduled';
        $row->save();

        return response()->json(['data' => $row->load(['member', 'trainer', 'service'])->toApi()]);
    }

    public function users(Request $request)
    {
        return response()->json($this->pagePayload(
            User::query()->with('role')->where('gym_id', $this->gymId($request))->orderBy('name'),
            $request,
            fn (User $row) => $row->toApi(),
        ));
    }

    public function saveUser(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'min:8'],
            'role_id' => ['required', 'integer'],
            'staff_type' => ['nullable', 'string', 'max:40'],
            'gym_share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'trainer_share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'salary' => ['nullable', 'numeric', 'min:0'],
            'has_petty_cash' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'card_no' => ['nullable', 'string', 'max:40'],
        ]);
        $role = Role::query()->where('gym_id', $branch->gym_id)->findOrFail($data['role_id']);
        $user = isset($data['id'])
            ? User::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new User(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id]);
        if (User::query()->where('email', $data['email'])->where('id', '!=', $user->id ?? 0)->exists()) {
            abort(422, 'Email is already in use.');
        }
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role_id' => $role->id,
            'staff_type' => $data['staff_type'] ?? $role->slug,
            'gym_share_percent' => $data['gym_share_percent'] ?? null,
            'trainer_share_percent' => $data['trainer_share_percent'] ?? null,
            'salary' => $data['salary'] ?? null,
            'has_petty_cash' => (bool) ($data['has_petty_cash'] ?? false),
            'is_active' => $data['is_active'] ?? true,
            'card_no' => $data['card_no'] ?? null,
        ]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        } elseif (! $user->exists) {
            abort(422, 'Password is required for a new user.');
        }
        $user->save();

        return response()->json(['data' => $user->load('role')->toApi()]);
    }

    public function roles(Request $request)
    {
        $gymId = $this->gymId($request);
        $this->provisioner->rolesFor($request->user()->gym);
        $payload = $this->pagePayload(
            Role::query()->with('permissions')->where('gym_id', $gymId)->orderBy('name'),
            $request,
            fn (Role $row) => $row->toApi(),
        );
        $payload['catalog'] = PermissionCatalog::all();

        return response()->json($payload);
    }

    public function saveRole(Request $request)
    {
        $gymId = $this->gymId($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'sees_all_branches' => ['nullable', 'boolean'],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string'],
        ]);
        $slug = $data['slug'] ?? str($data['name'])->slug()->toString();
        $role = isset($data['id'])
            ? Role::query()->where('gym_id', $gymId)->findOrFail($data['id'])
            : new Role(['gym_id' => $gymId, 'slug' => $slug]);
        $role->fill([
            'name' => $data['name'],
            'slug' => $role->exists ? $role->slug : $slug,
            'description' => $data['description'] ?? null,
            'sees_all_branches' => (bool) ($data['sees_all_branches'] ?? false),
        ]);
        $role->save();
        $ids = Permission::query()->whereIn('key', $data['permissions'])->pluck('id');
        $role->permissions()->sync($ids);

        return response()->json(['data' => $role->load('permissions')->toApi()]);
    }

    public function petty(Request $request)
    {
        return response()->json($this->pagePayload(
            PettyEntry::query()->with('user')->where('gym_id', $this->gymId($request))->latest('spent_on'),
            $request,
            fn (PettyEntry $row) => $row->toApi(),
        ));
    }

    public function savePetty(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'direction' => ['required', 'in:in,out'],
            'category' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string'],
            'spent_on' => ['nullable', 'date'],
        ]);
        $staff = User::query()->where('gym_id', $branch->gym_id)->findOrFail($data['user_id']);
        $entry = PettyEntry::query()->create([
            'gym_id' => $branch->gym_id,
            'branch_id' => $branch->id,
            'user_id' => $staff->id,
            'direction' => $data['direction'],
            'category' => $data['category'] ?? 'general',
            'amount' => $data['amount'],
            'note' => $data['note'] ?? null,
            'spent_on' => $data['spent_on'] ?? today()->toDateString(),
        ]);
        $delta = $data['direction'] === 'in' ? (float) $data['amount'] : -1 * (float) $data['amount'];
        $staff->petty_cash_balance = round((float) $staff->petty_cash_balance + $delta, 2);
        $staff->has_petty_cash = true;
        $staff->save();

        return response()->json(['data' => $entry->load('user')->toApi()], 201);
    }

    public function banks(Request $request)
    {
        return response()->json($this->pagePayload(
            BankAccount::query()->where('gym_id', $this->gymId($request))->orderBy('bank_name'),
            $request,
            fn (BankAccount $row) => $row->toApi(),
        ));
    }

    public function saveBank(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_title' => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $row = isset($data['id'])
            ? BankAccount::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new BankAccount(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id]);
        $row->fill([
            'bank_name' => $data['bank_name'],
            'account_title' => $data['account_title'],
            'account_number' => $data['account_number'],
            'is_active' => $data['is_active'] ?? true,
        ]);
        $row->save();

        return response()->json(['data' => $row->toApi()]);
    }

    public function devices(Request $request)
    {
        return response()->json($this->pagePayload(
            Device::query()->where('gym_id', $this->gymId($request))->orderBy('name'),
            $request,
            fn (Device $row) => $row->toApi(),
        ));
    }

    public function saveDevice(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'serial_number' => ['required', 'string', 'max:80'],
            'ip_address' => ['nullable', 'string', 'max:45'],
        ]);
        $row = isset($data['id'])
            ? Device::query()->where('gym_id', $branch->gym_id)->findOrFail($data['id'])
            : new Device(['gym_id' => $branch->gym_id, 'branch_id' => $branch->id, 'vendor' => 'zkteco', 'protocol' => 'adms']);
        if (Device::query()->where('serial_number', $data['serial_number'])->where('id', '!=', $row->id ?? 0)->exists()) {
            abort(422, 'This device serial is already registered.');
        }
        $row->fill([
            'name' => $data['name'],
            'serial_number' => $data['serial_number'],
            'ip_address' => $data['ip_address'] ?? null,
        ]);
        $row->save();

        return response()->json(['data' => $row->toApi()]);
    }

    public function attendance(Request $request)
    {
        $query = AttendanceLog::query()->with('device')->where('gym_id', $this->gymId($request));
        if ($request->filled('on')) {
            $query->whereDate('punched_at', $request->date('on'));
        }

        return response()->json($this->pagePayload(
            $query->latest('punched_at'),
            $request,
            fn (AttendanceLog $row) => $row->toApi(),
        ));
    }

    public function markAttendance(Request $request)
    {
        $branch = $this->branchFor($request);
        $data = $request->validate([
            'member_id' => ['nullable', 'integer'],
            'direction' => ['nullable', 'in:in,out'],
            'punched_at' => ['nullable', 'date'],
        ]);
        $member = Member::query()->where('gym_id', $branch->gym_id)->findOrFail($data['member_id']);
        $log = $this->attendance->punch(
            gymId: $branch->gym_id,
            branchId: $branch->id,
            at: isset($data['punched_at']) ? Carbon::parse($data['punched_at']) : now(),
            direction: $data['direction'] ?? 'in',
            source: 'manual',
            pin: $member->membership_no,
            memberId: $member->id,
        );

        return response()->json(['data' => $log->toApi()], 201);
    }

    public function settings(Request $request)
    {
        $user = $this->actor($request);
        $user->gym->load('branches');

        return response()->json(['data' => [
            'gym' => $user->gym->toApi(),
            'branches' => $user->gym->branches->map->toApi()->values(),
        ]]);
    }

    public function saveSettings(Request $request)
    {
        $user = $this->actor($request);
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'whatsapp_number' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string'],
            'lock_defaulters' => ['nullable', 'boolean'],
            'fee_message' => ['nullable', 'string'],
            'welcome_message' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'branch_name' => ['nullable', 'string'],
            'visitor_fee' => ['nullable', 'numeric', 'min:0'],
            'branch_lock_defaulters' => ['nullable', 'boolean'],
            'opens_at' => ['nullable', 'date_format:H:i'],
            'closes_at' => ['nullable', 'date_format:H:i'],
            'invoice_name' => ['nullable', 'string'],
            'invoice_phone' => ['nullable', 'string'],
            'invoice_address' => ['nullable', 'string'],
        ]);
        $gym = $user->gym;
        $settings = $gym->settings ?? [];
        if (isset($data['fee_message'])) {
            $settings['fee_message'] = $data['fee_message'];
        }
        if (isset($data['welcome_message'])) {
            $settings['welcome_message'] = $data['welcome_message'];
        }
        $gym->fill([
            'phone' => $data['phone'] ?? $gym->phone,
            'whatsapp_number' => $data['whatsapp_number'] ?? $gym->whatsapp_number,
            'address' => $data['address'] ?? $gym->address,
            'city' => $data['city'] ?? $gym->city,
            'lock_defaulters' => $data['lock_defaulters'] ?? $gym->lock_defaulters,
            'settings' => $settings,
        ]);
        $gym->save();

        if (! empty($data['branch_id'])) {
            $branch = $gym->branches()->findOrFail($data['branch_id']);
            $branch->fill([
                'name' => $data['branch_name'] ?? $branch->name,
                'visitor_fee' => $data['visitor_fee'] ?? $branch->visitor_fee,
                'lock_defaulters' => $data['branch_lock_defaulters'] ?? $branch->lock_defaulters,
                'opens_at' => $data['opens_at'] ?? $branch->opens_at,
                'closes_at' => $data['closes_at'] ?? $branch->closes_at,
                'invoice_name' => $data['invoice_name'] ?? $branch->invoice_name,
                'invoice_phone' => $data['invoice_phone'] ?? $branch->invoice_phone,
                'invoice_address' => $data['invoice_address'] ?? $branch->invoice_address,
            ]);
            $branch->save();
        }

        return $this->settings($request);
    }

    public function activity(Request $request)
    {
        return response()->json($this->pagePayload(
            ActivityLog::query()->with('user')->where('gym_id', $this->gymId($request))->latest(),
            $request,
            fn (ActivityLog $row) => $row->toApi(),
        ));
    }

    public function destroyPackage(Request $request, Package $package)
    {
        return $this->drop($request, $package);
    }

    public function destroyVisitor(Request $request, Visitor $visitor)
    {
        return $this->drop($request, $visitor);
    }

    public function destroyEnquiry(Request $request, Enquiry $enquiry)
    {
        return $this->drop($request, $enquiry);
    }

    public function destroyService(Request $request, TrainingService $service)
    {
        return $this->drop($request, $service);
    }

    public function destroySession(Request $request, TrainingSession $trainingSession)
    {
        return $this->drop($request, $trainingSession);
    }

    public function destroyBank(Request $request, BankAccount $bank)
    {
        return $this->drop($request, $bank);
    }

    public function destroyDevice(Request $request, Device $device)
    {
        return $this->drop($request, $device);
    }

    public function destroyAttendance(Request $request, AttendanceLog $attendance)
    {
        return $this->drop($request, $attendance);
    }

    public function destroyPetty(Request $request, PettyEntry $petty)
    {
        abort_unless((int) $petty->gym_id === $this->gymId($request), 404);
        $staff = User::query()->find($petty->user_id);
        if ($staff) {
            $delta = $petty->direction === 'in' ? -1 * (float) $petty->amount : (float) $petty->amount;
            $staff->petty_cash_balance = round((float) $staff->petty_cash_balance + $delta, 2);
            $staff->save();
        }
        $petty->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function destroyUser(Request $request, User $staff)
    {
        abort_unless((int) $staff->gym_id === $this->gymId($request), 404);
        abort_if($staff->id === $request->user()->id, 422, 'You cannot delete your own login.');
        $staff->tokens()->delete();
        $staff->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function destroyRole(Request $request, Role $role)
    {
        abort_unless((int) $role->gym_id === $this->gymId($request), 404);
        abort_if($role->is_system, 422, 'System roles stay in place. Edit their permissions instead.');
        abort_if(User::query()->where('role_id', $role->id)->exists(), 422, 'This role is still assigned to staff.');
        $role->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function drop(Request $request, Package|Visitor|Enquiry|TrainingService|TrainingSession|BankAccount|Device|AttendanceLog $row)
    {
        abort_unless((int) $row->gym_id === $this->gymId($request), 404);
        $row->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function dailyClosing(int $gymId, string $day): array
    {
        $fees = (float) Fee::query()->where('gym_id', $gymId)->where('status', 'paid')->whereDate('paid_at', $day)->sum('net_amount');
        $visitors = (float) Visitor::query()->where('gym_id', $gymId)->whereDate('visited_on', $day)->sum('fee');
        $pettyIn = (float) PettyEntry::query()->where('gym_id', $gymId)->whereDate('spent_on', $day)->where('direction', 'in')->sum('amount');
        $pettyOut = (float) PettyEntry::query()->where('gym_id', $gymId)->whereDate('spent_on', $day)->where('direction', 'out')->sum('amount');
        $byMode = Fee::query()->where('gym_id', $gymId)->where('status', 'paid')->whereDate('paid_at', $day)
            ->select('payment_mode', DB::raw('sum(net_amount) as total'))
            ->groupBy('payment_mode')
            ->get()
            ->map(fn ($row) => ['mode' => $row->payment_mode, 'total' => (float) $row->total])
            ->values();

        return [
            'date' => $day,
            'fees' => round($fees, 2),
            'visitor_fees' => round($visitors, 2),
            'petty_in' => round($pettyIn, 2),
            'petty_out' => round($pettyOut, 2),
            'net' => round($fees + $visitors + $pettyIn - $pettyOut, 2),
            'by_mode' => $byMode,
        ];
    }
}
