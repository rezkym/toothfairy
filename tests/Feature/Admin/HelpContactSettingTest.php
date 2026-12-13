<?php

use App\Enums\AssignmentStatus;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Kontak bantuan klinik (PK-14): domains/11-admin-settings/spec.md §4 dan Keputusan & alasan D-610..D-613.
| Disimpan di system_settings lewat rute PATCH sendiri; nomor tidak pernah masuk audit.
*/

beforeEach(function () {
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    SystemSetting::factory()->create(['value' => 5]);
    $this->payload = ['help_contact_phone' => '0751 123456', 'help_contact_hours' => 'Senin–Sabtu, 08.00–16.00 WIB.'];
});

it('D-610: rute simpan kontak bantuan PATCH /admin/settings/help-contact', function () {
    expect(route('admin.settings.help-contact.update', absolute: false))->toBe('/admin/settings/help-contact');
});

it('D-610: prop helpContact null sebelum diisi dan systemSettings tidak berubah bentuk', function () {
    $this->actingAs($this->admin)->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/settings')
        ->where('systemSettings', ['default_session_capacity' => 5])
        ->where('helpContact', ['help_contact_phone' => null, 'help_contact_hours' => null]));
});

it('D-610, D-613: Superadmin menyimpan nomor dan jam layanan; props terisi dan toast tampil', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload)
        ->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $phone = SystemSetting::query()->findOrFail('help_contact_phone');
    $hours = SystemSetting::query()->findOrFail('help_contact_hours');
    expect($phone->value)->toBe('0751 123456')->and($phone->updated_by_user_id)->toBe($this->admin->id)
        ->and($hours->value)->toBe('Senin–Sabtu, 08.00–16.00 WIB.');

    $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->where('helpContact', ['help_contact_phone' => '0751 123456', 'help_contact_hours' => 'Senin–Sabtu, 08.00–16.00 WIB.'])
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Pengaturan berhasil disimpan.']));
});

it('D-611: nomor disimpan sesuai ketikan setelah trim, tanpa normalisasi 62', function (string $typed, string $stored) {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', ['help_contact_phone' => $typed])
        ->assertSessionHasNoErrors();

    expect(SystemSetting::query()->findOrFail('help_contact_phone')->value)->toBe($stored);
})->with([
    'telepon rumah' => ['  0751-123 456  ', '0751-123 456'],
    'tanda plus di depan' => ['+62 751 123456', '+62 751 123456'],
    'batas 8 angka' => ['12345678', '12345678'],
    'batas 15 angka' => ['123456789012345', '123456789012345'],
]);

it('D-610: kunci di luar daftar dan updated_by_user_id dari input diabaikan', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload + [
        'updated_by_user_id' => 999, 'other_setting' => 'x', 'default_session_capacity' => 999,
    ])->assertSessionHasNoErrors();

    expect(SystemSetting::query()->count())->toBe(3)
        ->and(SystemSetting::query()->findOrFail('default_session_capacity')->value)->toBe(5)
        ->and(SystemSetting::query()->findOrFail('help_contact_phone')->updated_by_user_id)->toBe($this->admin->id);
});

it('D-610, D-612: perubahan menulis satu audit update_system_setting hanya dengan nama kunci, tanpa nomor dan jam', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload)->assertSessionHasNoErrors();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('system-settings')->and($audit->description)->toBe('update_system_setting')
        ->and($audit->causer_id)->toBe($this->admin->id)
        ->and($audit->subject_type)->toBeNull()->and($audit->subject_id)->toBeNull()
        ->and($audit->properties->all())->toEqual(['keys' => ['help_contact_phone', 'help_contact_hours']]);
    expect(json_encode($audit->properties))->not->toContain('0751');
    expect(json_encode($audit->properties))->not->toContain('Senin');
});

it('D-610, D-612: hanya kunci yang berubah masuk audit', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload)->assertSessionHasNoErrors();
    Activity::query()->delete();

    $this->patch('/admin/settings/help-contact', array_replace($this->payload, ['help_contact_hours' => 'Setiap hari.']))
        ->assertSessionHasNoErrors();

    expect(Activity::query()->sole()->properties->all())->toEqual(['keys' => ['help_contact_hours']]);
});

it('D-610: nilai sama tidak menulis ulang aktor, waktu, maupun audit', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload)->assertSessionHasNoErrors();
    Activity::query()->delete();
    $before = SystemSetting::query()->orderBy('key')->get()->map->getRawOriginal()->all();

    $this->travel(2)->minutes();
    $other = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($other)->patch('/admin/settings/help-contact', $this->payload)->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    expect(SystemSetting::query()->orderBy('key')->get()->map->getRawOriginal()->all())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-613: jam layanan boleh dikosongkan; kosong tersimpan sebagai null dan tampil null', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload)->assertSessionHasNoErrors();

    $this->patch('/admin/settings/help-contact', ['help_contact_phone' => '0751 123456', 'help_contact_hours' => '   '])
        ->assertSessionHasNoErrors();

    $this->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->where('helpContact', ['help_contact_phone' => '0751 123456', 'help_contact_hours' => null]));
    expect(SystemSetting::query()->findOrFail('help_contact_hours')->value)->toBeNull();
});

it('D-613: jam layanan yang tidak dikirim tetap valid dan tidak membuat baris kosong', function () {
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', ['help_contact_phone' => '0751 123456'])
        ->assertSessionHasNoErrors();

    expect(SystemSetting::query()->where('key', 'help_contact_hours')->exists())->toBeFalse();
});

it('D-613, D-611: input tidak sah ditolak dengan galat Indonesia yang tidak memuat nilai yang diketik, tanpa tulis', function (array $input, string $field, string $message, string $typed) {
    $response = $this->actingAs($this->admin)->patchJson('/admin/settings/help-contact', $input)
        ->assertUnprocessable()->assertJsonValidationErrors([$field])->assertJsonPath('errors.'.$field.'.0', $message);

    if ($typed !== '') {
        expect($response->getContent())->not->toContain($typed);
    }
    expect(SystemSetting::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'nomor kosong' => [['help_contact_hours' => 'Setiap hari.'], 'help_contact_phone', 'Isi nomor bantuan klinik.', ''],
    'nomor spasi saja' => [['help_contact_phone' => '   '], 'help_contact_phone', 'Isi nomor bantuan klinik.', ''],
    'ada huruf' => [['help_contact_phone' => '0751 ABCD 1234'], 'help_contact_phone', 'Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.', 'ABCD'],
    'kurang dari 8 angka' => [['help_contact_phone' => '0751 12'], 'help_contact_phone', 'Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.', '0751 12'],
    'lebih dari 15 angka' => [['help_contact_phone' => '1234 5678 9012 3456'], 'help_contact_phone', 'Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.', '1234 5678 9012 3456'],
    'plus di tengah' => [['help_contact_phone' => '0751+123456'], 'help_contact_phone', 'Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.', '0751+123456'],
    'tanda kurung' => [['help_contact_phone' => '(0751) 123456'], 'help_contact_phone', 'Nomor bantuan klinik hanya boleh berisi angka, spasi, tanda hubung, dan tanda + di depan, dengan 8–15 angka.', '(0751) 123456'],
    'lebih dari 30 karakter' => [['help_contact_phone' => '0751'.str_repeat(' ', 27).'1234'], 'help_contact_phone', 'Nomor bantuan klinik maksimal 30 karakter.', ''],
    'jam lebih dari 100 karakter' => [['help_contact_phone' => '0751 123456', 'help_contact_hours' => str_repeat('a', 101)], 'help_contact_hours', 'Jam layanan maksimal 100 karakter.', ''],
]);

it('D-610: Admin cabang, dokter, asisten, dan pasien ditolak 403 sebelum validasi dan tanpa tulis', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }

    $this->actingAs($user)->patchJson('/admin/settings/help-contact', $this->payload)->assertForbidden();
    $this->patchJson('/admin/settings/help-contact', [])->assertForbidden();

    expect(SystemSetting::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'doctor', 'assistant', 'admin']);

it('D-610: tamu, sandi sementara, dan persetujuan tetap digerbang', function () {
    $this->patch('/admin/settings/help-contact', $this->payload)->assertRedirect(route('login'));
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload)->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->patch('/admin/settings/help-contact', $this->payload)->assertRedirect(route('consent.edit'));

    expect(SystemSetting::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-610: audit gagal membatalkan nilai kontak bantuan', function () {
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->admin)->patch('/admin/settings/help-contact', $this->payload))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    expect(SystemSetting::query()->count())->toBe(1);
});

it('D-610: rute kuota menolak kunci kontak bantuan dengan pesan key.enum dan tanpa tulis', function (string $key) {
    $this->actingAs($this->admin)->patchJson('/admin/settings', ['key' => $key, 'value' => 12])
        ->assertUnprocessable()->assertJsonValidationErrors(['key'])
        ->assertJsonPath('errors.key.0', 'Pengaturan ini tidak tersedia.');

    expect(SystemSetting::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['help_contact_phone', 'help_contact_hours']);
