<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Member;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GymStackFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_gym_desk_fee_lock_import_and_device_punch(): void
    {
        PermissionCatalog::sync();
        $plan = Plan::query()->create([
            'name' => 'Desk',
            'slug' => 'desk',
            'max_branches' => 2,
            'max_members' => 1000,
            'max_staff' => 10,
            'monthly_price' => 0,
            'is_active' => true,
        ]);
        $owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@gymstack.test',
            'password' => 'GymStack@123',
            'is_platform' => true,
            'is_active' => true,
            'staff_type' => 'platform',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@gymstack.test',
            'password' => 'GymStack@123',
        ])->assertOk();
        $token = $login->json('data.token');

        $created = $this->token($token)->postJson('/api/v1/platform/gyms', [
            'name' => 'Meta Desk',
            'city' => 'Islamabad',
            'plan_id' => $plan->id,
            'admin_name' => 'Salman',
            'admin_email' => 'admin@metadesk.test',
            'admin_password' => 'Northside@123',
        ])->assertCreated();
        $branchId = $created->json('data.branch.id');

        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@metadesk.test',
            'password' => 'Northside@123',
        ])->assertOk();
        $admin = $adminLogin->json('data.token');

        $package = $this->token($admin)->postJson('/api/v1/packages', [
            'branch_id' => $branchId,
            'name' => 'Monthly',
            'duration_type' => 'months',
            'duration_value' => 1,
            'fee' => 8000,
            'registration_fee' => 1000,
        ])->assertCreated();

        $member = $this->token($admin)->postJson('/api/v1/members', [
            'branch_id' => $branchId,
            'name' => 'Sara Khan',
            'phone' => '03001112233',
            'package_id' => $package->json('data.id'),
            'collect_fee' => true,
            'payment_mode' => 'cash',
        ])->assertCreated();

        $this->assertSame('M-1001', $member->json('data.membership_no'));
        $this->assertFalse($member->json('data.is_defaulter'));
        $this->assertNotNull($member->json('data.due_date'));

        $this->token($admin)->postJson('/api/v1/fees', [
            'member_id' => $member->json('data.id'),
            'package_id' => $package->json('data.id'),
            'period_month' => now()->month,
            'period_year' => now()->year,
        ])->assertStatus(422);

        $frozen = $this->token($admin)->postJson('/api/v1/members/'.$member->json('data.id').'/freeze', [
            'days' => 10,
        ])->assertOk();
        $this->assertSame('frozen', $frozen->json('data.status'));
        $this->assertTrue($frozen->json('data.is_locked'));

        $operatorRole = Role::query()->where('slug', 'operator')->firstOrFail();
        $this->token($admin)->postJson('/api/v1/users', [
            'name' => 'Desk',
            'email' => 'desk@metadesk.test',
            'password' => 'Northside@123',
            'role_id' => $operatorRole->id,
            'branch_id' => $branchId,
        ])->assertOk();

        $deskToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'desk@metadesk.test',
            'password' => 'Northside@123',
        ])->assertOk()->json('data.token');
        $this->token($deskToken)->postJson('/api/v1/roles', [
            'name' => 'Nope',
            'permissions' => ['dashboard.view'],
        ])->assertForbidden();

        $device = Device::query()->create([
            'gym_id' => $created->json('data.gym.id'),
            'branch_id' => $branchId,
            'name' => 'Door',
            'serial_number' => 'ZK-TEST-1',
            'vendor' => 'zkteco',
            'protocol' => 'adms',
        ]);
        $this->call('POST', '/iclock/cdata?SN='.$device->serial_number.'&table=ATTLOG', [], [], [], [
            'CONTENT_TYPE' => 'text/plain',
        ], "M-1001\t".now()->format('Y-m-d H:i:s')."\t0\t1\t0")->assertOk();
        $this->assertDatabaseHas('attendance_logs', [
            'raw_pin' => 'M-1001',
            'source' => 'device',
        ]);

        $this->token($admin)->postJson('/api/v1/imports/json', [
            'payload' => [
                'packages' => [[
                    '_id' => 'pkg1',
                    'packageName' => 'Imported Quarterly',
                    'packageFee' => 21000,
                    'noOfMonths' => 3,
                    'registerationFee' => 0,
                ]],
                'members' => [[
                    '_id' => 'mem1',
                    'name' => 'Imported Ali',
                    'tagNumber' => 'T-9',
                    'packageName' => 'Imported Quarterly',
                    'contactDetail' => ['contact' => '03005556677'],
                    'settings' => ['dueDate' => now()->addMonth()->toDateString()],
                    'Biometrics' => ['fingerprint' => true],
                    'feeDetails' => [[
                        '_id' => 'fee1',
                        'amount' => 21000,
                        'month' => 1,
                        'year' => 2026,
                    ]],
                ]],
            ],
        ])->assertCreated()->assertJsonPath('data.summary.members', 1);

        $this->assertTrue(Member::query()->where('external_id', 'mem1')->where('bio_fingerprint', true)->exists());

        Http::fake([
            'https://tecgym.example/api/v1/auth/actions/authenticate' => Http::response([
                'data' => [
                    'token' => 'read-token',
                    'user' => ['branch' => 'branch1'],
                ],
            ]),
            'https://tecgym.example/api/v1/branches/branch1/package-builders' => Http::response([[
                '_id' => 'pkg-live',
                'packageName' => 'Live Monthly',
                'packageFee' => 5000,
                'noOfMonths' => 1,
            ]]),
            'https://tecgym.example/api/v1/branches/branch1/customers/actions/short' => Http::response([[
                '_id' => 'cust-live',
                'name' => 'Live Member',
                'tagNumber' => 'L-1',
                'packageId' => 'pkg-live',
                'contactDetail' => ['contact' => '03001000001'],
            ]]),
            'https://tecgym.example/api/v1/branches/branch1/services' => Http::response(['response' => []]),
            'https://tecgym.example/api/v1/branches/branch1/users/actions/trainers' => Http::response([[
                'name' => 'Trainer',
                'email' => 'trainer-live@example.test',
                'role' => 'Trainer',
                'password' => 'should-not-stick',
            ]]),
            'https://tecgym.example/api/v1/branches/branch1/customer-fees' => Http::response([], 404),
        ]);

        $pull = $this->token($admin)->postJson('/api/v1/imports/tecgym', [
            'base_url' => 'https://tecgym.example',
            'email' => 'reader@example.test',
            'password' => 'secret',
        ])->assertCreated();
        $this->assertSame(1, $pull->json('data.summary.members'));
        Http::assertSent(fn ($request) => $request->method() === 'GET' || str_contains($request->url(), 'authenticate'));
        Http::assertNotSent(fn ($request) => in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true));
        $this->assertDatabaseMissing('users', ['password' => 'should-not-stick']);
    }

    public function test_profile_gym_and_member_can_be_edited_and_deleted(): void
    {
        PermissionCatalog::sync();
        $plan = Plan::query()->create([
            'name' => 'Desk',
            'slug' => 'desk-edit',
            'max_branches' => 2,
            'max_members' => 1000,
            'max_staff' => 10,
            'monthly_price' => 0,
            'is_active' => true,
        ]);
        User::query()->create([
            'name' => 'Owner',
            'email' => 'owner-edit@gymstack.test',
            'password' => 'GymStack@123',
            'is_platform' => true,
            'is_active' => true,
            'staff_type' => 'platform',
        ]);
        $owner = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner-edit@gymstack.test',
            'password' => 'GymStack@123',
        ])->assertOk()->json('data.token');

        $created = $this->token($owner)->postJson('/api/v1/platform/gyms', [
            'name' => 'Edit Gym',
            'city' => 'Lahore',
            'plan_id' => $plan->id,
            'admin_name' => 'Desk Admin',
            'admin_email' => 'admin-edit@gymstack.test',
            'admin_password' => 'Secretpass1',
            'mark_paid' => true,
        ])->assertCreated();
        $gymId = $created->json('data.gym.id');

        $this->token($owner)->patchJson('/api/v1/platform/gyms/'.$gymId, [
            'name' => 'Edited Gym',
        ])->assertOk()->assertJsonPath('data.name', 'Edited Gym');

        $spare = $this->token($owner)->postJson('/api/v1/platform/plans', [
            'name' => 'Spare',
            'max_branches' => 1,
            'max_members' => 20,
            'max_staff' => 2,
            'monthly_price' => 0,
        ])->assertOk();
        $this->token($owner)->deleteJson('/api/v1/platform/plans/'.$spare->json('data.id'))->assertOk();
        $this->token($owner)->deleteJson('/api/v1/platform/plans/'.$plan->id)->assertStatus(422);

        $this->token($owner)->patchJson('/api/v1/auth/profile', [
            'name' => 'Owner Two',
            'email' => 'owner-edit@gymstack.test',
            'password' => 'GymStack@123',
        ])->assertStatus(422);
        $this->token($owner)->patchJson('/api/v1/auth/profile', [
            'name' => 'Owner Two',
            'email' => 'owner-edit@gymstack.test',
            'current_password' => 'GymStack@123',
            'password' => 'GymStack@456',
        ])->assertOk()->assertJsonPath('data.name', 'Owner Two');

        $admin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin-edit@gymstack.test',
            'password' => 'Secretpass1',
        ])->assertOk()->json('data.token');
        $package = $this->token($admin)->postJson('/api/v1/packages', [
            'name' => 'Monthly',
            'duration_type' => 'months',
            'duration_value' => 1,
            'fee' => 5000,
        ])->assertCreated();
        $this->token($admin)->postJson('/api/v1/packages', [
            'id' => $package->json('data.id'),
            'name' => 'Monthly Plus',
            'duration_type' => 'months',
            'duration_value' => 1,
            'fee' => 5500,
        ])->assertOk()->assertJsonPath('data.name', 'Monthly Plus');

        $member = $this->token($admin)->postJson('/api/v1/members', [
            'name' => 'Ali',
            'phone' => '03001110000',
            'package_id' => $package->json('data.id'),
        ])->assertCreated();
        $this->token($admin)->patchJson('/api/v1/members/'.$member->json('data.id'), [
            'name' => 'Ali Khan',
        ])->assertOk()->assertJsonPath('data.name', 'Ali Khan');
        $this->token($admin)->deleteJson('/api/v1/members/'.$member->json('data.id'))->assertOk();
        $this->token($admin)->deleteJson('/api/v1/packages/'.$package->json('data.id'))->assertOk();
        $this->token($owner)->deleteJson('/api/v1/platform/gyms/'.$gymId)->assertOk();
        $this->assertDatabaseMissing('gyms', ['id' => $gymId]);
    }

    public function test_inactive_gym_logo_branches_and_monthly_money(): void
    {
        Storage::fake('public');
        PermissionCatalog::sync();
        $this->get('/api/v1/platform/overview')->assertUnauthorized();
        $plan = Plan::query()->create([
            'name' => 'Multi',
            'slug' => 'multi-branch',
            'max_branches' => 2,
            'max_members' => 1000,
            'max_staff' => 10,
            'monthly_price' => 5000,
            'is_active' => true,
        ]);
        User::query()->create([
            'name' => 'Owner',
            'email' => 'owner-money@gymstack.test',
            'password' => 'GymStack@123',
            'is_platform' => true,
            'is_active' => true,
            'staff_type' => 'platform',
        ]);
        $owner = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner-money@gymstack.test',
            'password' => 'GymStack@123',
        ])->assertOk()->json('data.token');

        $created = $this->token($owner)->post('/api/v1/platform/gyms', [
            'name' => 'Logo Gym',
            'city' => 'Karachi',
            'plan_id' => $plan->id,
            'branch_name' => 'Clifton',
            'admin_name' => 'Logo Admin',
            'admin_email' => 'logo-admin@gymstack.test',
            'admin_password' => 'Secretpass1',
            'admin_phone' => '03001234567',
            'mark_paid' => '1',
            'is_active' => '0',
            'logo' => UploadedFile::fake()->image('logo.png', 64, 64),
        ])->assertCreated();
        $gymId = $created->json('data.gym.id');
        $this->assertFalse($created->json('data.gym.is_active'));
        $this->assertNotNull($created->json('data.gym.logo_url'));

        $this->postJson('/api/v1/auth/login', [
            'email' => 'logo-admin@gymstack.test',
            'password' => 'Secretpass1',
        ])->assertStatus(422);

        $this->token($owner)->patchJson('/api/v1/platform/gyms/'.$gymId, [
            'is_active' => true,
            'admin_name' => 'Logo Admin',
            'admin_email' => 'logo-admin@gymstack.test',
        ])->assertOk()->assertJsonPath('data.is_active', true);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'logo-admin@gymstack.test',
            'password' => 'Secretpass1',
        ])->assertOk();
        $this->assertStringContainsString('/storage/logos/', (string) $login->json('data.user.gym.logo_url'));

        $this->token($owner)->getJson('/api/v1/platform/gyms/'.$gymId)
            ->assertOk()
            ->assertJsonPath('data.admin.email', 'logo-admin@gymstack.test')
            ->assertJsonPath('data.finance.fees_this_month', 0);

        $this->token($owner)->getJson('/api/v1/platform/overview')
            ->assertOk()
            ->assertJsonPath('data.gyms', 1)
            ->assertJsonPath('data.rows.0.name', 'Logo Gym');

        $second = $this->token($owner)->postJson('/api/v1/platform/gyms/'.$gymId.'/branches', [
            'name' => 'DHA',
        ])->assertCreated();
        $this->token($owner)->postJson('/api/v1/platform/gyms/'.$gymId.'/branches', [
            'name' => 'Too many',
        ])->assertStatus(422);
        $this->token($owner)->deleteJson('/api/v1/platform/gyms/'.$gymId.'/branches/'.$second->json('data.id'))->assertOk();
        $this->token($owner)->deleteJson('/api/v1/platform/gyms/'.$gymId.'/branches/'.$created->json('data.branch.id'))->assertStatus(422);

        $this->token($owner)->patchJson('/api/v1/platform/gyms/'.$gymId, [
            'is_active' => false,
        ])->assertOk();
        $this->postJson('/api/v1/auth/login', [
            'email' => 'logo-admin@gymstack.test',
            'password' => 'Secretpass1',
        ])->assertStatus(422);
    }

    private function token(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
