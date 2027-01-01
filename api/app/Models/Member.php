<?php

namespace App\Models;

use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    protected $fillable = [
        'gym_id', 'branch_id', 'membership_no', 'name', 'gender', 'phone', 'email', 'cnic',
        'blood_group', 'address', 'city', 'photo_path', 'joining_date', 'status', 'package_id',
        'due_date', 'is_defaulter', 'is_locked', 'is_synced', 'device_state', 'bio_fingerprint',
        'bio_face', 'bio_palm_left', 'bio_palm_right', 'card_no', 'emergency_name', 'emergency_phone',
        'medical_notes', 'trainer_id', 'registration_fee', 'monthly_fee', 'referral', 'notes',
        'waiver_accepted', 'freeze_starts_on', 'freeze_ends_on', 'freeze_days_total', 'pay_token',
        'external_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'due_date' => 'date',
            'freeze_starts_on' => 'date',
            'freeze_ends_on' => 'date',
            'is_defaulter' => 'boolean',
            'is_locked' => 'boolean',
            'is_synced' => 'boolean',
            'bio_fingerprint' => 'boolean',
            'bio_face' => 'boolean',
            'bio_palm_left' => 'boolean',
            'bio_palm_right' => 'boolean',
            'waiver_accepted' => 'boolean',
            'registration_fee' => 'decimal:2',
            'monthly_fee' => 'decimal:2',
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

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(MemberPackageHistory::class);
    }

    public function toApi(bool $detail = false): array
    {
        $gym = $this->relationLoaded('gym') ? $this->gym : null;
        $data = [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'membership_no' => $this->membership_no,
            'name' => $this->name,
            'gender' => $this->gender,
            'phone' => $this->phone,
            'email' => $this->email,
            'cnic' => $this->cnic,
            'blood_group' => $this->blood_group,
            'address' => $this->address,
            'city' => $this->city,
            'photo_path' => $this->photo_path,
            'photo_url' => $this->photo_path
                ? rtrim((string) config('app.url'), '/').'/storage/'.$this->photo_path
                : null,
            'joining_date' => $this->joining_date?->toDateString(),
            'status' => $this->status,
            'due_date' => $this->due_date?->toDateString(),
            'is_defaulter' => $this->is_defaulter,
            'is_locked' => $this->is_locked,
            'is_synced' => $this->is_synced,
            'device_state' => $this->device_state,
            'bio_fingerprint' => $this->bio_fingerprint,
            'bio_face' => $this->bio_face,
            'bio_palm_left' => $this->bio_palm_left,
            'bio_palm_right' => $this->bio_palm_right,
            'card_no' => $this->card_no,
            'emergency_name' => $this->emergency_name,
            'emergency_phone' => $this->emergency_phone,
            'medical_notes' => $this->medical_notes,
            'registration_fee' => (float) $this->registration_fee,
            'monthly_fee' => (float) $this->monthly_fee,
            'referral' => $this->referral,
            'notes' => $this->notes,
            'waiver_accepted' => $this->waiver_accepted,
            'freeze_starts_on' => $this->freeze_starts_on?->toDateString(),
            'freeze_ends_on' => $this->freeze_ends_on?->toDateString(),
            'freeze_days_total' => $this->freeze_days_total,
            'external_id' => $this->external_id,
            'package' => $this->package ? [
                'id' => $this->package->id,
                'name' => $this->package->name,
                'fee' => (float) $this->package->fee,
                'duration_type' => $this->package->duration_type,
                'duration_value' => $this->package->duration_value,
            ] : null,
            'trainer' => $this->trainer ? [
                'id' => $this->trainer->id,
                'name' => $this->trainer->name,
            ] : null,
            'whatsapp_fee_url' => $this->phone && $gym
                ? WhatsApp::link($this->phone, WhatsApp::fill($gym->settings['fee_message'] ?? WhatsApp::FEE, [
                    'name' => $this->name,
                    'amount' => number_format((float) ($this->package->fee ?? $this->monthly_fee), 0),
                    'due' => $this->due_date?->toDateString() ?? '',
                    'link' => rtrim((string) config('gymstack.frontend_url'), '/').'/pay/'.$this->pay_token,
                    'gym' => $gym->name,
                    'membership_no' => $this->membership_no,
                ]))
                : null,
        ];

        if ($detail) {
            $data['pay_path'] = '/pay/'.$this->pay_token;
            $data['fees'] = $this->fees->map->toApi()->values()->all();
            $data['package_history'] = $this->histories->map(fn (MemberPackageHistory $row) => [
                'package_name' => $row->package_name,
                'started_on' => $row->started_on?->toDateString(),
                'ended_on' => $row->ended_on?->toDateString(),
            ])->values()->all();
        }

        return $data;
    }
}
