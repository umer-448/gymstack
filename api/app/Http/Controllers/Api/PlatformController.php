<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Gym;
use App\Models\GymSubscription;
use App\Models\Member;
use App\Models\Plan;
use App\Services\ActivityLogger;
use App\Services\GymProvisioner;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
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
    public function plans()
    {
        return response()->json([
            'data' => Plan::query()->orderBy('monthly_price')->get()->map->toApi()->values(),
        ]);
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
    public function gyms()
    {
        $gyms = Gym::query()->with('plan')->withCount('branches')->latest()->get();

        return response()->json([
            'data' => $gyms->map(function (Gym $gym) {
                $row = $gym->toApi();
                $row['branches_count'] = $gym->branches_count;
                $row['members_count'] = $gym->hasMany(Member::class)->count();

                return $row;
            })->values(),
        ]);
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
        ]);

        $made = $this->provisioner->create($data);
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

        return response()->json([
            'data' => [
                'gym' => $gym->toApi(),
                'branches' => $gym->branches->map->toApi()->values(),
                'subscriptions' => $gym->subscriptions->map->toApi()->values(),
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
        ]);

        foreach (['name', 'phone', 'email', 'city', 'address'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $gym->{$field} = $data[$field];
            }
        }
        if (array_key_exists('is_active', $data)) {
            $gym->is_active = (bool) $data['is_active'];
        }
        if (! empty($data['plan_id'])) {
            $gym->plan_id = $data['plan_id'];
        }
        if (! empty($data['license_ends_at'])) {
            $gym->license_ends_at = $data['license_ends_at'];
            GymSubscription::query()->create([
                'gym_id' => $gym->id,
                'plan_id' => $gym->plan_id,
                'status' => 'active',
                'starts_on' => today()->toDateString(),
                'ends_on' => $data['license_ends_at'],
                'amount' => $data['amount'] ?? 0,
                'paid_on' => ($data['mark_paid'] ?? false) ? today()->toDateString() : null,
                'notes' => $data['notes'] ?? 'License updated from the platform.',
            ]);
        }
        if (array_key_exists('lock_defaulters', $data)) {
            $gym->lock_defaulters = (bool) $data['lock_defaulters'];
        }
        $gym->save();

        return response()->json(['data' => $gym->fresh('plan')->toApi()]);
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
