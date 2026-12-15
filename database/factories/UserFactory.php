<?php

namespace Database\Factories;

use App\Actions\Patients\CreatePatient;
use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Enums\ConsentType;
use App\Enums\FamilyRelationship;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake('id_ID')->name(),
            'phone' => fake('id_ID')->unique()->numerify('628##########'),
            'password' => static::$password ??= Hash::make('password'),
            'must_change_password' => false,
            'account_status' => AccountStatus::Active,
            'is_primary_superadmin' => false,
            'created_for_branch_id' => null,
            'last_login_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function temporaryAccount(): static
    {
        return $this->state(fn (array $attributes): array => [
            'password' => Hash::make(TemporaryPassword::VALUE),
            'must_change_password' => true,
        ]);
    }

    /** Superadmin utama [D-220 (1)]: penanda true + role `superadmin`. */
    public function primarySuperadmin(): static
    {
        return $this->state(['is_primary_superadmin' => true])
            ->afterCreating(fn (User $user) => $user->assignRole('superadmin'));
    }

    /** Admin cabang [D-244 butir 1]: role `admin` + kaitan ke cabang yang diberikan; tanpa argumen = Admin tanpa cabang. */
    public function adminOf(Branch ...$branches): static
    {
        return $this->afterCreating(function (User $user) use ($branches): void {
            $user->assignRole('admin');
            $user->adminBranches()->attach(collect($branches)->pluck('id')->all());
        });
    }

    public function patientWithSelfProfile(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->assignRole('patient');

            app(CreatePatient::class)->handle([
                'account_user_id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'relationship_to_account' => FamilyRelationship::Self,
                'created_by_user_id' => null,
            ]);
        });
    }

    public function doctor(): static
    {
        return $this->afterCreating(function (User $user): void {
            Doctor::factory()->for($user)->create();
        });
    }

    public function assistantOf(Doctor $doctor, Branch $branch): static
    {
        return $this->afterCreating(function (User $user) use ($doctor, $branch): void {
            DoctorAssistantAssignment::factory()->create([
                'doctor_id' => $doctor->id,
                'assistant_user_id' => $user->id,
                'branch_id' => $branch->id,
                'status' => AssignmentStatus::Active,
                'configured_at' => now(),
            ]);
        });
    }

    public function withCurrentConsent(): static
    {
        return $this->afterCreating(function (User $user): void {
            $consentText = ConsentText::query()
                ->where('consent_type', ConsentType::PrivacyNotice)
                ->where('is_active', true)->first();

            $consentText ??= ConsentText::factory()->create(['is_active' => true]);

            Consent::factory()->create(['user_id' => $user->id, 'consent_text_id' => $consentText->id]);
        });
    }
}
