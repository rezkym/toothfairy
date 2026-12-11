<?php

use App\Models\Branch;
use App\Models\Clinic;
use Database\Seeders\ClinicSeeder;

it('SCHED-01, domains/02-access-organization/data.md §1.1, §1.2 dan §5: membuat klinik dan cabang pilot dari config', function () {
    config(['clinic.pilot_branch_name' => 'Cabang Uji']);

    $this->seed(ClinicSeeder::class);

    $this->assertDatabaseCount('clinics', 1);
    $this->assertDatabaseCount('branches', 1);
    $clinic = Clinic::query()->sole();
    $branch = Branch::query()->sole();
    expect($clinic->name)->toBe('Klinik Dr. Edrizal Anis')
        ->and($branch->clinic_id)->toBe($clinic->id)
        ->and($branch->name)->toBe('Cabang Uji')
        ->and($branch->timezone)->toBe('Asia/Jakarta')
        ->and($branch->is_active)->toBeTrue()
        ->and($branch->address)->toBeNull();
});

it('T1.3: seed ulang tidak menggandakan klinik atau cabang', function () {
    $this->seed(ClinicSeeder::class);
    $clinics = Clinic::query()->get()->toArray();
    $branches = Branch::query()->get()->toArray();

    $this->seed(ClinicSeeder::class);

    expect(Clinic::query()->get()->toArray())->toBe($clinics)
        ->and(Branch::query()->get()->toArray())->toBe($branches);
    $this->assertDatabaseCount('clinics', 1);
    $this->assertDatabaseCount('branches', 1);
});

it('D-53: seed ulang mempertahankan pengaturan cabang', function () {
    $this->seed(ClinicSeeder::class);
    $branch = Branch::query()->sole();
    $branch->update(['timezone' => 'Asia/Makassar', 'is_active' => false, 'address' => 'Alamat uji']);

    $this->seed(ClinicSeeder::class);

    expect($branch->fresh()->timezone)->toBe('Asia/Makassar')
        ->and($branch->fresh()->is_active)->toBeFalse()
        ->and($branch->fresh()->address)->toBe('Alamat uji');
});
