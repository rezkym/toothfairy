<?php

use App\Models\ToothCondition;
use Database\Seeders\ToothConditionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('tooth_conditions')->delete();
});

it('ODONTO-02, D-12, D-164: seed 15 kondisi persis domains/07-odontogram/spec.md §6.7 tanpa simbol warna dan idempoten', function () {
    $expectedConditions = [
        ['healthy', 'Sehat/normal'],
        ['caries', 'Karies (berlubang)'],
        ['filling', 'Tambalan'],
        ['temporary_filling', 'Tambalan sementara'],
        ['root_remnant', 'Sisa akar'],
        ['missing', 'Gigi hilang'],
        ['extracted', 'Dicabut (pada kunjungan ini)'],
        ['crown', 'Mahkota/crown'],
        ['bridge', 'Jembatan/bridge'],
        ['root_canal_treatment', 'Perawatan saluran akar'],
        ['denture', 'Gigi tiruan'],
        ['implant', 'Implan'],
        ['unerupted_impacted', 'Belum erupsi/impaksi'],
        ['mobile', 'Goyang'],
        ['fracture', 'Fraktur'],
    ];
    $this->seed(ToothConditionSeeder::class);
    $this->assertDatabaseCount('tooth_conditions', 15);
    foreach ($expectedConditions as $sortOrder => [$code, $label]) {
        $condition = ToothCondition::query()->where('code', $code)->sole();
        expect($condition->label)->toBe($label)
            ->and($condition->sort_order)->toBe($sortOrder)
            ->and($condition->symbol)->toBeNull()
            ->and($condition->color)->toBeNull()
            ->and($condition->is_active)->toBeTrue();
    }
    $before = ToothCondition::query()->orderBy('id')->get()->toArray();
    $this->seed(ToothConditionSeeder::class);
    $this->assertDatabaseCount('tooth_conditions', 15);
    expect(ToothCondition::query()->orderBy('id')->get()->toArray())->toBe($before);
});

it('D-12, D-164: seed ulang mempertahankan pengaturan klinik dan membuat code yang belum ada', function () {
    $condition = ToothCondition::factory()->create([
        'code' => 'healthy', 'label' => 'Label pilihan klinik', 'symbol' => 'S',
        'color' => 'clinic-color', 'sort_order' => 100, 'is_active' => false,
    ]);
    $before = $condition->getAttributes();
    $this->seed(ToothConditionSeeder::class);
    $this->seed(ToothConditionSeeder::class);
    $this->assertDatabaseCount('tooth_conditions', 15);
    expect($condition->refresh()->getAttributes())->toEqual($before);
});
