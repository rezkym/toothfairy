<?php

namespace Database\Factories;

use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DoctorAssistantInvite> */
class DoctorAssistantInviteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(),
            'branch_id' => Branch::factory(),
            'created_by_user_id' => fn (array $attributes): int => Doctor::query()->whereKey($attributes['doctor_id'])->firstOrFail()->user_id,
            'code_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(config('clinic.invite_valid_days_default')),
            'max_uses' => config('clinic.invite_max_uses'),
            'used_count' => 0,
            'status' => InviteStatus::Pending,
        ];
    }
}
