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
     * Update the signed-in user's own name, email, phone, or password.
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'current_password' => ['nullable', 'string'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);
        if (User::query()->where('email', $data['email'])->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Email is already in use.']);
        }
        if (! empty($data['password'])) {
            if (empty($data['current_password']) || ! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
            }
            $user->password = $data['password'];
        }
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);
        $user->save();

        return response()->json(['data' => $user->fresh()->load('gym', 'role.permissions', 'branch')->toApi()]);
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
