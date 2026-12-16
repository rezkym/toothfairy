<?php

use App\Enums\FamilyRelationship;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/** Akun pasien dengan pasien diri sendiri dan satu anggota keluarga; nama tetap, bukan Faker. @return array{0: User, 1: Patient, 2: Patient} */
function profileAccountWithFamily(string $accountName, string $familyName): array
{
    $user = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => $accountName]);
    $self = Patient::query()->where('account_user_id', $user->id)->where('relationship_to_account', FamilyRelationship::Self)->sole();
    $family = Patient::factory()->create([
        'account_user_id' => $user->id, 'name' => $familyName, 'relationship_to_account' => FamilyRelationship::Child,
    ]);

    return [$user, $self, $family];
}

/** @return array<string, list<array<string, mixed>>> */
function profileBookingSnapshot(): array
{
    return collect(['appointments', 'appointment_events', 'appointment_sessions'])->mapWithKeys(
        fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all()],
    )->all();
}

it('AUTH-05, D-66: profil mengirim nama dan HP tanpa email atau kredensial', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('settings/profile')
        ->where('auth.user.name', $user->name)->where('auth.user.phone', $user->phone)
        ->missing('auth.user.email')->missing('auth.user.password')->missing('auth.user.remember_token'));
});

it('AUTH-05, D-66: simpan nama saja lalu kirim toast bahasa Indonesia', function () {
    $user = User::factory()->withCurrentConsent()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Profil Anda berhasil diperbarui.',
    ]));
});

it('AUTH-05, domains/01-auth-account/data.md §1: nama 150 karakter diterima', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $name = str_repeat('a', 150);
    $this->actingAs($user)->patch(route('profile.update'), ['name' => $name])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe($name);
});

it('AUTH-05, D-66, design/04-components/01-buttons-forms.md §5: nama 151 karakter ditolak dengan pesan galat bahasa Indonesia di kunci name', function () {
    $user = User::factory()->withCurrentConsent()->create();
    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => str_repeat('a', 151)])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['name' => 'Nama lengkap tidak boleh lebih dari 150 karakter.']);
});

it('AUTH-05, D-66: nama tidak valid ditolak tanpa perubahan data', function (mixed $name) {
    $user = User::factory()->withCurrentConsent()->create();
    $before = $user->refresh()->getRawOriginal();
    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => $name])
        ->assertRedirect(route('profile.edit'))->assertSessionHasErrors('name');
    expect($user->refresh()->getRawOriginal())->toBe($before);
})->with(['kosong' => [''], 'null' => [null], 'bukan string' => [[]], '151 karakter' => [str_repeat('a', 151)]]);

it('AUTH-05, D-66, D-486: profil tidak mengubah HP kredensial persetujuan atau akun lain; hanya nama pasien diri sendiri yang ikut berubah', function () {
    $user = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $otherUser = User::factory()->create();
    Patient::factory()->create(['account_user_id' => $user->id]);
    $self = Patient::query()->where('account_user_id', $user->id)->where('relationship_to_account', FamilyRelationship::Self)->sole();
    $before = $user->refresh()->getRawOriginal();
    $otherBefore = $otherUser->refresh()->getRawOriginal();
    $selfBefore = $self->getRawOriginal();
    $otherPatientsBefore = Patient::query()->whereKeyNot($self->id)->orderBy('id')->get()->toArray();
    $consentsBefore = Consent::query()->orderBy('id')->get()->toArray();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Nama Pemilik Baru', 'phone' => $otherUser->phone, 'email' => 'ignored@example.test',
        'password' => 'SandiSisipan!927', 'account_status' => 'inactive', 'must_change_password' => true,
        'id' => $otherUser->id, 'account_user_id' => $otherUser->id,
    ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe('Nama Pemilik Baru')
        ->and(collect($user->getRawOriginal())->except(['name', 'updated_at'])->all())
        ->toBe(collect($before)->except(['name', 'updated_at'])->all())
        ->and($otherUser->refresh()->getRawOriginal())->toBe($otherBefore)
        ->and($self->refresh()->name)->toBe('Nama Pemilik Baru')
        ->and(collect($self->getRawOriginal())->except(['name', 'updated_at'])->all())
        ->toBe(collect($selfBefore)->except(['name', 'updated_at'])->all())
        ->and(Patient::query()->whereKeyNot($self->id)->orderBy('id')->get()->toArray())->toBe($otherPatientsBefore)
        ->and(Consent::query()->orderBy('id')->get()->toArray())->toBe($consentsBefore);
});

it('AUTH-05, D-486: nama Profil baru ikut menjadi nama pasien diri sendiri, kolom lainnya dan anggota keluarga tetap', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    [$user, $self, $family] = profileAccountWithFamily('Rina', 'Dodi');
    $selfBefore = $self->refresh()->getRawOriginal();
    $familyBefore = $family->refresh()->getRawOriginal();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC'));
    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Rina Marlina'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe('Rina Marlina')
        ->and($self->refresh()->name)->toBe('Rina Marlina')
        ->and(collect($self->getRawOriginal())->except(['name', 'updated_at'])->all())
        ->toBe(collect($selfBefore)->except(['name', 'updated_at'])->all())
        ->and($family->refresh()->name)->toBe('Dodi')
        ->and($family->getRawOriginal())->toBe($familyBefore);
});

it('AUTH-05, D-486: akun lain dan seluruh pasiennya tidak tersentuh saat nama Profil diganti', function () {
    [$user] = profileAccountWithFamily('Rina', 'Dodi');
    [$other, $otherSelf, $otherFamily] = profileAccountWithFamily('Budi', 'Sinta');
    $otherBefore = $other->refresh()->getRawOriginal();
    $otherSelfBefore = $otherSelf->refresh()->getRawOriginal();
    $otherFamilyBefore = $otherFamily->refresh()->getRawOriginal();
    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Rina Marlina'])->assertSessionHasNoErrors();
    expect($other->refresh()->getRawOriginal())->toBe($otherBefore)
        ->and($otherSelf->refresh()->getRawOriginal())->toBe($otherSelfBefore)
        ->and($otherFamily->refresh()->getRawOriginal())->toBe($otherFamilyBefore);
});

it('AUTH-05, D-432, D-486: simpan Profil tidak mengubah pendaftaran, riwayat pendaftaran, maupun sesi termasuk updated_at', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    [$user, $self, $family] = profileAccountWithFamily('Rina', 'Dodi');
    $sessions = AppointmentSession::factory()->count(2)->create();
    $selfAppointment = Appointment::factory()->create([
        'created_by_user_id' => $user->id, 'patient_id' => $self->id, 'appointment_session_id' => $sessions[0]->id,
    ]);
    Appointment::factory()->create([
        'created_by_user_id' => $user->id, 'patient_id' => $family->id, 'appointment_session_id' => $sessions[1]->id,
    ]);
    AppointmentEvent::factory()->create(['appointment_id' => $selfAppointment->id]);
    $before = profileBookingSnapshot();
    expect($before['appointments'])->toHaveCount(2)->and($before['appointment_events'])->toHaveCount(1)
        ->and($before['appointment_sessions'])->toHaveCount(2);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC'));
    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Rina Marlina'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect(profileBookingSnapshot())->toBe($before);
});

it('AUTH-05, D-486: petugas tanpa pasien diri sendiri tetap dapat mengganti nama dan tabel pasien tidak berubah', function () {
    $staff = User::factory()->adminOf()->withCurrentConsent()->create(['name' => 'Petugas Lama']);
    Patient::factory()->create(['name' => 'Pasien Offline']);
    $patientsBefore = Patient::query()->orderBy('id')->get()->toArray();
    $this->actingAs($staff)->patch(route('profile.update'), ['name' => 'Petugas Baru'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($staff->refresh()->name)->toBe('Petugas Baru')
        ->and(Patient::query()->orderBy('id')->get()->toArray())->toBe($patientsBefore);
});

it('AUTH-05, D-486: nama tidak valid ditolak tanpa mengubah nama pasien', function (mixed $name) {
    [$user] = profileAccountWithFamily('Rina', 'Dodi');
    $patientsBefore = Patient::query()->orderBy('id')->get()->toArray();
    $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'), ['name' => $name])
        ->assertRedirect(route('profile.edit'))->assertSessionHasErrors('name');
    expect(Patient::query()->orderBy('id')->get()->toArray())->toBe($patientsBefore);
})->with(['kosong' => [''], 'null' => [null], 'bukan string' => [[]], '151 karakter' => [str_repeat('a', 151)]]);

it('AUTH-05, D-486: nama 150 karakter ikut menjadi nama pasien diri sendiri', function () {
    [$user, $self] = profileAccountWithFamily('Rina', 'Dodi');
    $name = str_repeat('a', 150);
    $this->actingAs($user)->patch(route('profile.update'), ['name' => $name])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    expect($user->refresh()->name)->toBe($name)->and($self->refresh()->name)->toBe($name);
});

it('AUTH-05, D-658: simpan nama Profil tidak menambah catatan audit', function () {
    [$user] = profileAccountWithFamily('Rina', 'Dodi');
    $auditBefore = Activity::query()->count();
    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Rina Marlina'])->assertSessionHasNoErrors();
    expect(Activity::query()->count())->toBe($auditBefore);
});

it('AUTH-05, D-486: kueri update pasien gagal membatalkan seluruh simpan, nama akun dan semua pasien tetap seperti semula', function () {
    [$user] = profileAccountWithFamily('Rina', 'Dodi');
    $userBefore = $user->refresh()->getRawOriginal();
    $patientsBefore = Patient::query()->orderBy('id')->get()->toArray();
    $auditBefore = Activity::query()->count();
    $armed = true;
    $called = 0;
    DB::beforeExecuting(function (string $query) use (&$armed, &$called): void {
        if ($armed && str_starts_with($query, 'update `patients`')) {
            $called++;
            throw new RuntimeException('Kueri update pasien digagalkan untuk uji.');
        }
    });

    try {
        $this->withoutExceptionHandling()->actingAs($user)->patch(route('profile.update'), ['name' => 'Rina Marlina']);
        $this->fail('Simpan seharusnya gagal karena kueri update pasien digagalkan.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Kueri update pasien digagalkan untuk uji.');
    } finally {
        $armed = false;
    }

    expect($called)->toBe(1)
        ->and($user->refresh()->getRawOriginal())->toBe($userBefore)
        ->and(Patient::query()->orderBy('id')->get()->toArray())->toBe($patientsBefore)
        ->and(Activity::query()->count())->toBe($auditBefore);
});

it('AUTH-05, D-486: menyimpan nama yang sama tidak galat, toast sama, nama akun dan pasien serta audit tidak berubah', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    [$user] = profileAccountWithFamily('Rina', 'Dodi');
    $userBefore = $user->refresh()->getRawOriginal();
    $patientsBefore = Patient::query()->orderBy('id')->get()->toArray();
    $auditBefore = Activity::query()->count();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00:00', 'UTC'));

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Rina'])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Profil Anda berhasil diperbarui.',
    ]));

    expect($user->refresh()->getRawOriginal())->toBe($userBefore)
        ->and(Patient::query()->orderBy('id')->get()->toArray())->toBe($patientsBefore)
        ->and(Patient::query()->where('account_user_id', $user->id)->count())->toBe(2)
        ->and(Activity::query()->count())->toBe($auditBefore);
});

it('AUTH-05: tamu tidak dapat membaca atau mengubah profil', function () {
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->patch(route('profile.update'), ['name' => 'Nama Baru'])->assertRedirect(route('login'));
});
