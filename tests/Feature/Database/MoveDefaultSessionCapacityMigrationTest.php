<?php

use App\Models\Branch;
use App\Models\BranchSessionQuota;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Pemindahan sekali kuota default global ke kuota per cabang (PK-29, D-623 butir b): kuota awal = nilai global tersimpan (hilang → 5);
| batas maksimal = 10, kecuali nilai lama lebih dari 10 (maka batas = nilai lama); lalu baris global dihapus. `down()` memulihkan baris
| global dengan kuota awal cabang pertama (id terkecil) atau 5 bila tanpa cabang.
*/

function quotaMove(): Migration
{
    return require database_path('migrations/2026_12_15_110100_move_default_session_capacity_to_branch_session_quotas.php');
}

function putGlobalCapacity(int $value): void
{
    DB::table('system_settings')->insert(['key' => 'default_session_capacity', 'value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
}

function quotaColumnsOf(Branch $branch): array
{
    return BranchSessionQuota::query()->where('branch_id', $branch->id)->firstOrFail()->only(['initial_capacity', 'max_capacity']);
}

it('D-623: nilai global 7 → semua cabang kuota awal 7 dan batas 10, baris global dihapus', function () {
    $branches = Branch::factory()->count(2)->create();
    putGlobalCapacity(7);

    quotaMove()->up();

    foreach ($branches as $branch) {
        expect(quotaColumnsOf($branch))->toBe(['initial_capacity' => 7, 'max_capacity' => 10]);
    }
    $this->assertDatabaseMissing('system_settings', ['key' => 'default_session_capacity']);
});

it('D-623: nilai global 15 (di atas 10) → kuota awal 15 dan batas 15 agar kuota lama tetap sah', function () {
    $branch = Branch::factory()->create();
    putGlobalCapacity(15);

    quotaMove()->up();

    expect(quotaColumnsOf($branch))->toBe(['initial_capacity' => 15, 'max_capacity' => 15]);
});

it('D-623: nilai global tepat 10 → batas 10', function () {
    $branch = Branch::factory()->create();
    putGlobalCapacity(10);

    quotaMove()->up();

    expect(quotaColumnsOf($branch))->toBe(['initial_capacity' => 10, 'max_capacity' => 10]);
});

it('D-623: tanpa baris global → kuota awal 5 dan batas 10', function () {
    $branch = Branch::factory()->create();

    quotaMove()->up();

    expect(quotaColumnsOf($branch))->toBe(['initial_capacity' => 5, 'max_capacity' => 10]);
});

it('D-623: baris yang sudah ada tidak ditimpa dan tidak menggandakan; baris pengaturan lain tidak tersentuh', function () {
    $kept = Branch::factory()->create();
    $fresh = Branch::factory()->create();
    BranchSessionQuota::factory()->create(['branch_id' => $kept->id, 'initial_capacity' => 3, 'max_capacity' => 4]);
    putGlobalCapacity(7);
    DB::table('system_settings')->insert(['key' => 'help_contact_phone', 'value' => json_encode('0751 123456'), 'created_at' => now(), 'updated_at' => now()]);

    quotaMove()->up();

    expect(quotaColumnsOf($kept))->toBe(['initial_capacity' => 3, 'max_capacity' => 4])
        ->and(quotaColumnsOf($fresh))->toBe(['initial_capacity' => 7, 'max_capacity' => 10]);
    $this->assertDatabaseCount('branch_session_quotas', 2);
    $this->assertDatabaseHas('system_settings', ['key' => 'help_contact_phone']);
});

it('D-623: down() memulihkan baris global dari kuota awal cabang dengan id terkecil', function () {
    $first = Branch::factory()->create();
    $second = Branch::factory()->create();
    BranchSessionQuota::factory()->create(['branch_id' => $second->id, 'initial_capacity' => 9, 'max_capacity' => 10]);
    BranchSessionQuota::factory()->create(['branch_id' => $first->id, 'initial_capacity' => 6, 'max_capacity' => 10]);

    quotaMove()->down();

    expect(json_decode(DB::table('system_settings')->where('key', 'default_session_capacity')->value('value'), true))->toBe(6);
});

it('D-623: down() tanpa cabang memulihkan baris global 5', function () {
    quotaMove()->down();

    expect(json_decode(DB::table('system_settings')->where('key', 'default_session_capacity')->value('value'), true))->toBe(5);
});
