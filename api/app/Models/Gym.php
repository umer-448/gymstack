<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gym extends Model
{
    protected $fillable = [
        'plan_id', 'name', 'slug', 'phone', 'email', 'city', 'address', 'website',
        'contact_person', 'contact_email', 'logo_path', 'currency', 'timezone',
        'whatsapp_number', 'lock_defaulters', 'is_active', 'license_starts_at',
        'license_ends_at', 'settings',
    ];

    protected function casts(): array
    {
        return [
            'lock_defaulters' => 'boolean',
            'is_active' => 'boolean',
            'license_starts_at' => 'date',
            'license_ends_at' => 'date',
            'settings' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(GymSubscription::class);
    }

    public function licenseExpired(): bool
    {
        if (! $this->is_active) {
            return true;
        }

        if ($this->license_ends_at === null) {
            return false;
        }

        return $this->license_ends_at->endOfDay()->isPast();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'phone' => $this->phone,
            'email' => $this->email,
            'city' => $this->city,
            'address' => $this->address,
            'website' => $this->website,
            'contact_person' => $this->contact_person,
            'contact_email' => $this->contact_email,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'whatsapp_number' => $this->whatsapp_number,
            'lock_defaulters' => $this->lock_defaulters,
            'is_active' => $this->is_active,
            'license_starts_at' => $this->license_starts_at?->toDateString(),
            'license_ends_at' => $this->license_ends_at?->toDateString(),
            'license_expired' => $this->licenseExpired(),
            'logo_url' => $this->logo_path
                ? rtrim((string) config('app.url'), '/').'/storage/'.$this->logo_path
                : null,
            'settings' => $this->settings ?? [],
            'plan' => $this->relationLoaded('plan') && $this->plan ? $this->plan->toApi() : null,
            'plan_id' => $this->plan_id,
        ];
    }
}
