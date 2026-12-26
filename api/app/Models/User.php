<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'gym_id', 'branch_id', 'role_id', 'name', 'username', 'email', 'phone', 'password',
        'gender', 'photo_path', 'user_code', 'staff_type', 'salary', 'salary_type',
        'gym_share_percent', 'trainer_share_percent', 'has_petty_cash', 'petty_cash_balance',
        'is_active', 'is_platform', 'card_no', 'external_id', 'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'has_petty_cash' => 'boolean',
            'is_active' => 'boolean',
            'is_platform' => 'boolean',
            'salary' => 'decimal:2',
            'petty_cash_balance' => 'decimal:2',
            'gym_share_percent' => 'decimal:2',
            'trainer_share_percent' => 'decimal:2',
        ];
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function allows(string $permission): bool
    {
        if ($this->is_platform) {
            return true;
        }

        $keys = $this->role?->permissions?->pluck('key') ?? collect();

        return $keys->contains($permission);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'staff_type' => $this->staff_type,
            'user_code' => $this->user_code,
            'is_active' => $this->is_active,
            'is_platform' => $this->is_platform,
            'salary' => $this->salary !== null ? (float) $this->salary : null,
            'salary_type' => $this->salary_type,
            'gym_share_percent' => $this->gym_share_percent !== null ? (float) $this->gym_share_percent : null,
            'trainer_share_percent' => $this->trainer_share_percent !== null ? (float) $this->trainer_share_percent : null,
            'has_petty_cash' => $this->has_petty_cash,
            'petty_cash_balance' => (float) $this->petty_cash_balance,
            'card_no' => $this->card_no,
            'gym_id' => $this->gym_id,
            'branch_id' => $this->branch_id,
            'role' => $this->role ? [
                'id' => $this->role->id,
                'name' => $this->role->name,
                'slug' => $this->role->slug,
                'sees_all_branches' => $this->role->sees_all_branches,
            ] : null,
            'permissions' => $this->is_platform
                ? ['*']
                : ($this->role?->permissions?->pluck('key')->values()->all() ?? []),
            'gym' => $this->gym ? $this->gym->toApi() : null,
            'branch' => $this->branch ? $this->branch->toApi() : null,
        ];
    }
}
