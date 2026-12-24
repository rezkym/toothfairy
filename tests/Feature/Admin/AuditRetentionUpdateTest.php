<?php

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Simpan masa simpan catatan audit per kelompok (PK-16a). Harapan dari domains/10-reports-audit/spec.md §4.4 + §6.1,
| domains/11-admin-settings/spec.md §4.B.3 + backend.md §2.B, D-451, D-602 (bentuk simpan), D-603 (rute dan validasi).
| Rute `PATCH admin/settings/audit-retention` menerima SATU kelompok per permintaan; simpan tidak pernah menghapus catatan.
*/

const AUDIT_RETENTION_URL = '/admin/settings/audit-retention';

beforeEach(function () {
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->capacity = SystemSetting::factory()->create(['key' => 'help_contact_phone', 'value' => '0751 123456']);
});

/** Nilai tersimpan peta masa simpan (null = belum ada barisnya). @return array<string, int|null>|null */
function storedRetention(): ?array
{
    $row = SystemSetting::query()->find('audit_retention');

    return $row?->value;
}

function seedRetention(array $map): SystemSetting
{
    return SystemSetting::factory()->create(['key' => 'audit_retention', 'value' => $map]);
}

it('D-603: rute bernama admin.settings.audit-retention.update di PATCH admin/settings/audit-retention', function () {
    expect(route('admin.settings.audit-retention.update', absolute: false))->toBe(AUDIT_RETENTION_URL);
});

it('D-602, D-603: superadmin menyimpan satu kelompok; baris dibuat bila belum ada, pengubah tercatat, audit system-settings whitelist, toast server', function (string $logName, string $label, string|int $retention, ?int $stored, int|string $auditAfter) {
    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, [
        'log_name' => $logName, 'retention' => $retention,
        'updated_by_user_id' => 999, 'key' => 'help_contact_phone', 'value' => '77',
    ])->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $row = SystemSetting::query()->findOrFail('audit_retention');
    expect($row->value)->toBe([$logName => $stored])->and($row->updated_by_user_id)->toBe($this->admin->id)
        ->and($this->capacity->refresh()->value)->toBe('0751 123456');
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('system-settings')->and($audit->description)->toBe('update_audit_retention')
        ->and($audit->causer_id)->toBe($this->admin->id)->and($audit->subject_type)->toBeNull()
        ->and($audit->properties->all())->toEqual([
            'key' => 'audit_retention', 'log_name' => $logName, 'before' => ['retention' => 1], 'after' => ['retention' => $auditAfter],
        ]);
    $this->get('/admin/settings')->assertInertia(fn ($page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => "Masa simpan {$label} disimpan."]));
})->with([
    'auth 3 tahun' => ['auth', 'Akun & login', 3, 3, 3],
    'access 2 tahun (teks formulir)' => ['access', 'Hak akses', '2', 2, 2],
    'patients 10 tahun' => ['patients', 'Data pasien', '10', 10, 10],
    'reports selamanya' => ['reports', 'Laporan', 'forever', null, 'forever'],
    'bank tindakan 2 tahun' => ['treatments', 'Bank tindakan', 2, 2, 2],
    'whatsapp 5 tahun' => ['whatsapp', 'WhatsApp', 5, 5, 5],
    'pengiriman whatsapp 5 tahun (D-826, PK-44.13)' => ['whatsapp-deliveries', 'Pengiriman WhatsApp', 5, 5, 5],
]);

it('D-602: kelompok lain di peta tidak berubah; nilai sebelumnya diaudit apa adanya (Selamanya = forever)', function () {
    seedRetention(['auth' => 3, 'schedules' => null]);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'schedules', 'retention' => 5, 'confirm_shorten' => true])->assertSessionHasNoErrors();

    expect(storedRetention())->toBe(['auth' => 3, 'schedules' => 5]);
    expect(Activity::query()->sole()->properties->all())->toEqual([
        'key' => 'audit_retention', 'log_name' => 'schedules', 'before' => ['retention' => 'forever'], 'after' => ['retention' => 5],
    ]);
});

it('D-603: nilai sama (termasuk bawaan 1 tahun yang belum tersimpan) tidak menulis apa pun dan tidak diaudit', function (?array $seed, string $logName, string|int $retention) {
    if ($seed !== null) {
        $row = seedRetention($seed);
        $before = $row->refresh()->getRawOriginal();
        $this->travel(2)->minutes();
    }

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => $logName, 'retention' => $retention])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $this->assertDatabaseCount('activity_log', 0);
    if ($seed === null) {
        $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    } else {
        expect($row->refresh()->getRawOriginal())->toBe($before);
    }
})->with([
    'bawaan 1 tahun, belum ada baris' => [null, 'auth', 1],
    'bawaan 1 tahun, baris ada tanpa kelompok itu' => [['access' => 3], 'auth', '1'],
    '3 tahun tersimpan' => [['auth' => 3], 'auth', 3],
    'selamanya tersimpan' => [['auth' => null], 'auth', 'forever'],
]);

it('D-603: memendekkan tanpa confirm_shorten ditolak 422 tanpa perubahan atau audit; dengan konfirmasi tersimpan', function (array $seed, string|int $retention) {
    $row = seedRetention($seed);
    $before = $row->refresh()->getRawOriginal();

    foreach ([[], ['confirm_shorten' => false], ['confirm_shorten' => 0]] as $extra) {
        $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => $retention, ...$extra])
            ->assertUnprocessable()->assertJsonValidationErrors(['confirm_shorten']);
    }
    expect($row->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => $retention, 'confirm_shorten' => true])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();
    expect(storedRetention()['auth'])->toBe((int) $retention);
    $this->assertDatabaseCount('activity_log', 1);
})->with([
    '10 ke 2' => [['auth' => 10], 2],
    '3 ke 1' => [['auth' => 3], 1],
    '5 ke 3' => [['auth' => 5], 3],
]);

it('D-603: memendekkan dari Selamanya juga wajib konfirmasi', function () {
    $row = seedRetention(['auth' => null]);

    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['confirm_shorten']);
    expect(storedRetention())->toBe(['auth' => null]);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 10, 'confirm_shorten' => '1'])->assertSessionHasNoErrors();
    expect(storedRetention())->toBe(['auth' => 10]);
    expect($row->refresh()->updated_by_user_id)->toBe($this->admin->id);
});

it('D-603: memperpanjang tidak butuh konfirmasi', function (array $seed, string|int $retention, ?int $stored) {
    seedRetention($seed);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => $retention])->assertSessionHasNoErrors();

    expect(storedRetention()['auth'])->toBe($stored);
})->with([
    '3 ke 10' => [['auth' => 3], 10, 10],
    '2 ke selamanya' => [['auth' => 2], 'forever', null],
    'bawaan ke 2' => [['access' => 2], 2, 2],
]);

it('D-451, D-603: kelompok terkunci ditolak server 422 tanpa perubahan, tanpa baris, tanpa audit', function (string $logName) {
    foreach (['forever', 1, 10] as $retention) {
        $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => $logName, 'retention' => $retention, 'confirm_shorten' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['log_name']);
    }

    $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['medical-records', 'medical-files', 'medical-edit-rights', 'system-settings']);

it('D-603: log_name di luar dua belas kelompok yang dapat diatur ditolak 422', function (mixed $logName) {
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => $logName, 'retention' => 2])
        ->assertUnprocessable()->assertJsonValidationErrors(['log_name']);

    $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['default', 'log-masa-depan', '', null, 'array' => [['auth']], 'AUTH']);

it('D-602, D-603: pilihan tetap saja (1, 2, 3, 5, 10, forever); 30 hari, 400 hari, nol, pecahan, teks lain ditolak 422', function (mixed $retention) {
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => $retention, 'confirm_shorten' => true])
        ->assertUnprocessable()->assertJsonValidationErrors(['retention']);

    $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    $this->assertDatabaseCount('activity_log', 0);
})->with([30, 365, 400, 0, -1, 4, 11, 1.5, '1.5', 'Forever', 'selamanya', 'null', '', null, 'array' => [[2]], true]);

it('D-603: retention wajib ada dan confirm_shorten harus boolean bila dikirim', function () {
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'auth'])
        ->assertUnprocessable()->assertJsonValidationErrors(['retention']);
    seedRetention(['auth' => 5]);
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 2, 'confirm_shorten' => 'mungkin'])
        ->assertUnprocessable()->assertJsonValidationErrors(['confirm_shorten']);

    expect(storedRetention())->toBe(['auth' => 5]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-603: menyimpan masa simpan tidak menghapus catatan apa pun, bahkan yang sudah lewat batas baru', function () {
    seedRetention(['auth' => 10]);
    $ids = [];
    foreach (['auth', 'auth', 'access', 'medical-records', 'system-settings'] as $i => $logName) {
        $ids[] = DB::table('activity_log')->insertGetId([
            'log_name' => $logName, 'description' => 'contoh', 'created_at' => now()->subDays(400 + $i), 'updated_at' => now()->subDays(400 + $i),
        ]);
    }

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 1, 'confirm_shorten' => true])->assertSessionHasNoErrors();

    expect(DB::table('activity_log')->whereIn('id', $ids)->count())->toBe(5);
});

it('D-603, D-625: audit_retention tidak dapat ditulis lewat PATCH /admin/settings (rute simpan umum sudah tidak ada, 405) dan nilainya tak berubah', function () {
    $row = seedRetention(['auth' => 3]);
    $before = $row->refresh()->getRawOriginal();
    $capacityBefore = $this->capacity->refresh()->getRawOriginal();

    foreach ([12, '12', 3] as $value) {
        $this->actingAs($this->admin)->patchJson('/admin/settings', ['key' => 'audit_retention', 'value' => $value])->assertStatus(405);
    }

    expect($row->refresh()->getRawOriginal())->toBe($before)->and($this->capacity->refresh()->getRawOriginal())->toBe($capacityBefore);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-603, D-625: PATCH /admin/settings tidak membuat baris audit_retention yang belum ada (405, tanpa baris baru)', function () {
    $this->actingAs($this->admin)->patchJson('/admin/settings', ['key' => 'audit_retention', 'value' => 12])->assertStatus(405);

    $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
});

it('D-603, D-108: hanya Superadmin pemegang settings.manage; role lain dan pemegang izin langsung 403, tamu ke login', function () {
    $payload = ['log_name' => 'auth', 'retention' => 3];
    foreach (['patient', 'doctor', 'assistant', 'admin'] as $role) {
        $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole($role))->patchJson(AUDIT_RETENTION_URL, $payload)->assertForbidden();
    }
    $this->actingAs(User::factory()->withCurrentConsent()->create()->givePermissionTo('settings.manage'))->patchJson(AUDIT_RETENTION_URL, $payload)->assertForbidden();
    $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole('admin')->givePermissionTo('settings.manage'))->patchJson(AUDIT_RETENTION_URL, $payload)->assertForbidden();
    // Ditolak sebelum validasi: isi tidak sah pun 403, bukan 422.
    $this->patchJson(AUDIT_RETENTION_URL, [])->assertForbidden();

    Role::findByName('superadmin')->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, $payload)->assertForbidden();

    auth()->forgetGuards();
    $this->patch(AUDIT_RETENTION_URL, $payload)->assertRedirect(route('login'));
    $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-603: audit gagal membatalkan penyimpanan (satu transaksi)', function () {
    $row = seedRetention(['auth' => 3]);
    $before = $row->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 10]))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    expect($row->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-603: catatan perubahan masa simpan tampil di halaman audit Superadmin dengan kelompok dan nilai lama baru (whitelist)', function () {
    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 5])->assertSessionHasNoErrors();

    $this->get('/admin/audit-log')->assertOk()->assertInertia(fn ($page) => $page
        ->where('logs.data.0.log_name', 'system-settings')
        ->where('logs.data.0.action_label', 'Ubah masa simpan catatan aktivitas')
        ->where('logs.data.0.detail', [
            'restricted' => false, 'info' => ['key' => 'audit_retention', 'log_name' => 'auth'],
            'before' => ['retention' => 1], 'after' => ['retention' => 5], 'changed_fields' => null,
        ]));
});

// ---------------------------------------------------------------- baris "Pengiriman WhatsApp" (PK-44.13, D-825, D-826)

it('D-826, D-603, PK-44.13: whatsapp-deliveries memperpanjang 1 → 5 tahun tanpa konfirmasi, tersimpan di kunci audit_retention yang sama, toast dari server', function () {
    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 5])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    expect(storedRetention())->toBe(['whatsapp-deliveries' => 5]);
    $this->get('/admin/settings')->assertInertia(fn ($page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Masa simpan Pengiriman WhatsApp disimpan.']));
});

it('D-826, D-603, PK-44.13: whatsapp-deliveries memperpendek 2 → 1 tanpa confirm_shorten ditolak (302 balik dengan galat, 422 untuk JSON) tanpa perubahan dan tanpa audit; dengan konfirmasi tersimpan dan teraudit persis', function () {
    $row = seedRetention(['whatsapp-deliveries' => 2]);
    $before = $row->refresh()->getRawOriginal();

    $this->actingAs($this->admin)->from('/admin/settings')->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 1])
        ->assertRedirect('/admin/settings')->assertSessionHasErrors('confirm_shorten');
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['confirm_shorten']);
    expect($row->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 1, 'confirm_shorten' => true])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    expect(storedRetention())->toBe(['whatsapp-deliveries' => 1]);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('system-settings')->and($audit->description)->toBe('update_audit_retention')
        ->and($audit->causer_id)->toBe($this->admin->id)
        ->and($audit->properties->all())->toEqual([
            'key' => 'audit_retention', 'log_name' => 'whatsapp-deliveries', 'before' => ['retention' => 2], 'after' => ['retention' => 1],
        ]);
});

it('D-603, D-826, PK-44.13, kasus 12: nilai sama untuk whatsapp-deliveries (termasuk bawaan 1 tahun yang belum tersimpan) tidak menulis apa pun dan tidak diaudit', function (?array $seed, string|int $retention) {
    if ($seed !== null) {
        $row = seedRetention($seed);
        $before = $row->refresh()->getRawOriginal();
        $this->travel(2)->minutes();
    }

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => $retention])
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $this->assertDatabaseCount('activity_log', 0);
    if ($seed === null) {
        $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    } else {
        expect($row->refresh()->getRawOriginal())->toBe($before);
    }
})->with([
    'bawaan 1 tahun, belum ada baris' => [null, 1],
    'bawaan 1 tahun, baris ada tanpa kunci itu' => [['auth' => 3], '1'],
    '3 tahun tersimpan' => [['whatsapp-deliveries' => 3], 3],
    'selamanya tersimpan' => [['whatsapp-deliveries' => null], 'forever'],
]);

it('D-602, D-826, PK-44.13, kasus 8: menyimpan auth sesudah whatsapp-deliveries (dan sebaliknya) mempertahankan nilai keduanya di peta (nilai diperiksa per kunci dengan tipe persis)', function () {
    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 3])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 5])->assertSessionHasNoErrors();
    $map = storedRetention();
    expect($map)->toHaveCount(2);
    expect($map['whatsapp-deliveries'])->toBe(3);
    expect($map['auth'])->toBe(5);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 'forever'])->assertSessionHasNoErrors();
    $map = storedRetention();
    expect($map)->toHaveCount(2);
    expect(array_key_exists('whatsapp-deliveries', $map))->toBeTrue();
    expect($map['whatsapp-deliveries'])->toBeNull();
    expect($map['auth'])->toBe(5);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'auth', 'retention' => 2, 'confirm_shorten' => true])->assertSessionHasNoErrors();
    $map = storedRetention();
    expect($map)->toHaveCount(2);
    expect(array_key_exists('whatsapp-deliveries', $map))->toBeTrue();
    expect($map['whatsapp-deliveries'])->toBeNull();
    expect($map['auth'])->toBe(2);
    $this->assertDatabaseCount('activity_log', 4);
});

it('D-603, D-826, PK-44.13, kasus 12: retention di luar pilihan (0, 4, "selamanya", pecahan, true) untuk whatsapp-deliveries → 422 dengan pesan yang sudah ada, tanpa perubahan dan tanpa audit', function (mixed $retention) {
    $this->actingAs($this->admin)->patchJson(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => $retention, 'confirm_shorten' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['retention' => 'Pilih masa simpan: 1, 2, 3, 5, 10 tahun atau Selamanya.']);

    $this->assertDatabaseMissing('system_settings', ['key' => 'audit_retention']);
    $this->assertDatabaseCount('activity_log', 0);
})->with([0, 4, 'selamanya', 1.5, '1.5', true]);

it('D-603, D-826, D-108, PK-44.13, kasus 11: whatsapp-deliveries hanya Superadmin pemegang settings.manage; Admin cabang, dokter, asisten, pasien 403 tanpa perubahan dan tanpa audit', function () {
    seedRetention(['whatsapp-deliveries' => 3]);
    $payload = ['log_name' => 'whatsapp-deliveries', 'retention' => 5];

    foreach (['admin', 'doctor', 'assistant', 'patient'] as $role) {
        $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole($role))->patchJson(AUDIT_RETENTION_URL, $payload)->assertForbidden();
    }

    expect(storedRetention())->toBe(['whatsapp-deliveries' => 3]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-826, D-603, PK-44.13: catatan perubahan whatsapp-deliveries tampil di halaman audit Superadmin dengan log_name dan nilai lama baru (whitelist)', function () {
    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 5])->assertSessionHasNoErrors();

    $this->get('/admin/audit-log')->assertOk()->assertInertia(fn ($page) => $page
        ->where('logs.data.0.log_name', 'system-settings')
        ->where('logs.data.0.detail', [
            'restricted' => false, 'info' => ['key' => 'audit_retention', 'log_name' => 'whatsapp-deliveries'],
            'before' => ['retention' => 1], 'after' => ['retention' => 5], 'changed_fields' => null,
        ]));
});

it('D-603, D-826, PK-44.13: menyimpan whatsapp-deliveries tidak menghapus catatan pengiriman maupun catatan aktivitas, bahkan yang sudah lewat batas baru', function () {
    seedRetention(['whatsapp-deliveries' => 10]);
    $old = now()->subDays(400);
    DB::table('whatsapp_delivery_attempts')->insert([
        'otp_challenge_id' => null, 'request_id' => '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40', 'attempt_number' => 1,
        'delivery_state' => 'accepted_by_client', 'created_at' => $old, 'updated_at' => $old,
    ]);
    DB::table('activity_log')->insert(['log_name' => 'whatsapp', 'description' => 'contoh', 'created_at' => $old, 'updated_at' => $old]);

    $this->actingAs($this->admin)->patch(AUDIT_RETENTION_URL, ['log_name' => 'whatsapp-deliveries', 'retention' => 1, 'confirm_shorten' => true])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('whatsapp_delivery_attempts', 1);
    expect(DB::table('activity_log')->where('log_name', 'whatsapp')->count())->toBe(1);
});
