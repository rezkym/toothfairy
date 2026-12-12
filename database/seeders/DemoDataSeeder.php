<?php

namespace Database\Seeders;

use App\Actions\Patients\CreatePatient;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use App\Support\TemporaryPassword;
use Database\Seeders\Demo\DemoIdentity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Role;

class DemoDataSeeder extends Seeder
{
    // Nomor fixture D-88, bukan tujuan pengiriman WhatsApp. Superadmin demo hanya
    // local/testing/staging [D-206, D-394], selalu ditandai Superadmin utama [D-220 (1)]; di luar itu tetap lewat app:create-superadmin [domains/02-access-organization/spec-aturan-operasional.md §4.13].
    private const ACCOUNT_PHONES = [
        'doctor' => ['6280000000101', '6280000000102'],
        'assistant' => ['6280000000201', '6280000000202'],
        'patient' => ['6280000000301', '6280000000302', '6280000000303', '6280000000304', '6280000000305'],
        'superadmin' => ['6280000000001'],
        'admin' => ['6280000000401'],
    ];

    public function __construct(
        private readonly DemoIdentity $identity,
    ) {}

    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            return;
        }

        $roles = array_keys(self::ACCOUNT_PHONES);
        if (Role::query()->where('guard_name', 'web')->whereIn('name', $roles)->count() !== count($roles)) {
            throw new LogicException('Jalankan RoleAndPermissionSeeder sebelum DemoDataSeeder.');
        }

        // D-393 butir 1: nama seperti asli tanpa awalan (penanda = nomor HP D-88); 11 nama ditarik lebih dulu sesuai urutan nomor.
        $names = $this->accountNames();
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($names, &$created, &$skipped): void {
            foreach (self::ACCOUNT_PHONES as $role => $phones) {
                foreach ($phones as $index => $phone) {
                    $existing = User::query()->where('phone', $phone)->first();
                    if ($existing !== null) {
                        // Superadmin demo selalu utama, juga bila sudah ada tetapi belum bertanda [D-220 (1), D-221 b].
                        if ($role === 'superadmin' && $existing->hasRole('superadmin') && ! $existing->is_primary_superadmin) {
                            $existing->forceFill(['is_primary_superadmin' => true])->save();
                        }
                        $skipped++;

                        continue;
                    }

                    $this->createAccount($role, $phone, $names["{$role}.{$index}"], $index);
                    $created++;
                }
            }
        });

        $this->command?->info("Akun demo dibuat: {$created}; dilewati: {$skipped}.");
    }

    /** @return array<string, string> Nama per `role.urutan`, ditarik urut ACCOUNT_PHONES; akun pasien memakai jenis kelamin pasiennya. */
    private function accountNames(): array
    {
        $names = [];
        foreach (self::ACCOUNT_PHONES as $role => $phones) {
            foreach (array_keys($phones) as $index) {
                $names["{$role}.{$index}"] = $this->identity->name($role === 'patient' ? $this->patientGender($index) : null);
            }
        }

        return $names;
    }

    private function createAccount(string $role, string $phone, string $name, int $index): void
    {
        $user = User::query()->create([
            'name' => $name,
            'phone' => $phone,
            'password' => TemporaryPassword::VALUE,
            'must_change_password' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole($role);

        match ($role) {
            'superadmin' => $user->forceFill(['is_primary_superadmin' => true])->save(),
            'admin' => $user->adminBranches()->syncWithoutDetaching([$this->pilotBranch()->id]),
            'doctor' => Doctor::query()->create([
                'user_id' => $user->id,
                'display_name' => 'drg. '.$user->name,
                'speciality' => null,
                'late_after_minutes' => null,
                'is_active' => true,
            ]),
            'patient' => $this->createSelfPatient($user, $this->patientGender($index)),
            default => null,
        };
    }

    /** D-393 butir 2: pasien demo dengan NIK fiktif, tanggal lahir, jenis kelamin, dan alamat. */
    private function createSelfPatient(User $user, Gender $gender): void
    {
        app(CreatePatient::class)->handle([
            'account_user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'relationship_to_account' => FamilyRelationship::Self,
            'created_by_user_id' => null,
            ...$this->identity->identity($gender, DemoIdentity::ACCOUNT_OWNER_MIN_AGE, DemoIdentity::ACCOUNT_OWNER_MAX_AGE),
        ]);
    }

    /** Jenis kelamin pasien demo bergantian menurut urutan nomor: perempuan, laki-laki, … */
    private function patientGender(int $index): Gender
    {
        return $index % 2 === 0 ? Gender::Female : Gender::Male;
    }

    /** Cabang demo Admin = cabang pilot (ClinicSeeder idempoten; hanya dipanggil di local/testing/staging) [D-242, D-244, D-394]. */
    private function pilotBranch(): Branch
    {
        $this->callSilent(ClinicSeeder::class);

        return Branch::query()->where('name', config()->string('clinic.pilot_branch_name'))->firstOrFail();
    }
}
