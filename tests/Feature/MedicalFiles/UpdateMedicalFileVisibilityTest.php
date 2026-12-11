<?php

use App\Actions\MedicalFiles\UpdateMedicalFileVisibility;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('medical');

    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->patientUser = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::query()->where('account_user_id', $this->patientUser->id)->sole();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($patient))->create();
    $this->media = $this->visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Hasil Lab Budi')
        ->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => false])
        ->toMediaCollection('medical_files');
    $this->url = fn (Media|int|null $media = null): string => '/staff/files/'.($media instanceof Media ? $media->id : ($media ?? $this->media->id)).'/visibility';
    $this->visibility = fn (): mixed => $this->media->refresh()->getCustomProperty('visible_to_patient');
});

it('FILE-05, D-25, D-185: dokter pemilik menampilkan lampiran ke pasien; hanya visible_to_patient berubah; toast menyebut lampiran dan pasien', function () {
    $this->actingAs($this->owner)->from('/staff/visits/'.$this->visit->id)->put(($this->url)(), ['is_visible_to_patient' => true])
        ->assertRedirect('/staff/visits/'.$this->visit->id)->assertSessionHasNoErrors();

    expect(($this->visibility)())->toBeTrue()
        ->and($this->media->refresh()->custom_properties)->toEqual(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => true]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Lampiran Hasil Lab Budi untuk '.$this->visit->patient->name.' sekarang terlihat oleh pasien.',
    ]));
});

it('FILE-05, D-185: menyembunyikan kembali lampiran; toast sembunyi', function () {
    $this->actingAs($this->owner)->put(($this->url)(), ['is_visible_to_patient' => true]);
    $this->put(($this->url)(), ['is_visible_to_patient' => false])->assertSessionHasNoErrors();

    expect(($this->visibility)())->toBeFalse();
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Lampiran Hasil Lab Budi untuk '.$this->visit->patient->name.' disembunyikan dari pasien.',
    ]));
});

it('FILE-03, D-25, DL-05: asisten dalam scope dengan medical-files.manage boleh mengatur visibilitas tanpa delegasi', function () {
    $this->actingAs($this->assistant)->put(($this->url)(), ['is_visible_to_patient' => true])->assertSessionHasNoErrors();

    expect(($this->visibility)())->toBeTrue();
});

it('FILE-05, TC-30: lampiran yang ditandai terlihat dapat diunduh pasien, setelah disembunyikan lagi pasien ditolak', function () {
    $this->actingAs($this->owner)->put(($this->url)(), ['is_visible_to_patient' => true]);
    $this->actingAs($this->patientUser)->get('/files/'.$this->media->id.'/download')->assertOk();

    $this->actingAs($this->owner)->put(($this->url)(), ['is_visible_to_patient' => false]);
    $this->actingAs($this->patientUser)->get('/files/'.$this->media->id.'/download')->assertNotFound();
});

it('FILE-07, 04-security-privacy.md §File dan §Audit: perubahan tercatat medical-files/update_medical_file_visibility {visit_id, name, old, new}, tanpa nama acak', function () {
    $this->actingAs($this->assistant)->put(($this->url)(), ['is_visible_to_patient' => true])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->put(($this->url)(), ['is_visible_to_patient' => false])->assertSessionHasNoErrors();

    $logs = Activity::query()->orderBy('id')->get();
    expect($logs)->toHaveCount(2);
    foreach ([[true, false, $this->assistant], [false, true, $this->owner]] as $index => [$new, $old, $actor]) {
        $log = $logs[$index];
        expect($log->log_name)->toBe('medical-files')->and($log->description)->toBe('update_medical_file_visibility')
            ->and($log->causer_id)->toBe($actor->id)->and($log->subject_type)->toBe(Media::class)->and($log->subject_id)->toBe($this->media->id)
            ->and($log->properties->all())->toEqual(['visit_id' => $this->visit->id, 'name' => 'Hasil Lab Budi', 'old' => $old, 'new' => $new]);
        expect(json_encode($log->properties))->not->toContain($this->media->file_name);
    }
});

it('D-181, D-185: nilai sama = tanpa tulis dan tanpa audit; tidak ada penanda dianggap tersembunyi', function () {
    $this->travelTo(now('UTC')->addHour());
    $updatedAt = $this->media->updated_at;
    $this->actingAs($this->owner)->put(($this->url)(), ['is_visible_to_patient' => false])->assertSessionHasNoErrors();

    $this->assertDatabaseCount('activity_log', 0);
    expect($this->media->refresh()->updated_at->equalTo($updatedAt))->toBeTrue();

    $this->media->setCustomProperty('uploaded_by_user_id', $this->owner->id)->forgetCustomProperty('visible_to_patient');
    $this->media->save();
    $this->put(($this->url)(), ['is_visible_to_patient' => false])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('activity_log', 0);

    $this->put(($this->url)(), ['is_visible_to_patient' => true])->assertSessionHasNoErrors();
    $log = Activity::query()->sole();
    expect($log->properties->all())->toMatchArray(['old' => false, 'new' => true]);
});

it('D-185: body salah ditolak 422 dengan pesan Indonesia dan tidak mengubah apa pun', function (array $body) {
    $this->actingAs($this->owner)->putJson(($this->url)(), $body)->assertUnprocessable()
        ->assertJsonValidationErrors(['is_visible_to_patient' => 'Pilih terlihat atau tersembunyi untuk lampiran ini.']);

    expect(($this->visibility)())->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'tanpa key' => [[]],
    'null' => [['is_visible_to_patient' => null]],
    'bukan boolean' => [['is_visible_to_patient' => 'mungkin']],
]);

it('D-185: input tambahan (nama, disk, collection, uploader) diabaikan; hanya visible_to_patient yang berubah', function () {
    $before = $this->media->getRawOriginal();
    $this->actingAs($this->owner)->put(($this->url)(), [
        'is_visible_to_patient' => true, 'name' => 'Diganti', 'disk' => 'public', 'collection_name' => 'default',
        'model_id' => 999999, 'custom_properties' => ['uploaded_by_user_id' => 999999],
    ])->assertSessionHasNoErrors();

    $media = $this->media->refresh();
    expect($media->name)->toBe('Hasil Lab Budi')->and($media->disk)->toBe($before['disk'])->and($media->collection_name)->toBe('medical_files')
        ->and($media->model_id)->toBe($this->visit->id)->and($media->file_name)->toBe($before['file_name'])
        ->and($media->custom_properties)->toEqual(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => true]);
});

it('FILE-03, ACCESS-07, D-25: tanpa hak atau di luar scope ditolak tanpa mengubah visibilitas dan tanpa audit', function (string $who, int $status) {
    $actor = match ($who) {
        'dokter lain' => User::factory()->doctor()->withCurrentConsent()->create(),
        'asisten dokter lain' => (function () {
            $practice = DoctorBranch::factory()->create();

            return User::factory()->assistantOf($practice->doctor, $practice->branch)->withCurrentConsent()->create();
        })(),
        'asisten assignment dicabut' => (function () {
            $practice = DoctorBranch::factory()->create();
            DoctorAssistantAssignment::factory()->create([
                'doctor_id' => $practice->doctor_id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $practice->branch_id,
                'status' => AssignmentStatus::Active, 'configured_at' => now(),
            ]);
            DoctorAssistantAssignment::query()->where('doctor_id', $this->doctor->id)->where('assistant_user_id', $this->assistant->id)->update(['status' => AssignmentStatus::Revoked]);

            return $this->assistant;
        })(),
        'dokter tanpa izin file' => (function () {
            Role::findByName('doctor')->revokePermissionTo('medical-files.manage');

            return $this->owner;
        })(),
        'asisten tanpa izin file' => (function () {
            Role::findByName('assistant')->revokePermissionTo('medical-files.manage');

            return $this->assistant;
        })(),
        'pasien pemilik' => $this->patientUser,
        'pasien dengan izin manual' => $this->patientUser->givePermissionTo('medical-files.manage'),
        'admin dengan izin manual' => User::factory()->withCurrentConsent()->create()->assignRole('admin')->givePermissionTo('medical-files.manage'),
        'superadmin dengan izin manual' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin')->givePermissionTo('medical-files.manage'),
    };

    $this->actingAs($actor)->putJson(($this->url)(), ['is_visible_to_patient' => true])->assertStatus($status);
    expect(($this->visibility)())->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
})->with([
    'dokter lain 404' => ['dokter lain', 404],
    'asisten dokter lain 404' => ['asisten dokter lain', 404],
    'asisten assignment dicabut 404' => ['asisten assignment dicabut', 404],
    'dokter tanpa izin file 403' => ['dokter tanpa izin file', 403],
    'asisten tanpa izin file 403' => ['asisten tanpa izin file', 403],
    'pasien pemilik 403' => ['pasien pemilik', 403],
    'pasien dengan izin manual 403' => ['pasien dengan izin manual', 403],
    'admin dengan izin manual 403' => ['admin dengan izin manual', 403],
    'superadmin dengan izin manual 403' => ['superadmin dengan izin manual', 403],
]);

it('D-185: media hilang atau di collection lain 404, tamu diarahkan ke login', function () {
    $other = $this->visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingFileName(Str::random(40).'.pdf')->toMediaCollection('default', 'medical');
    $this->actingAs($this->owner)->putJson(($this->url)($other), ['is_visible_to_patient' => true])->assertNotFound();
    $this->putJson(($this->url)($this->media->id + 1000), ['is_visible_to_patient' => true])->assertNotFound();
    expect($other->refresh()->getCustomProperty('visible_to_patient'))->toBeNull();

    auth()->logout();
    $this->put(($this->url)(), ['is_visible_to_patient' => true])->assertRedirect(route('login'));
    expect(($this->visibility)())->toBeFalse();
});

it('D-185: Action mengotorisasi ulang setelah mengunci media (kunjungan sudah pindah ke dokter lain)', function () {
    $other = User::factory()->doctor()->create()->doctor()->sole();
    Visit::query()->whereKey($this->visit->id)->update(['doctor_id' => $other->id]);

    expect(fn () => app(UpdateMedicalFileVisibility::class)->handle($this->media, true, $this->owner))->toThrow(AuthorizationException::class);
    expect(($this->visibility)())->toBeFalse();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-185, 03-data-model.md §1: audit gagal membatalkan perubahan visibilitas dan lampiran tetap ada', function () {
    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));
    try {
        expect(fn () => app(UpdateMedicalFileVisibility::class)->handle($this->media, true, $this->owner))->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    expect(($this->visibility)())->toBeFalse()->and(Media::query()->count())->toBe(1);
    Storage::disk('medical')->assertExists($this->media->id.'/'.$this->media->file_name);
});

it('FILE-07: penggantian = unggah baru + sembunyikan yang lama; lampiran lama tetap ada dan tercatat', function () {
    $this->actingAs($this->owner)->put(($this->url)(), ['is_visible_to_patient' => true]);
    $new = $this->visit->addMediaFromString("%PDF-1.4\n%%EOF\n% baru")->usingName('Hasil Lab Revisi')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => false])->toMediaCollection('medical_files');
    $this->put(($this->url)($new), ['is_visible_to_patient' => true]);
    $this->put(($this->url)(), ['is_visible_to_patient' => false]);

    expect(Media::query()->count())->toBe(2)->and(($this->visibility)())->toBeFalse()->and($new->refresh()->getCustomProperty('visible_to_patient'))->toBeTrue();
    Storage::disk('medical')->assertExists($this->media->id.'/'.$this->media->file_name);
    expect(Activity::query()->where('description', 'update_medical_file_visibility')->count())->toBe(3);
});
