<?php

use App\Actions\Consents\PublishConsentText;
use App\Enums\AssignmentStatus;
use App\Enums\ConsentType;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * OPS-09, TC-53, domains/11-admin-settings/spec.md §4, D-216 (keputusan orchestrator + user untuk MT-T8.3-03 bagian A), domains/11-admin-settings/data.md §1,
 * 04-security-privacy.md §Audit (`consents`). Halaman React dibuat bagian B (D-217): `withoutVite()` dan argumen `false` pada `component()` dilepas.
 * Pola mengikuti ToothConditionManagementTest.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 03:00:00', 'UTC'));
    $this->v1 = ConsentText::factory()->create([
        'version' => 1, 'title' => 'Judul Versi Satu', 'body' => 'Isi **versi satu**.', 'is_active' => true,
        'published_at' => '2026-11-07 09:00:00',
    ]);
    $this->admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->payload = ['consent_type' => 'privacy_notice', 'title' => 'Judul Versi Baru', 'body' => "Isi **baru**.\n\n1. Butir satu."];
});

it('OPS-09, D-216: kontrak route dan props daftar versi urut versi terbesar dengan whitelist Resource', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'title' => 'Versi Dua', 'body' => 'Rahasia isi dua', 'published_by_user_id' => $this->admin->id]);

    $this->actingAs($this->admin)->get('/admin/consent-texts')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/consent-texts/index')->has('consentTexts.data', 2)
        ->where('consentTexts.data.0', [
            'id' => $v2->id, 'consent_type' => 'privacy_notice', 'version' => 2, 'title' => 'Versi Dua', 'is_active' => false,
            'published_at' => null, 'created_at' => '2026-11-14T03:00:00.000000Z',
        ])
        ->where('consentTexts.data.1', [
            'id' => $this->v1->id, 'consent_type' => 'privacy_notice', 'version' => 1, 'title' => 'Judul Versi Satu', 'is_active' => true,
            'published_at' => '2026-11-07T09:00:00.000000Z', 'created_at' => '2026-11-14T03:00:00.000000Z',
        ])
        ->where('consentTypes', [['value' => 'privacy_notice', 'label' => ConsentType::PrivacyNotice->label()]])
        ->missing('consentTexts.data.0.body')->missing('consentTexts.data.0.published_by_user_id'));

    expect(route('admin.consent-texts.index', absolute: false))->toBe('/admin/consent-texts')
        ->and(route('admin.consent-texts.show', 123, absolute: false))->toBe('/admin/consent-texts/123')
        ->and(route('admin.consent-texts.store', absolute: false))->toBe('/admin/consent-texts')
        ->and(route('admin.consent-texts.activate', 123, absolute: false))->toBe('/admin/consent-texts/123/activate');
});

it('OPS-09, D-216: detail versi mengirim isi lengkap tanpa penerbit; versi lama tetap bisa dibuka', function () {
    $old = ConsentText::factory()->create(['version' => 7, 'title' => 'Versi Lama', 'body' => "Paragraf.\n\n1. Satu\n2. Dua", 'is_active' => false]);

    $this->actingAs($this->admin)->get('/admin/consent-texts/'.$old->id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/consent-texts/show')
        ->where('consentText', [
            'id' => $old->id, 'consent_type' => 'privacy_notice', 'version' => 7, 'title' => 'Versi Lama',
            'body' => "Paragraf.\n\n1. Satu\n2. Dua", 'is_active' => false, 'published_at' => null,
            'created_at' => '2026-11-14T03:00:00.000000Z',
        ])
        ->where('consentTypes', [['value' => 'privacy_notice', 'label' => ConsentType::PrivacyNotice->label()]])
        ->missing('consentText.published_by_user_id'));
});

it('OPS-09, D-216: simpan membuat versi baru nonaktif; versi aktif lama, toast, redirect ke detail, dan audit create', function () {
    $response = $this->actingAs($this->admin)->post('/admin/consent-texts', $this->payload + [
        'version' => 99, 'is_active' => true, 'published_by_user_id' => $this->admin->id, 'published_at' => '2000-01-01 00:00:00', 'id' => 999999,
    ]);

    $new = ConsentText::query()->where('version', 2)->sole();
    $response->assertSessionHasNoErrors()->assertRedirect('/admin/consent-texts/'.$new->id)
        ->assertInertiaFlash('toast', [
            'type' => 'success', 'message' => 'Versi 2 teks persetujuan berhasil disimpan. Aktifkan agar berlaku.',
        ]);
    expect($new->consent_type)->toBe(ConsentType::PrivacyNotice)->and($new->title)->toBe('Judul Versi Baru')
        ->and($new->body)->toBe("Isi **baru**.\n\n1. Butir satu.")->and($new->is_active)->toBeFalse()
        ->and($new->published_by_user_id)->toBeNull()->and($new->published_at)->toBeNull()->and($new->id)->not->toBe(999999);
    expect(ConsentText::query()->count())->toBe(2)->and($this->v1->refresh()->is_active)->toBeTrue();

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('consents')->and($audit->description)->toBe('create_consent_text')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->admin->id)
        ->and($audit->subject_type)->toBe(ConsentText::class)->and($audit->subject_id)->toBe($new->id)
        ->and($audit->properties->all())->toEqual(['consent_type' => 'privacy_notice', 'version' => 2]);
});

it('OPS-09, D-216: nomor versi = versi terbesar + 1 meski ada lubang atau versi nonaktif lebih tinggi', function () {
    ConsentText::factory()->create(['version' => 5, 'is_active' => false]);

    $this->actingAs($this->admin)->post('/admin/consent-texts', $this->payload)->assertSessionHasNoErrors();
    $this->post('/admin/consent-texts', $this->payload)->assertSessionHasNoErrors();

    expect(ConsentText::query()->orderBy('version')->pluck('version')->all())->toBe([1, 5, 6, 7]);
});

it('OPS-09, D-216, D-59: isi disimpan apa adanya tanpa strip_tags dan tidak pernah dieksekusi (tepi spasi saja dipangkas)', function () {
    $body = "<script>alert('x')</script> **tebal** & <b>miring</b>\r\n\r\n1. Satu";

    $this->actingAs($this->admin)->post('/admin/consent-texts', ['body' => "  {$body}  ", 'title' => '  <i>Judul</i>  '] + $this->payload)
        ->assertSessionHasNoErrors();

    $new = ConsentText::query()->where('version', 2)->sole();
    expect($new->body)->toBe($body)->and($new->title)->toBe('<i>Judul</i>');
});

it('OPS-09, D-216: batas panjang diterima persis (judul 200, isi 20000 karakter)', function () {
    $this->actingAs($this->admin)->post('/admin/consent-texts', [
        'title' => str_repeat('j', 200), 'body' => str_repeat('b', 20000),
    ] + $this->payload)->assertSessionHasNoErrors();

    $new = ConsentText::query()->where('version', 2)->sole();
    expect(mb_strlen($new->title))->toBe(200)->and(mb_strlen($new->body))->toBe(20000);
});

it('OPS-09, TC-53, D-216: aktifkan = hanya satu aktif; versi lama nonaktif; penerbit, waktu, toast, dan audit publish', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);

    $this->actingAs($this->admin)->post('/admin/consent-texts/'.$v2->id.'/activate', [
        'is_active' => false, 'version' => 50, 'published_by_user_id' => 0, 'published_at' => '2000-01-01 00:00:00',
    ])->assertSessionHasNoErrors()->assertRedirect('/admin/consent-texts')
        ->assertInertiaFlash('toast', [
            'type' => 'success', 'message' => 'Versi 2 teks persetujuan diaktifkan. Semua pengguna akan diminta menyetujui ulang.',
        ]);

    expect($v2->refresh()->is_active)->toBeTrue()->and($v2->version)->toBe(2)
        ->and($v2->published_by_user_id)->toBe($this->admin->id)->and($v2->published_at->toDateTimeString())->toBe('2026-11-14 03:00:00');
    expect($this->v1->refresh()->is_active)->toBeFalse()->and($this->v1->published_at->toDateTimeString())->toBe('2026-11-07 09:00:00');
    expect(ConsentText::query()->where('is_active', true)->pluck('id')->all())->toBe([$v2->id]);

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('consents')->and($audit->description)->toBe('publish_consent_text')
        ->and($audit->causer_id)->toBe($this->admin->id)->and($audit->subject_type)->toBe(ConsentText::class)
        ->and($audit->subject_id)->toBe($v2->id)
        ->and($audit->properties->all())->toEqual(['consent_type' => 'privacy_notice', 'version' => 2, 'previous_version' => 1]);
});

it('OPS-09, D-216: Action merapikan data lama dengan dua versi aktif menjadi satu aktif', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => true]);
    $v3 = ConsentText::factory()->create(['version' => 3, 'is_active' => false]);

    app(PublishConsentText::class)->handle($v3, $this->admin);

    expect(ConsentText::query()->where('is_active', true)->pluck('id')->all())->toBe([$v3->id])
        ->and($v2->refresh()->is_active)->toBeFalse()->and($this->v1->refresh()->is_active)->toBeFalse();
});

it('OPS-09, D-216 (keputusan USER): mengaktifkan versi lama (rollback) boleh dan tercatat di audit', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => true, 'published_at' => '2026-11-10 00:00:00']);
    $this->v1->update(['is_active' => false]);
    Consent::factory()->create(['user_id' => $this->admin->id, 'consent_text_id' => $v2->id]);

    $this->actingAs($this->admin)->post('/admin/consent-texts/'.$this->v1->id.'/activate')
        ->assertSessionHasNoErrors()->assertRedirect('/admin/consent-texts');

    expect($this->v1->refresh()->is_active)->toBeTrue()->and($this->v1->published_by_user_id)->toBe($this->admin->id)
        ->and($this->v1->published_at->toDateTimeString())->toBe('2026-11-14 03:00:00')
        ->and($v2->refresh()->is_active)->toBeFalse();
    expect(Activity::query()->sole()->properties->all())
        ->toEqual(['consent_type' => 'privacy_notice', 'version' => 1, 'previous_version' => 2]);
});

it('OPS-09, D-220 (2), D-223: rollback ke versi yang pernah diterbitkan memakai toast baru; versi yang belum pernah diterbitkan memakai toast lama', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => true, 'published_at' => '2026-11-10 00:00:00']);
    $v3 = ConsentText::factory()->create(['version' => 3, 'is_active' => false, 'published_at' => null]);
    $this->v1->update(['is_active' => false]);
    Consent::factory()->create(['user_id' => $this->admin->id, 'consent_text_id' => $v2->id]);

    $this->actingAs($this->admin)->post('/admin/consent-texts/'.$this->v1->id.'/activate')
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', [
            'type' => 'success', 'message' => 'Versi 1 teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.',
        ]);

    $this->actingAs($this->admin)->post('/admin/consent-texts/'.$v3->id.'/activate')
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', [
            'type' => 'success', 'message' => 'Versi 3 teks persetujuan diaktifkan. Semua pengguna akan diminta menyetujui ulang.',
        ]);
});

it('OPS-09, D-216: Action mencatat previous_version null bila tidak ada versi aktif sebelumnya', function () {
    $this->v1->update(['is_active' => false]);
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);

    app(PublishConsentText::class)->handle($v2, $this->admin);

    expect(Activity::query()->sole()->properties->all())
        ->toEqual(['consent_type' => 'privacy_notice', 'version' => 2, 'previous_version' => null]);
});

it('OPS-09, D-216, pola system-settings: mengaktifkan versi yang sudah aktif = tanpa tulis, tanpa audit, tetap sukses', function () {
    $before = $this->v1->refresh()->getRawOriginal();
    $this->travel(2)->minutes();

    $this->actingAs($this->admin)->post('/admin/consent-texts/'.$this->v1->id.'/activate')
        ->assertSessionHasNoErrors()->assertRedirect('/admin/consent-texts')
        ->assertInertiaFlash('toast', [
            'type' => 'success', 'message' => 'Versi 1 teks persetujuan diaktifkan. Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.',
        ]);

    expect($this->v1->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

dataset('input teks persetujuan invalid', [
    'judul kosong' => ['title', '', 'Judul wajib diisi.'],
    'judul null' => ['title', null, 'Judul wajib diisi.'],
    'judul spasi saja' => ['title', '   ', 'Judul wajib diisi.'],
    'judul bukan teks' => ['title', ['a'], 'Judul harus berupa teks.'],
    'judul 201 karakter' => ['title', str_repeat('j', 201), 'Judul tidak boleh lebih dari 200 karakter.'],
    'isi kosong' => ['body', '', 'Isi teks wajib diisi.'],
    'isi null' => ['body', null, 'Isi teks wajib diisi.'],
    'isi bukan teks' => ['body', ['a'], 'Isi teks harus berupa teks.'],
    'isi 20001 karakter' => ['body', str_repeat('b', 20001), 'Isi teks tidak boleh lebih dari 20000 karakter.'],
    'jenis kosong' => ['consent_type', '', 'Jenis persetujuan tidak dikenal.'],
    'jenis null' => ['consent_type', null, 'Jenis persetujuan tidak dikenal.'],
    'jenis tidak dikenal' => ['consent_type', 'marketing', 'Jenis persetujuan tidak dikenal.'],
    'jenis bukan teks' => ['consent_type', ['privacy_notice'], 'Jenis persetujuan tidak dikenal.'],
]);

it('OPS-09, D-216: simpan menolak input invalid dengan pesan Indonesia tanpa menyimpan atau mengaudit', function (string $field, mixed $value, string $message) {
    $this->actingAs($this->admin)->postJson('/admin/consent-texts', [$field => $value] + $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    expect(ConsentText::query()->count())->toBe(1);
    $this->assertDatabaseCount('activity_log', 0);
})->with('input teks persetujuan invalid');

it('OPS-09, D-216: field wajib yang tidak dikirim ditolak per key', function (string $field, string $message) {
    $payload = $this->payload;
    unset($payload[$field]);

    $this->actingAs($this->admin)->postJson('/admin/consent-texts', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    expect(ConsentText::query()->count())->toBe(1);
})->with([
    ['title', 'Judul wajib diisi.'], ['body', 'Isi teks wajib diisi.'], ['consent_type', 'Jenis persetujuan tidak dikenal.'],
]);

it('OPS-09, D-216: tidak ada route ubah, hapus, atau nonaktifkan; versi tidak pernah berubah atau hilang', function () {
    $before = $this->v1->refresh()->getRawOriginal();

    $this->actingAs($this->admin);
    foreach (['patch', 'put', 'delete'] as $method) {
        $this->{$method}('/admin/consent-texts/'.$this->v1->id, ['title' => 'Diretas'])->assertStatus(405);
    }
    $this->delete('/admin/consent-texts')->assertStatus(405);
    $this->post('/admin/consent-texts/'.$this->v1->id.'/deactivate')->assertNotFound();
    $this->post('/admin/consent-texts/'.$this->v1->id)->assertStatus(405);

    expect(ConsentText::query()->count())->toBe(1)->and($this->v1->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('ACCESS-08, D-216: tamu diarahkan login pada setiap endpoint teks persetujuan', function () {
    $this->get('/admin/consent-texts')->assertRedirect(route('login'));
    $this->get('/admin/consent-texts/'.$this->v1->id)->assertRedirect(route('login'));
    $this->post('/admin/consent-texts', $this->payload)->assertRedirect(route('login'));
    $this->post('/admin/consent-texts/'.$this->v1->id.'/activate')->assertRedirect(route('login'));
});

it('ACCESS-08, D-216: role bawaan selain superadmin ditolak tanpa perubahan atau audit', function (string $role) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole($role);
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => Doctor::factory()->for($this->admin), 'branch_id' => Branch::factory(),
            'assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }

    $this->actingAs($user)->get('/admin/consent-texts')->assertForbidden();
    $this->get('/admin/consent-texts/'.$v2->id)->assertForbidden();
    $this->post('/admin/consent-texts', $this->payload)->assertForbidden();
    $this->post('/admin/consent-texts/'.$v2->id.'/activate')->assertForbidden();

    expect(ConsentText::query()->count())->toBe(2)->and($v2->refresh()->is_active)->toBeFalse()->and($this->v1->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('activity_log', 0);
})->with(['patient', 'assistant', 'doctor', 'admin']);

it('ACCESS-09, D-216, D-244 (P4), D-439, D-555: pemegang consent-texts.manage eksplisit non-Admin ditolak mengelola teks persetujuan (403)', function () {
    // D-244 (3): Admin tanpa cabang ditolak gerbang; D-439, D-577: izin langsung tanpa role Superadmin tidak membuka teks persetujuan.
    $user = User::factory()->withCurrentConsent()->create();
    $user->givePermissionTo('consent-texts.manage');
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);

    $this->actingAs($user)->get('/admin/consent-texts')->assertForbidden();
    $this->post('/admin/consent-texts', $this->payload)->assertForbidden();
    $this->get('/admin/consent-texts/'.$v2->id)->assertForbidden();
    $this->post('/admin/consent-texts/'.$v2->id.'/activate')->assertForbidden();

    expect(ConsentText::query()->count())->toBe(2)->and($v2->refresh()->is_active)->toBeFalse()->and($this->v1->refresh()->is_active)->toBeTrue()
        ->and(Activity::query()->where('causer_id', $user->id)->count())->toBe(0);
});

it('ACCESS-08, D-216: superadmin tanpa consent-texts.manage tidak mendapat bypass', function () {
    Role::findByName('superadmin')->revokePermissionTo('consent-texts.manage');
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);

    $this->actingAs($this->admin)->get('/admin/consent-texts')->assertForbidden();
    $this->get('/admin/consent-texts/'.$v2->id)->assertForbidden();
    $this->post('/admin/consent-texts', $this->payload)->assertForbidden();
    $this->post('/admin/consent-texts/'.$v2->id.'/activate')->assertForbidden();

    expect(ConsentText::query()->count())->toBe(2)->and($v2->refresh()->is_active)->toBeFalse();
});

it('AUTH-07, AUTH-15, D-216: gerbang password sementara dan persetujuan melindungi teks persetujuan', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);
    $this->admin->update(['must_change_password' => true]);
    $this->actingAs($this->admin)->get('/admin/consent-texts')->assertRedirect(route('temporary-password.edit'));
    $this->post('/admin/consent-texts', $this->payload)->assertRedirect(route('temporary-password.edit'));
    $this->post('/admin/consent-texts/'.$v2->id.'/activate')->assertRedirect(route('temporary-password.edit'));
    $this->admin->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->admin->id)->delete();
    $this->get('/admin/consent-texts')->assertRedirect(route('consent.edit'));
    $this->post('/admin/consent-texts', $this->payload)->assertRedirect(route('consent.edit'));
    $this->post('/admin/consent-texts/'.$v2->id.'/activate')->assertRedirect(route('consent.edit'));

    expect(ConsentText::query()->count())->toBe(2)->and($v2->refresh()->is_active)->toBeFalse();
});

it('OPS-05, D-216: audit gagal membatalkan simpan dan aktifkan (satu transaksi)', function () {
    $v2 = ConsentText::factory()->create(['version' => 2, 'is_active' => false]);
    $v1Before = $this->v1->refresh()->getRawOriginal();
    $v2Before = $v2->refresh()->getRawOriginal();
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('Audit tidak tersedia');
    });
    $this->withoutExceptionHandling();

    try {
        expect(fn () => $this->actingAs($this->admin)->post('/admin/consent-texts', $this->payload))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
        expect(fn () => $this->post('/admin/consent-texts/'.$v2->id.'/activate'))
            ->toThrow(RuntimeException::class, 'Audit tidak tersedia');
    } finally {
        Event::forget('eloquent.creating: '.Activity::class);
    }

    expect(ConsentText::query()->count())->toBe(2)->and($this->v1->refresh()->getRawOriginal())->toBe($v1Before)
        ->and($v2->refresh()->getRawOriginal())->toBe($v2Before);
    $this->assertDatabaseCount('activity_log', 0);
});
