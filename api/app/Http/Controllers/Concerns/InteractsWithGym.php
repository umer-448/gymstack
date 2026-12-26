<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;

trait InteractsWithGym
{
    protected function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('role.permissions', 'gym', 'branch');

        return $user;
    }

    protected function gymId(Request $request): int
    {
        $user = $this->actor($request);
        abort_unless($user->gym_id, 403, 'This account is not inside a gym.');

        return (int) $user->gym_id;
    }

    protected function branchFor(Request $request): Branch
    {
        $user = $this->actor($request);
        $gymId = (int) $user->gym_id;
        $query = Branch::query()->where('gym_id', $gymId)->where('is_active', true);

        if ($user->role && ! $user->role->sees_all_branches && $user->branch_id) {
            $branch = (clone $query)->find($user->branch_id);
        } else {
            $requested = $request->integer('branch_id');
            $branch = $requested ? (clone $query)->find($requested) : null;
            $branch ??= $user->branch_id ? (clone $query)->find($user->branch_id) : null;
            $branch ??= (clone $query)->first();
        }

        abort_unless($branch, 422, 'This gym has no active branch.');

        return $branch;
    }
}
