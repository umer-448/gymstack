<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Member;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    private function token(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }
}
