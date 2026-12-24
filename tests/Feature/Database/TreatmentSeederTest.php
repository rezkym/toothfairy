<?php

use App\Actions\Admin\SyncBuiltInTreatments;
use App\Models\Branch;
use App\Models\Treatment;
use Carbon\CarbonImmutable;
use Database\Seeders\ClinicSeeder;
use Database\Seeders\TreatmentSeeder;
use Illuminate\Support\Facades\DB;

/*
| Data bawaan bank tindakan: domains/06-clinical-records/spec-bank-tindakan.md §7, data.md §6.4.
*/

const BUILT_IN_TREATMENTS = [
    ['consultation', 'Konsultasi/pemeriksaan'], ['post_treatment_checkup', 'Kontrol setelah tindakan'], ['suture_removal', 'Buka jahitan'],
    ['scaling', 'Scaling'], ['fluoride_application', 'Aplikasi fluor'], ['fissure_sealant', 'Fissure sealant'],
    ['tooth_filling', 'Tambal gigi'], ['temporary_filling', 'Tambal sementara'], ['pulp_capping', 'Pulp capping'], ['pulpotomy', 'Pulpotomi'],
    ['root_canal_treatment', 'Perawatan saluran akar'], ['inlay_onlay', 'Inlay/onlay'], ['primary_tooth_extraction', 'Cabut gigi susu'],
    ['permanent_tooth_extraction', 'Cabut gigi tetap'], ['wisdom_tooth_surgery', 'Operasi gigi bungsu'], ['abscess_incision', 'Insisi abses'],
    ['curettage', 'Kuretase'], ['dental_crown', 'Mahkota gigi'], ['dental_bridge', 'Jembatan gigi'], ['removable_denture', 'Gigi tiruan lepasan'],
    ['dental_implant', 'Implan'], ['veneer', 'Veneer'], ['teeth_whitening', 'Pemutihan gigi'], ['braces_installation', 'Pasang behel'],
    ['braces_checkup', 'Kontrol behel'],
];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-12-01 03:00:00', 'UTC'));
    $this->seed(ClinicSeeder::class);
});

/** Seluruh isi tabel apa adanya, urut id. */
function treatmentTable(): array
{
    return DB::table('treatments')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
}

/** Menjalankan seeder dengan berkas buatan test; berkasnya dihapus sesudahnya. */
function seedTreatmentsFrom(string $contents): void
{
    $path = tempnam(sys_get_temp_dir(), 'treatments');
    file_put_contents($path, $contents);
    try {
        app(TreatmentSeeder::class)->setContainer(app())->__invoke(['path' => $path]);
    } finally {
        unlink($path);
    }
}

it('D-1000, spec-bank-tindakan.md §7: instalasi baru berisi 25 tindakan bawaan persis, aktif, semua cabang, urut 0 sampai 24', function () {
    $this->seed(TreatmentSeeder::class);

    $rows = Treatment::query()->orderBy('sort_order')->get()
        ->map(fn (Treatment $treatment): array => [$treatment->code, $treatment->name, $treatment->sort_order, $treatment->is_active, $treatment->branch_id])->all();

    expect($rows)->toBe(array_map(fn (array $item, int $order): array => [$item[0], $item[1], $order, true, null], BUILT_IN_TREATMENTS, array_keys(BUILT_IN_TREATMENTS)));
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-999: dijalankan dua kali tidak menambah atau mengubah apa pun', function () {
    $this->seed(TreatmentSeeder::class);
    $before = treatmentTable();

    $this->travelTo(CarbonImmutable::parse('2036-12-05 03:00:00', 'UTC'));
    $this->seed(TreatmentSeeder::class);

    expect(treatmentTable())->toBe($before)->and($before)->toHaveCount(25);
});

it('D-999: nama, urutan, dan status nonaktif yang sudah tersimpan tidak ditimpa', function () {
    $this->seed(TreatmentSeeder::class);
    DB::table('treatments')->where('code', 'scaling')->update(['name' => 'Scaling lama', 'sort_order' => 90, 'is_active' => false]);
    $before = treatmentTable();

    $this->travelTo(CarbonImmutable::parse('2036-12-05 03:00:00', 'UTC'));
    $this->seed(TreatmentSeeder::class);

    expect(treatmentTable())->toBe($before);
});

it('D-999, D-1000: kode baru ditambahkan di urutan akhir data yang sudah ada', function () {
    $this->seed(TreatmentSeeder::class);
    Treatment::factory()->create(['name' => 'Paket keluarga', 'sort_order' => 25]);
    $before = treatmentTable();

    $conflicts = app(SyncBuiltInTreatments::class)->handle([
        ['code' => 'scaling', 'name' => 'Nama lain'],
        ['code' => 'night_guard', 'name' => 'Night guard'],
    ]);

    $new = Treatment::query()->where('code', 'night_guard')->sole();
    expect($conflicts)->toBe([])
        ->and([$new->name, $new->sort_order, $new->is_active, $new->branch_id])->toBe(['Night guard', 26, true, null])
        ->and(array_slice(treatmentTable(), 0, 26))->toBe($before);
});

it('D-999: bawaan yang bentrok dengan tindakan cabang atau tambahan Superadmin masuk nonaktif dan dilaporkan; yang lama utuh', function () {
    $timur = Branch::factory()->create(['name' => 'Cabang Timur']);
    $barat = Branch::factory()->create(['name' => 'Cabang Barat']);
    Treatment::factory()->forBranch($barat)->create(['name' => 'SCALING', 'sort_order' => 0]);
    Treatment::factory()->forBranch($timur)->create(['name' => 'scaling', 'sort_order' => 1]);
    Treatment::factory()->create(['name' => 'tambal gigi', 'sort_order' => 2]);
    $before = treatmentTable();

    $this->artisan('db:seed', ['--class' => TreatmentSeeder::class])
        ->expectsOutputToContain('Tindakan bawaan "Scaling" ditambahkan dalam keadaan nonaktif karena namanya sudah dipakai di Cabang Timur, Cabang Barat.')
        ->expectsOutputToContain('Tindakan bawaan "Tambal gigi" ditambahkan dalam keadaan nonaktif karena namanya sudah dipakai di semua cabang.')
        ->assertSuccessful();

    expect(Treatment::query()->whereNotNull('code')->count())->toBe(25)
        ->and(Treatment::query()->whereNotNull('code')->where('is_active', false)->orderBy('sort_order')->pluck('code')->all())->toBe(['scaling', 'tooth_filling'])
        ->and(array_slice(treatmentTable(), 0, 3))->toBe($before);
});

it('D-999: tindakan nonaktif bernama sama tidak membuat bawaan masuk nonaktif', function () {
    Treatment::factory()->inactive()->create(['name' => 'Scaling']);

    $this->seed(TreatmentSeeder::class);

    expect(Treatment::query()->where('code', 'scaling')->sole()->is_active)->toBeTrue();
});

it('D-999, spec-bank-tindakan.md §7: berkas tidak sah gagal dengan menyebut berkas dan butirnya, tanpa satu baris pun', function (string $contents, string $expected) {
    expect(fn () => seedTreatmentsFrom($contents))->toThrow(RuntimeException::class, $expected);

    $this->assertDatabaseCount('treatments', 0);
})->with(function () {
    $ok = ['code' => 'ok_item', 'name' => 'Sah'];
    $list = fn (array ...$items): string => json_encode([$ok, ...$items], JSON_THROW_ON_ERROR);

    return [
        'JSON rusak' => ['[{"code": "a", "name": "A"}', 'bukan JSON yang sah'],
        'bukan daftar' => ['{"code": "a", "name": "A"}', 'harus berupa daftar'],
        'butir bukan objek' => [$list(['a', 'b']), 'butir 2'],
        'tanpa kode' => [$list(['name' => 'B']), 'butir 2'],
        'tanpa nama' => [$list(['code' => 'b']), 'butir 2'],
        'kode ganda' => [$list(['code' => 'ok_item', 'name' => 'B']), 'butir 2'],
        'nama ganda beda huruf' => [$list(['code' => 'b', 'name' => 'SAH']), 'butir 2'],
        'kode huruf besar' => [$list(['code' => 'Scaling', 'name' => 'B']), 'butir 2'],
        'kode berspasi' => [$list(['code' => 'a b', 'name' => 'B']), 'butir 2'],
        'kode 41 karakter' => [$list(['code' => str_repeat('a', 41), 'name' => 'B']), 'butir 2'],
        'nama kosong' => [$list(['code' => 'b', 'name' => '']), 'butir 2'],
        'nama 101 karakter' => [$list(['code' => 'b', 'name' => str_repeat('a', 101)]), 'butir 2'],
        'nama berspasi di awal' => [$list(['code' => 'b', 'name' => ' Scaling']), 'butir 2'],
        'nama berspasi beruntun' => [$list(['code' => 'b', 'name' => 'Tambal  gigi']), 'butir 2'],
        'nama hanya spasi' => [$list(['code' => 'b', 'name' => ' ']), 'butir 2'],
    ];
});

it('D-999: kode 40 karakter dan nama 100 karakter diterima', function () {
    seedTreatmentsFrom(json_encode([['code' => str_repeat('a', 40), 'name' => str_repeat('é', 100)]], JSON_THROW_ON_ERROR));

    expect(Treatment::query()->sole()->name)->toBe(str_repeat('é', 100));
});
