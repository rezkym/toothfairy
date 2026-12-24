<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * MT-T11.3-01 (OQ-30, D-241 butir 2; D-185, D-242/D-244 butir 4): akun yang berperan pasien SEKALIGUS staf memakai aturan
 * staf lebih dulu saat mengunduh lampiran; bila staf tidak berhak, aturan pasien (milik sendiri + terlihat); selain itu 404.
 * Admin tidak punya akses klinis, sehingga akun gandanya hanya memakai aturan pasien; Superadmin membaca semua lampiran
 * (domains/06-clinical-records/spec.md §2). Matriks peran tunggal: `DownloadMedicalFileTest`.
 */
beforeEach(function () {
    Storage::fake('medical');
    Storage::fake('public');

    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);

    // Dokter lain di cabang lain: di luar lingkup kerja semua aktor uji.
    $this->otherDoctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $otherDoctor = $this->otherDoctorUser->doctor()->sole();
    $otherBranch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id]);
    $this->otherSession = AppointmentSession::factory()->create(['doctor_id' => $otherDoctor->id, 'branch_id' => $otherBranch->id]);

    $this->actorFor = function (string $who): User {
        $user = match ($who) {
            'dokter' => $this->owner,
            'asisten' => User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(),
            'admin' => User::factory()->adminOf($this->branch)->withCurrentConsent()->create(),
            'superadmin' => tap(User::factory()->withCurrentConsent()->create(), fn (User $u) => $u->assignRole('superadmin')),
        };
        $user->assignRole('patient');

        return $user;
    };
    $this->ownProfile = fn (User $user): Patient => Patient::factory()->create(['account_user_id' => $user->id]);
    $this->visitFor = fn (Patient $patient, AppointmentSession $session): Visit => Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($patient))->create();
    $this->fileOf = fn (Visit $visit, bool $visible): Media => $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")
        ->usingName('Hasil Lab')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => $visible])->toMediaCollection('medical_files');
});

it('OQ-30: dokter dan asisten yang juga pasien mengunduh lampiran pasien lain dalam lingkup kerjanya, tersembunyi pun, seperti staf biasa', function (string $who) {
    $actor = ($this->actorFor)($who);
    $media = ($this->fileOf)(($this->visitFor)(Patient::factory()->create(), $this->session), false);

    $this->actingAs($actor)->get("/files/{$media->id}/download")->assertOk();
    expect(Activity::query()->where('description', 'download_medical_file')->count())->toBe(1);
})->with(['dokter' => ['dokter'], 'asisten' => ['asisten']]);

it('OQ-30: akun ganda tetap mengunduh lampiran miliknya sebagai pasien (terlihat) walau kunjungan di luar lingkup kerjanya', function (string $who) {
    $actor = ($this->actorFor)($who);
    $media = ($this->fileOf)(($this->visitFor)(($this->ownProfile)($actor), $this->otherSession), true);

    $this->actingAs($actor)->get("/files/{$media->id}/download")->assertOk();
    $log = Activity::query()->where('description', 'download_medical_file')->sole();
    expect($log->causer_id)->toBe($actor->id)->and($log->log_name)->toBe('medical-files')
        ->and($log->properties->all())->toEqual(['visit_id' => $media->model_id, 'name' => 'Hasil Lab', 'size' => $media->size, 'mime_type' => 'application/pdf']);
})->with(['dokter' => ['dokter'], 'asisten' => ['asisten'], 'admin' => ['admin'], 'superadmin' => ['superadmin']]);

it('OQ-30, TC-36: milik sendiri tetapi tidak terlihat dan di luar lingkup kerja → 404 tanpa audit', function (string $who) {
    $actor = ($this->actorFor)($who);
    $media = ($this->fileOf)(($this->visitFor)(($this->ownProfile)($actor), $this->otherSession), false);

    $this->actingAs($actor)->get("/files/{$media->id}/download")->assertNotFound();
    expect(Activity::query()->count())->toBe(0);
})->with(['dokter' => ['dokter'], 'asisten' => ['asisten'], 'admin' => ['admin']]);

it('OQ-30, TC-36: lampiran pasien lain di luar lingkup kerja → 404 walau ditandai terlihat, tanpa audit', function (string $who) {
    $actor = ($this->actorFor)($who);
    $media = ($this->fileOf)(($this->visitFor)(Patient::factory()->create(), $this->otherSession), true);

    $this->actingAs($actor)->get("/files/{$media->id}/download")->assertNotFound();
    expect(Activity::query()->count())->toBe(0);
})->with(['dokter' => ['dokter'], 'asisten' => ['asisten'], 'admin' => ['admin']]);

it('D-242/D-244 butir 4: Admin cabang + pasien tidak mendapat akses klinis — lampiran pasien lain di cabangnya 404; miliknya hanya bila terlihat', function () {
    $admin = ($this->actorFor)('admin');
    $others = ($this->fileOf)(($this->visitFor)(Patient::factory()->create(), $this->session), true);
    $hiddenOwn = ($this->fileOf)(($this->visitFor)(($this->ownProfile)($admin), $this->session), false);
    $visibleOwn = ($this->fileOf)(($this->visitFor)(($this->ownProfile)($admin), $this->session), true);

    $this->actingAs($admin)->get("/files/{$others->id}/download")->assertNotFound();
    $this->actingAs($admin)->get("/files/{$hiddenOwn->id}/download")->assertNotFound();
    $this->actingAs($admin)->get("/files/{$visibleOwn->id}/download")->assertOk();
});

it('D-185: Superadmin + pasien — membaca lampiran pasien lain dan miliknya yang terlihat', function () {
    $superadmin = ($this->actorFor)('superadmin');
    $others = ($this->fileOf)(($this->visitFor)(Patient::factory()->create(), $this->session), true);
    $visibleOwn = ($this->fileOf)(($this->visitFor)(($this->ownProfile)($superadmin), $this->session), true);

    $this->actingAs($superadmin)->get("/files/{$others->id}/download")->assertOk();
    $this->actingAs($superadmin)->get("/files/{$visibleOwn->id}/download")->assertOk();
});

it('OQ-30, D-185: Superadmin + pasien mengunduh sebagai staf lampiran tersembunyi di luar praktik mana pun', function (string $patient) {
    $superadmin = ($this->actorFor)('superadmin');
    $owner = $patient === 'milik sendiri' ? ($this->ownProfile)($superadmin) : Patient::factory()->create();
    $media = ($this->fileOf)(($this->visitFor)($owner, $this->otherSession), false);

    $this->actingAs($superadmin)->get("/files/{$media->id}/download")->assertOk();
    expect(Activity::query()->pluck('description')->all())->toBe(['download_medical_file']);
})->with(['milik sendiri', 'pasien lain']);
