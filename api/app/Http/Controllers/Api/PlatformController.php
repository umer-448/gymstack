<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Fee;
use App\Models\Gym;
use App\Models\GymSubscription;
use App\Models\Member;
use App\Models\Plan;
use App\Models\User;
use App\Models\Visitor;
use App\Services\ActivityLogger;
use App\Services\GymProvisioner;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

#[Group('Platform', weight: 1)]
class PlatformController extends Controller
{
    public function __construct(
        private readonly GymProvisioner $provisioner,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * List subscription plans. Price is recorded only. No card gateway is used.
     */
    public function plans(Request $request)
    {
        return response()->json($this->pagePayload(
            Plan::query()->orderBy('monthly_price'),
            $request,
            fn (Plan $plan) => $plan->toApi(),
        ));
    }

    /**
     * Create or update a plan.
     */
    public function savePlan(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'max_members' => ['required', 'integer', 'min:1'],
            'max_staff' => ['required', 'integer', 'min:1'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $plan = isset($data['id']) ? Plan::query()->findOrFail($data['id']) : new Plan(['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4))]);
        $plan->fill([
            'name' => $data['name'],
            'max_branches' => $data['max_branches'],
            'max_members' => $data['max_members'],
            'max_staff' => $data['max_staff'],
            'monthly_price' => $data['monthly_price'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
        if (! $plan->slug) {
            $plan->slug = Str::slug($data['name']).'-'.Str::lower(Str::random(4));
        }
        $plan->save();

        return response()->json(['data' => $plan->toApi()]);
    }

    /**
     * Gyms on this platform.
     */
    public function gyms(Request $request)
    {
        return response()->json($this->pagePayload(
            Gym::query()->with('plan')->withCount('branches')->latest(),
            $request,
            function (Gym $gym) {
                $row = $gym->toApi();
                $row['branches_count'] = $gym->branches_count;
                $row['members_count'] = $gym->hasMany(Member::class)->count();

                return $row;
            },
        ));
    }

    /**
     * Open a gym, its first branch, and an admin user.
     */
    public function storeGym(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:160'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'admin_name' => ['required', 'string', 'max:160'],
            'admin_email' => ['required', 'email', 'unique:users,email'],
            'admin_password' => ['required', 'string', 'min:8'],
            'admin_phone' => ['nullable', 'string', 'max:40'],
            'mark_paid' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        $data['mark_paid'] = $request->boolean('mark_paid');
        $made = $this->provisioner->create($data);
        if ($request->exists('is_active')) {
            $made['gym']->is_active = $request->boolean('is_active');
        }
        if ($request->hasFile('logo')) {
            $made['gym']->logo_path = $request->file('logo')->store('logos', 'public');
        }
        if ($made['gym']->isDirty()) {
            $made['gym']->save();
        }
        $made['gym']->refresh();
        $this->activity->log($request->user(), 'gym.created', 'Opened gym '.$made['gym']->name, 'gym', $made['gym']->id);

        return response()->json([
            'data' => [
                'gym' => $made['gym']->toApi(),
                'branch' => $made['branch']->toApi(),
                'admin' => $made['admin']->toApi(),
            ],
        ], 201);
    }

    /**
     * Gym detail with branches and license history.
     */
    public function showGym(Gym $gym)
    {
        $gym->load('plan', 'branches', 'subscriptions.plan');

        $admin = $this->gymAdmin($gym);

        return response()->json([
            'data' => [
                'gym' => $gym->toApi(),
                'branches' => $gym->branches->map->toApi()->values(),
                'subscriptions' => $gym->subscriptions->map->toApi()->values(),
                'admin' => $admin?->toApi(),
                'finance' => $this->gymFinance($gym),
            ],
        ]);
    }

    /**
     * Renew or suspend a gym license. Payment is marked manually.
     */
    public function updateGym(Request $request, Gym $gym)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'license_ends_at' => ['nullable', 'date'],
            'mark_paid' => ['nullable', 'boolean'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'lock_defaulters' => ['nullable', 'boolean'],
            'admin_name' => ['nullable', 'string', 'max:160'],
            'admin_email' => ['nullable', 'email'],
            'admin_password' => ['nullable', 'string', 'min:8'],
            'admin_phone' => ['nullable', 'string', 'max:40'],
            'logo' => ['nullable', 'image', 'max:4096'],
        ]);

        foreach (['name', 'phone', 'email', 'city', 'address'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $gym->{$field} = $data[$field];
            }
        }
        if ($request->exists('is_active')) {
            $gym->is_active = $request->boolean('is_active');
        }
        if (! empty($data['plan_id'])) {
            $gym->plan_id = $data['plan_id'];
        }
        if (! empty($data['license_ends_at'])) {
            $next = Carbon::parse($data['license_ends_at'])->toDateString();
            $changed = $gym->license_ends_at?->toDateString() !== $next;
            $gym->license_ends_at = $next;
            if ($changed || $request->boolean('mark_paid') || $request->filled('amount')) {
                GymSubscription::query()->create([
                    'gym_id' => $gym->id,
                    'plan_id' => $gym->plan_id,
                    'status' => 'active',
                    'starts_on' => today()->toDateString(),
                    'ends_on' => $next,
                    'amount' => $data['amount'] ?? 0,
                    'paid_on' => $request->boolean('mark_paid') ? today()->toDateString() : null,
                    'notes' => $data['notes'] ?? 'License updated from the platform.',
                ]);
            }
        }
        if ($request->exists('lock_defaulters')) {
            $gym->lock_defaulters = $request->boolean('lock_defaulters');
        }
        if ($request->hasFile('logo')) {
            $gym->logo_path = $request->file('logo')->store('logos', 'public');
        }
        $gym->save();
        $this->saveAdmin($gym, $data);

        return response()->json(['data' => $gym->fresh('plan')->toApi()]);
    }

    /**
     * Money collected this month and dues still open, for every gym.
     */
    public function overview(Request $request)
    {
        $gyms = Gym::query()->with('plan')->withCount('branches')->orderBy('name')->get();
        $rows = $gyms->map(fn (Gym $gym) => array_merge([
            'id' => $gym->id,
            'name' => $gym->name,
            'city' => $gym->city,
            'is_active' => $gym->is_active,
            'logo_url' => $gym->toApi()['logo_url'],
            'plan' => $gym->plan?->name,
            'plan_price' => (float) ($gym->plan->monthly_price ?? 0),
            'branches' => $gym->branches_count,
            'license_ends_at' => $gym->license_ends_at?->toDateString(),
        ], $this->gymFinance($gym)));
        $perPage = $this->perPage($request);
        $total = $rows->count();
        $last = max(1, (int) ceil($total / $perPage));
        $page = min($last, max(1, (int) $request->input('page', 1)));

        return response()->json(['data' => [
            'gyms' => $total,
            'active_gyms' => $gyms->where('is_active', true)->count(),
            'fees_this_month' => round((float) $rows->sum('fees_this_month'), 2),
            'outstanding' => round((float) $rows->sum('outstanding'), 2),
            'rows' => $rows->forPage($page, $perPage)->values(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $last,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total === 0 ? null : (($page - 1) * $perPage) + 1,
                'to' => $total === 0 ? null : min($total, $page * $perPage),
            ],
        ]]);
    }

    public function storeBranch(Request $request, Gym $gym)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'visitor_fee' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $gym->loadMissing('plan');
        if ($gym->plan && $gym->branches()->count() >= $gym->plan->max_branches) {
            abort(422, 'This plan has no room for another branch.');
        }
        $branch = Branch::query()->create([
            'gym_id' => $gym->id,
            'name' => $data['name'],
            'code' => $this->provisioner->branchCodeFor($data['name']),
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'visitor_fee' => $data['visitor_fee'] ?? 0,
            'lock_defaulters' => true,
            'is_active' => $request->exists('is_active') ? $request->boolean('is_active') : true,
            'invoice_name' => $gym->name,
            'opens_at' => '06:00',
            'closes_at' => '23:00',
        ]);

        return response()->json(['data' => $branch->toApi()], 201);
    }

    public function updateBranch(Request $request, Gym $gym, Branch $branch)
    {
        abort_unless((int) $branch->gym_id === (int) $gym->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'visitor_fee' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $branch->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'visitor_fee' => $data['visitor_fee'] ?? $branch->visitor_fee,
            'is_active' => $request->exists('is_active') ? $request->boolean('is_active') : $branch->is_active,
        ]);
        $branch->save();

        return response()->json(['data' => $branch->toApi()]);
    }

    public function destroyBranch(Gym $gym, Branch $branch)
    {
        abort_unless((int) $branch->gym_id === (int) $gym->id, 404);
        abort_if($gym->branches()->count() <= 1, 422, 'A gym needs at least one branch.');
        $branch->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function gymAdmin(Gym $gym): ?User
    {
        return User::query()->where('gym_id', $gym->id)->where('staff_type', 'admin')->orderBy('id')->first();
    }

    private function saveAdmin(Gym $gym, array $data): void
    {
        $admin = $this->gymAdmin($gym);
        if (! $admin || empty($data['admin_name'])) {
            return;
        }
        if (User::query()->where('email', $data['admin_email'] ?? $admin->email)->whereKeyNot($admin->id)->exists()) {
            abort(422, 'That admin email is already used.');
        }
        $admin->name = $data['admin_name'];
        $admin->email = $data['admin_email'] ?? $admin->email;
        $admin->phone = $data['admin_phone'] ?? $admin->phone;
        if (! empty($data['admin_password'])) {
            $admin->password = $data['admin_password'];
        }
        $admin->save();
    }

    private function gymFinance(Gym $gym): array
    {
        $start = now()->startOfMonth();
        $today = today()->toDateString();

        return [
            'members' => Member::query()->where('gym_id', $gym->id)->count(),
            'defaulters' => Member::query()->where('gym_id', $gym->id)->where('status', 'active')->whereDate('due_date', '<', $today)->count(),
            'fees_this_month' => round((float) Fee::query()->where('gym_id', $gym->id)->where('status', 'paid')->where('paid_at', '>=', $start)->sum('net_amount'), 2),
            'outstanding' => round((float) Member::query()->where('gym_id', $gym->id)->where('status', 'active')->whereDate('due_date', '<', $today)->sum('monthly_fee'), 2),
            'visitor_fees_this_month' => round((float) Visitor::query()->where('gym_id', $gym->id)->whereDate('visited_on', '>=', $start->toDateString())->sum('fee'), 2),
        ];
    }

    /**
     * Remove a gym and the members, staff, and fees that belong to it.
     */
    public function destroyGym(Request $request, Gym $gym)
    {
        $this->activity->log($request->user(), 'gym.deleted', 'Deleted gym '.$gym->name, 'gym', $gym->id);
        $gym->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Remove a plan that no gym is using.
     */
    public function destroyPlan(Plan $plan)
    {
        abort_if(Gym::query()->where('plan_id', $plan->id)->exists(), 422, 'This plan is still used by a gym.');
        $plan->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
