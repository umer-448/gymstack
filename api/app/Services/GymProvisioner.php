<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Gym;
use App\Models\GymSubscription;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GymProvisioner
{
    public function create(array $input): array
    {
        return DB::transaction(function () use ($input) {
            PermissionCatalog::sync();

            $plan = null;
            if (! empty($input['plan_id'])) {
                $plan = Plan::query()->find($input['plan_id']);
                if (! $plan) {
                    throw ValidationException::withMessages(['plan_id' => 'Plan not found.']);
                }
            }

            $slug = $this->uniqueSlug($input['name']);
            $starts = today();
            $ends = today()->addYear();

            $gym = Gym::query()->create([
                'plan_id' => $plan?->id,
                'name' => $input['name'],
                'slug' => $slug,
                'phone' => $input['phone'] ?? null,
                'email' => $input['email'] ?? null,
                'city' => $input['city'] ?? null,
                'address' => $input['address'] ?? null,
                'currency' => $input['currency'] ?? 'PKR',
                'timezone' => 'Asia/Karachi',
                'whatsapp_number' => $input['whatsapp_number'] ?? null,
                'lock_defaulters' => true,
                'is_active' => true,
                'license_starts_at' => $starts->toDateString(),
                'license_ends_at' => $ends->toDateString(),
                'settings' => [
                    'fee_message' => WhatsApp::FEE,
                    'welcome_message' => WhatsApp::WELCOME,
                ],
            ]);

            $branch = Branch::query()->create([
                'gym_id' => $gym->id,
                'name' => $input['branch_name'] ?? 'Main branch',
                'code' => $this->branchCode($input['name']),
                'phone' => $input['phone'] ?? null,
                'address' => $input['address'] ?? null,
                'visitor_fee' => $input['visitor_fee'] ?? 0,
                'lock_defaulters' => true,
                'is_active' => true,
                'invoice_name' => $input['name'],
                'opens_at' => '06:00',
                'closes_at' => '23:00',
            ]);

            if ($plan) {
                GymSubscription::query()->create([
                    'gym_id' => $gym->id,
                    'plan_id' => $plan->id,
                    'status' => 'active',
                    'starts_on' => $starts->toDateString(),
                    'ends_on' => $ends->toDateString(),
                    'amount' => $plan->monthly_price,
                    'paid_on' => $input['mark_paid'] ?? false ? $starts->toDateString() : null,
                    'notes' => 'Opened from the platform. Billing stays manual. No payment gateway is attached.',
                ]);
            }

            $roles = $this->rolesFor($gym);
            $adminRole = $roles['admin'];

            $admin = User::query()->create([
                'gym_id' => $gym->id,
                'branch_id' => $branch->id,
                'role_id' => $adminRole->id,
                'name' => $input['admin_name'],
                'email' => $input['admin_email'],
                'phone' => $input['admin_phone'] ?? null,
                'password' => $input['admin_password'],
                'staff_type' => 'admin',
                'is_active' => true,
                'is_platform' => false,
                'user_code' => 1,
            ]);

            return ['gym' => $gym->load('plan'), 'branch' => $branch, 'admin' => $admin->load('role.permissions', 'gym', 'branch')];
        });
    }

    public function rolesFor(Gym $gym): array
    {
        PermissionCatalog::sync();
        $made = [];
        foreach (PermissionCatalog::templates() as $slug => $template) {
            $role = Role::query()->updateOrCreate(
                ['gym_id' => $gym->id, 'slug' => $slug],
                [
                    'name' => $template['name'],
                    'description' => $template['description'],
                    'is_system' => true,
                    'sees_all_branches' => $template['sees_all_branches'],
                ],
            );
            $ids = Permission::query()->whereIn('key', $template['permissions'])->pluck('id');
            $role->permissions()->sync($ids);
            $made[$slug] = $role;
        }

        return $made;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'gym';
        $slug = $base;
        $i = 2;
        while (Gym::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    public function branchCodeFor(string $name): string
    {
        return $this->branchCode($name);
    }

    private function branchCode(string $name): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?: 'GYM', 0, 4));
        do {
            $code = $prefix.random_int(100, 999);
        } while (Branch::query()->where('code', $code)->exists());

        return $code;
    }
}
