<?php

namespace Database\Seeders;

use App\Actions\Patients\CreatePatient;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\Models\Role;

class DemoDataSeeder extends Seeder
{
    // Nomor fixture D-88, bukan tujuan pengiriman WhatsApp. Superadmin demo hanya
    // local/testing [D-206], selalu ditandai Superadmin utama [D-220 (1)]; di luar itu tetap lewat app:create-superadmin [PRD §4.1].
    private const ACCOUNT_PHONES = [
        'doctor' => ['6280000000101', '6280000000102'],
        'assistant' => ['6280000000201', '6280000000202'],
        'patient' => ['6280000000301', '6280000000302', '6280000000303', '6280000000304', '6280000000305'],
        'superadmin' => ['6280000000001'],
        'admin' => ['6280000000401'],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $roles = array_keys(self::ACCOUNT_PHONES);
        if (Role::query()->where('guard_name', 'web')->whereIn('name', $roles)->count() !== count($roles)) {
            throw new LogicException('Jalankan RoleAndPermissionSeeder sebelum DemoDataSeeder.');
        }

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (&$created, &$skipped): void {
            foreach (self::ACCOUNT_PHONES as $role => $phones) {
                foreach ($phones as $phone) {
                    $existing = User::query()->where('phone', $phone)->first();
                    if ($existing !== null) {
                        // Superadmin demo selalu utama, juga bila sudah ada tetapi belum bertanda [D-220 (1), D-221 b].
                        if ($role === 'superadmin' && $existing->hasRole('superadmin') && ! $existing->is_primary_superadmin) {
                            $existing->forceFill(['is_primary_superadmin' => true])->save();
                        }
                        $skipped++;

                        continue;
                    }

                    $user = User::query()->create([
                        'name' => 'Demo Fiktif '.fake('id_ID')->name(),
                        'phone' => $phone,
                        'password' => TemporaryPassword::VALUE,
                        'must_change_password' => true,
                        'account_status' => AccountStatus::Active,
                    ]);
                    $user->assignRole($role);

                    if ($role === 'superadmin') {
                        $user->forceFill(['is_primary_superadmin' => true])->save();
                    }

                    if ($role === 'admin') {
                        $user->adminBranches()->syncWithoutDetaching([$this->pilotBranch()->id]);
                    }

                    if ($role === 'doctor') {
                        Doctor::query()->create([
                            'user_id' => $user->id,
                            'display_name' => 'drg. '.$user->name,
                            'speciality' => null,
                            'late_after_minutes' => null,
                            'is_active' => true,
                        ]);
                    }

                    if ($role === 'patient') {
                        app(CreatePatient::class)->handle([
                            'account_user_id' => $user->id,
                            'name' => $user->name,
                            'phone' => $user->phone,
                            'relationship_to_account' => FamilyRelationship::Self,
                            'nik' => null,
                            'birth_date' => null,
                            'gender' => null,
                            'address' => null,
                            'created_by_user_id' => null,
                        ]);
                    }

                    $created++;
                }
            }
        });

        $this->command?->info("Akun demo dibuat: {$created}; dilewati: {$skipped}.");
    }

    /** Cabang demo Admin = cabang pilot (ClinicSeeder idempoten; hanya dipanggil di local/testing) [D-242, D-244]. */
    private function pilotBranch(): Branch
    {
        $this->callSilent(ClinicSeeder::class);

        return Branch::query()->where('name', config()->string('clinic.pilot_branch_name'))->firstOrFail();
    }
}
