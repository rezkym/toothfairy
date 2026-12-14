<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\BranchOpeningException;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BranchOpeningException> */
class BranchOpeningExceptionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'date' => now()->addDay()->toDateString(),
            'is_closed' => true,
            'opens_at' => null,
            'closes_at' => null,
            'reason' => null,
            'created_by_user_id' => User::factory(),
        ];
    }

    /** Buka lebih lama dengan jam lokal cabang `HH:MM`. */
    public function open(string $opensAt, string $closesAt): static
    {
        return $this->state(['is_closed' => false, 'opens_at' => $opensAt, 'closes_at' => $closesAt]);
    }
}
