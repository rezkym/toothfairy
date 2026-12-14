<?php

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| Simpan masa simpan membaca nilai lama dari baris yang DIKUNCI [D-603; domains/10-reports-audit/spec.md §4.4]. Dua Superadmin
| yang menyimpan bersamaan: SELECT biasa pertama di dalam transaksi memasang snapshot REPEATABLE READ, sedangkan `lockForUpdate`
| membaca versi terbaru. Supaya deterministik dalam satu proses (tanpa Process::pool), pendengar query pada koneksi bawaan
| menunggu SELECT pertama ke `system_settings` di dalam transaksi Action, lalu memakai koneksi kedua untuk menulis dan commit
| sebagai Superadmin lain; tulis itu terjadi tepat di antara snapshot dan kunci. Suite ini tanpa transaksi pembungkus (DatabaseTruncation).
*/

const LOCKED_READ_URL = '/admin/settings/audit-retention';

/** Setelah SELECT pertama ke `system_settings` di dalam transaksi, koneksi kedua menyimpan peta ini dan commit (sekali saja). */
function otherSuperadminSavesAfterFirstRead(array $map): void
{
    $done = false;
    DB::listen(function (QueryExecuted $query) use (&$done, $map): void {
        if ($done || $query->connectionName !== config('database.default') || $query->connection->transactionLevel() === 0
            || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, '`system_settings`')) {
            return;
        }

        $done = true;
        DB::connectUsing('other-superadmin', config('database.connections.'.config('database.default')), true)
            ->table('system_settings')->insert([
                'key' => 'audit_retention', 'value' => json_encode($map), 'created_at' => now(), 'updated_at' => now(),
            ]);
    });
}

beforeEach(function () {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');

    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
});

it('D-603: memperpendek yang baru diperpanjang Superadmin lain di antara snapshot dan kunci tetap wajib konfirmasi', function () {
    otherSuperadminSavesAfterFirstRead(['auth' => 10]);

    // Saat permintaan dimulai, auth masih bawaan 1 tahun; sebelum kunci, Superadmin lain menyimpan 10 tahun. 10 → 5 memperpendek.
    $this->actingAs($this->admin)->patchJson(LOCKED_READ_URL, ['log_name' => 'auth', 'retention' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors(['confirm_shorten']);

    expect(SystemSetting::query()->findOrFail('audit_retention')->value)->toBe(['auth' => 10]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-603: audit mencatat nilai sebelumnya dari baris terkunci, bukan dari snapshot lama', function () {
    otherSuperadminSavesAfterFirstRead(['auth' => 10]);

    $this->actingAs($this->admin)->patch(LOCKED_READ_URL, ['log_name' => 'auth', 'retention' => 5, 'confirm_shorten' => true])
        ->assertSessionHasNoErrors();

    expect(SystemSetting::query()->findOrFail('audit_retention')->value)->toBe(['auth' => 5]);
    expect(Activity::query()->sole()->properties->get('before'))->toBe(['retention' => 10]);
});
