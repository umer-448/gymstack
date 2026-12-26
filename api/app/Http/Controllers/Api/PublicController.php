<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Member;
use App\Models\MemberRequest;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

#[Group('Public', weight: 6)]
class PublicController extends Controller
{
    /**
     * Branch name and packages for the self-registration QR page.
     */
    public function join(string $code)
    {
        $branch = Branch::query()->with('gym')->where('code', $code)->where('is_active', true)->firstOrFail();
        abort_if($branch->gym->licenseExpired(), 403, 'This gym is not accepting registrations.');

        return response()->json(['data' => [
            'branch' => $branch->toApi(),
            'gym' => ['name' => $branch->gym->name, 'city' => $branch->gym->city],
            'packages' => $branch->gym->packages()->where('is_active', true)->get()->map->toApi()->values(),
        ]]);
    }

    /**
     * Visitor or future member submits details. Staff approve it under Requests.
     */
    public function submitJoin(Request $request, string $code)
    {
        $branch = Branch::query()->with('gym')->where('code', $code)->where('is_active', true)->firstOrFail();
        abort_if($branch->gym->licenseExpired(), 403, 'This gym is not accepting registrations.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'gender' => ['nullable', 'string'],
            'package_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string'],
        ]);
        $row = MemberRequest::query()->create([
            'gym_id' => $branch->gym_id,
            'branch_id' => $branch->id,
            'type' => 'registration',
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'payload' => $data,
            'status' => 'pending',
        ]);

        return response()->json(['data' => ['id' => $row->id, 'status' => 'pending']], 201);
    }

    /**
     * Member payment page: due amount and bank accounts. No card processor.
     */
    public function pay(string $token)
    {
        $member = Member::query()->with(['package', 'gym', 'branch'])->where('pay_token', $token)->firstOrFail();
        $banks = BankAccount::query()->where('gym_id', $member->gym_id)->where('is_active', true)->get();

        return response()->json(['data' => [
            'gym' => $member->gym->name,
            'member' => $member->name,
            'membership_no' => $member->membership_no,
            'package' => $member->package?->name,
            'amount' => (float) ($member->package->fee ?? $member->monthly_fee),
            'due_date' => $member->due_date?->toDateString(),
            'banks' => $banks->map->toApi()->values(),
        ]]);
    }

    /**
     * Member uploads proof of a bank transfer.
     */
    public function submitPay(Request $request, string $token)
    {
        $member = Member::query()->with('package')->where('pay_token', $token)->firstOrFail();
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['nullable', 'string'],
            'proof' => ['nullable', 'file', 'max:10240'],
        ]);
        $path = $request->file('proof')?->store('proofs', 'public');
        $row = MemberRequest::query()->create([
            'gym_id' => $member->gym_id,
            'branch_id' => $member->branch_id,
            'type' => 'fee_proof',
            'member_id' => $member->id,
            'name' => $member->name,
            'phone' => $member->phone,
            'amount' => $data['amount'],
            'payload' => ['note' => $data['note'] ?? null],
            'proof_path' => $path,
            'status' => 'pending',
        ]);

        return response()->json(['data' => ['id' => $row->id, 'status' => 'pending']], 201);
    }
}
