<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

#[Group('Auth', weight: 0)]
class AuthController extends Controller
{
    /**
     * Login with email and password.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email or password is incorrect.',
            ]);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'This user is inactive.']);
        }
        $user->load('gym', 'role.permissions', 'branch');
        if (! $user->is_platform && (! $user->gym || $user->gym->licenseExpired())) {
            throw ValidationException::withMessages([
                'email' => 'This gym license is expired or the gym is inactive.',
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('web')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => $user->toApi(),
            ],
        ]);
    }

    /**
     * Current user, role, and permissions.
     */
    public function me(Request $request)
    {
        $user = $request->user()->load('gym.plan', 'role.permissions', 'branch');

        return response()->json(['data' => $user->toApi()]);
    }

    /**
     * Revoke the current token.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['data' => ['logged_out' => true]]);
    }
}
