<?php

namespace Database\Seeders;

use App\Models\AttendanceLog;
use App\Models\BankAccount;
use App\Models\Device;
use App\Models\Member;
use App\Models\Package;
use App\Models\Plan;
use App\Models\User;
use App\Models\Visitor;
use App\Services\GymProvisioner;
use App\Services\MemberAccess;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        PermissionCatalog::sync();

        $desk = Plan::query()->updateOrCreate(['slug' => 'desk'], [
            'name' => 'Desk',
            'max_branches' => 2,
            'max_members' => 3000,
            'max_staff' => 25,
            'monthly_price' => 0,
            'description' => 'One or two branches. Billing is manual. No payment gateway.',
            'is_active' => true,
        ]);
        Plan::query()->updateOrCreate(['slug' => 'multi'], [
            'name' => 'Multi gym',
            'max_branches' => 10,
            'max_members' => 20000,
            'max_staff' => 100,
            'monthly_price' => 0,
            'description' => 'Several branches under one gym company.',
            'is_active' => true,
        ]);

        User::query()->updateOrCreate(['email' => 'owner@gymstack.test'], [
            'name' => 'GymStack Owner',
            'password' => 'GymStack@123',
            'is_platform' => true,
            'is_active' => true,
            'staff_type' => 'platform',
        ]);

        if (User::query()->where('email', 'admin@northside.test')->exists()) {
            return;
        }

        $made = app(GymProvisioner::class)->create([
            'name' => 'Northside Fitness',
            'city' => 'Islamabad',
            'phone' => '03001234567',
            'branch_name' => 'Gulberg',
            'plan_id' => $desk->id,
            'admin_name' => 'Northside Admin',
            'admin_email' => 'admin@northside.test',
            'admin_password' => 'Northside@123',
            'mark_paid' => true,
        ]);

        $gym = $made['gym'];
        $branch = $made['branch'];
        $roles = collect(app(GymProvisioner::class)->rolesFor($gym))->keyBy('slug');

        User::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'role_id' => $roles['operator']->id,
            'name' => 'Ayesha Desk',
            'email' => 'desk@northside.test',
            'password' => 'Northside@123',
            'staff_type' => 'operator',
            'phone' => '03007654321',
            'is_active' => true,
        ]);
        $trainer = User::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'role_id' => $roles['trainer']->id,
            'name' => 'Hassan Trainer',
            'email' => 'trainer@northside.test',
            'password' => 'Northside@123',
            'staff_type' => 'trainer',
            'gym_share_percent' => 40,
            'trainer_share_percent' => 60,
            'user_code' => 12,
            'is_active' => true,
        ]);

        $monthly = Package::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'name' => 'Monthly',
            'color' => '#1f6a4a',
            'package_type' => 'membership',
            'duration_type' => 'months',
            'duration_value' => 1,
            'fee' => 8000,
            'registration_fee' => 2000,
            'freezing_days' => 15,
        ]);
        Package::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'name' => 'Quarterly',
            'color' => '#c6f135',
            'package_type' => 'membership',
            'duration_type' => 'months',
            'duration_value' => 3,
            'fee' => 21000,
            'registration_fee' => 0,
            'freezing_days' => 30,
        ]);

        $member = Member::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'membership_no' => 'M-1001',
            'name' => 'Sara Khan',
            'gender' => 'female',
            'phone' => '03001112233',
            'joining_date' => today()->subMonth()->toDateString(),
            'status' => 'active',
            'package_id' => $monthly->id,
            'due_date' => today()->addDays(12)->toDateString(),
            'monthly_fee' => 8000,
            'trainer_id' => $trainer->id,
            'pay_token' => Str::random(40),
            'bio_fingerprint' => true,
        ]);
        Member::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'membership_no' => 'M-1002',
            'name' => 'Bilal Ahmed',
            'gender' => 'male',
            'phone' => '03004445566',
            'joining_date' => today()->subMonths(2)->toDateString(),
            'status' => 'active',
            'package_id' => $monthly->id,
            'due_date' => today()->subDays(3)->toDateString(),
            'monthly_fee' => 8000,
            'pay_token' => Str::random(40),
        ]);

        app(MemberAccess::class)->refreshGym($gym);

        Device::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'name' => 'Front door',
            'serial_number' => 'ZK-NORTHSIDE-01',
            'vendor' => 'zkteco',
            'protocol' => 'adms',
            'status' => 'unknown',
        ]);

        AttendanceLog::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'person_type' => 'member',
            'person_id' => $member->id,
            'punched_at' => now()->subHour(),
            'direction' => 'in',
            'source' => 'manual',
            'raw_pin' => $member->membership_no,
        ]);

        Visitor::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'name' => 'Walk-in Ali',
            'phone' => '03009876543',
            'visited_on' => today()->toDateString(),
            'visitor_type' => 'Day pass',
            'fee' => 500,
            'payment_mode' => 'cash',
        ]);

        BankAccount::query()->create([
            'gym_id' => $gym->id,
            'branch_id' => $branch->id,
            'bank_name' => 'HBL',
            'account_title' => 'Northside Fitness',
            'account_number' => '12345678901234',
        ]);
    }
}
