<?php

use App\Models\Doctor;
use App\Models\User;
use App\Support\ListSearch;

// Sumber: D-255 (cocok sebagian pada kolom sendiri dan kolom relasi; kosong = daftar penuh; `%`/`_` bukan pola) dan T12.7c.
function searchedDoctorNames(?string $term): array
{
    $query = Doctor::query()->orderBy('id');
    ListSearch::apply($query, $term, ['user' => 'name'], ['display_name']);

    return $query->pluck('display_name')->all();
}

beforeEach(function () {
    Doctor::factory()->for(User::factory()->state(['name' => 'Akun Pertama']))->create(['display_name' => 'drg. Ayu Lestari']);
    Doctor::factory()->for(User::factory()->state(['name' => 'Budi 100% Sehat']))->create(['display_name' => 'drg. Bima']);
    Doctor::factory()->for(User::factory()->state(['name' => 'Citra_Dewi']))->create(['display_name' => 'drg. Citra']);
});

it('D-255: tanpa kata cari (null) daftar tidak dibatasi', function () {
    expect(searchedDoctorNames(null))->toHaveCount(3);
});

it('D-255: cocok sebagian pada kolom model sendiri', function () {
    expect(searchedDoctorNames('Lestari'))->toBe(['drg. Ayu Lestari']);
});

it('D-255: cocok sebagian pada kolom relasi', function () {
    expect(searchedDoctorNames('Akun Pertama'))->toBe(['drg. Ayu Lestari']);
});

it('D-255: kata cari dicocokkan ke kolom sendiri atau relasi (salah satu cukup)', function () {
    expect(searchedDoctorNames('Bima'))->toBe(['drg. Bima'])
        ->and(searchedDoctorNames('Sehat'))->toBe(['drg. Bima']);
});

it('D-255: % dan _ pada kata cari dicari apa adanya, bukan wildcard', function () {
    expect(searchedDoctorNames('100%'))->toBe(['drg. Bima'])
        ->and(searchedDoctorNames('%'))->toBe(['drg. Bima'])
        ->and(searchedDoctorNames('Citra_Dewi'))->toBe(['drg. Citra'])
        ->and(searchedDoctorNames('Citra_D'))->toBe(['drg. Citra'])
        ->and(searchedDoctorNames('_'))->toBe(['drg. Citra']);
});

it('D-255: kolom relasi boleh lebih dari satu dan relasi boleh bertitik', function () {
    $query = Doctor::query();
    ListSearch::apply($query, 'Citra', ['user' => ['name', 'phone']]);

    expect($query->pluck('display_name')->all())->toBe(['drg. Citra']);
});
