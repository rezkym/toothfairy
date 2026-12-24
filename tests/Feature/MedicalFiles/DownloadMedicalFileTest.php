<?php

use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('medical');
    Storage::fake('public');

    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->patientUser = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient = Patient::query()->where('account_user_id', $this->patientUser->id)->sole();
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session')->for($this->patient))->create();

    $this->pdfBytes = "%PDF-1.4\n%%EOF\n";
    $this->pngBytes = (function (): string {
        ob_start();
        imagepng(imagecreatetruecolor(8, 8));

        return (string) ob_get_clean();
    })();
    // Sama dengan hasil UploadMedicalFile: nama di disk acak, nama asli di `name`, visibilitas lewat custom_properties [D-184].
    $this->makeFile = function (bool|string|null $visible = false, string $name = 'Hasil Lab Budi', string $type = 'pdf', ?Visit $visit = null): Media {
        $properties = ['uploaded_by_user_id' => $this->owner->id];
        if ($visible !== null) {
            $properties['visible_to_patient'] = $visible;
        }

        return ($visit ?? $this->visit)->addMediaFromString($type === 'pdf' ? $this->pdfBytes : $this->pngBytes)
            ->usingName($name)->usingFileName(Str::random(40).'.'.$type)
            ->withCustomProperties($properties)->toMediaCollection('medical_files');
    };
    $this->downloadUrl = fn (Media|int $media): string => '/files/'.($media instanceof Media ? $media->id : $media).'/download';
    $this->assertNoDownloadAudit = fn () => $this->assertDatabaseCount('activity_log', 0);
});

it('FILE-04, FILE-05: dokter pemilik dan asisten dalam scope mengunduh lampiran (tersembunyi pun) tanpa delegasi', function (string $who) {
    $media = ($this->makeFile)(false);
    $actor = $who === 'dokter' ? $this->owner : $this->assistant;

    $response = $this->actingAs($actor)->get(($this->downloadUrl)($media))->assertOk();
    expect($response->streamedContent())->toBe($this->pdfBytes);
})->with(['dokter pemilik' => ['dokter'], 'asisten dalam scope' => ['asisten']]);

it('FILE-05, TC-30: pasien pemilik akun mengunduh lampiran yang ditandai terlihat dari kunjungan pasien dalam akunnya', function () {
    $media = ($this->makeFile)(true);

    $response = $this->actingAs($this->patientUser)->get(($this->downloadUrl)($media))->assertOk();
    expect($response->streamedContent())->toBe($this->pdfBytes);
});

it('FILE-05, TC-30, TC-36: pasien tidak bisa mengunduh lampiran tersembunyi, tanpa penanda, atau bukan boolean true (404, tanpa audit)', function (mixed $visible) {
    $media = ($this->makeFile)($visible);

    $this->actingAs($this->patientUser)->get(($this->downloadUrl)($media))->assertNotFound();
    ($this->assertNoDownloadAudit)();
})->with(['false' => [false], 'tanpa penanda' => [null], 'string true' => ['true'], 'string 1' => ['1']]);

it('TC-30, TC-36: pasien tidak bisa mengunduh lampiran terlihat milik pasien akun lain', function () {
    $other = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $otherPatient = Patient::query()->where('account_user_id', $other->id)->sole();
    $otherVisit = Visit::factory()->for(Appointment::factory()->for($this->session, 'session')->for($otherPatient))->create();
    $media = ($this->makeFile)(true, 'Milik lain', 'pdf', $otherVisit);

    $this->actingAs($this->patientUser)->get(($this->downloadUrl)($media))->assertNotFound();
    ($this->assertNoDownloadAudit)();
});

it('domains/01-auth-account/spec.md §3 AUTH-19 (dulu Q62), TC-30: pasien dipindah ke akun lain, pemilik lama langsung kehilangan akses dan pemilik baru mendapat akses', function () {
    $media = ($this->makeFile)(true);
    $newOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->patient->update(['account_user_id' => $newOwner->id]);

    $this->actingAs($this->patientUser)->get(($this->downloadUrl)($media))->assertNotFound();
    $this->actingAs($newOwner)->get(($this->downloadUrl)($media))->assertOk();
});

it('FILE-04, ACCESS-07: tanpa hak atau di luar scope ditolak tanpa isi file dan tanpa audit', function (string $who, int $status) {
    $media = ($this->makeFile)(true);
    $actor = match ($who) {
        'dokter lain' => User::factory()->doctor()->withCurrentConsent()->create(),
        'asisten dokter lain' => (function () {
            $practice = DoctorBranch::factory()->create();

            return User::factory()->assistantOf($practice->doctor, $practice->branch)->withCurrentConsent()->create();
        })(),
        'asisten assignment dicabut' => (function () {
            // Masih punya assignment aktif lain, jika tidak gerbang onboarding global (D-92) menolak lebih dulu.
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
        'pengguna tanpa peran' => User::factory()->withCurrentConsent()->create(),
        'admin dengan izin manual' => User::factory()->withCurrentConsent()->create()->assignRole('admin')->givePermissionTo('medical-files.manage'),
    };

    $this->actingAs($actor)->get(($this->downloadUrl)($media))->assertStatus($status)->assertDontSee($this->pdfBytes, false);
    ($this->assertNoDownloadAudit)();
})->with([
    'dokter lain 404' => ['dokter lain', 404],
    'asisten dokter lain 404' => ['asisten dokter lain', 404],
    'asisten assignment dicabut 404' => ['asisten assignment dicabut', 404],
    'dokter tanpa izin file 403' => ['dokter tanpa izin file', 403],
    'asisten tanpa izin file 403' => ['asisten tanpa izin file', 403],
    'pengguna tanpa peran 403' => ['pengguna tanpa peran', 403],
    'admin dengan izin manual 403' => ['admin dengan izin manual', 403],
]);

it('FILE-04, D-185: Superadmin mengunduh lampiran tersembunyi mana pun dengan satu audit; tanpa medical-records.view 403 walau izin file manual', function (bool $manualPermission) {
    $media = ($this->makeFile)(false);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    if ($manualPermission) {
        $superadmin->givePermissionTo('medical-files.manage');
    }

    $this->actingAs($superadmin)->get(($this->downloadUrl)($media))->assertOk();
    $log = Activity::query()->where('description', 'download_medical_file')->sole();
    expect($log->causer_id)->toBe($superadmin->id)->and(Activity::query()->count())->toBe(1);

    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    $this->actingAs($superadmin->fresh())->get(($this->downloadUrl)($media))->assertForbidden()->assertDontSee($this->pdfBytes, false);
    expect(Activity::query()->count())->toBe(1);
})->with(['tanpa izin manual' => [false], 'dengan izin file manual' => [true]]);

it('FILE-04, D-185: media hilang, di collection lain, atau bukan milik kunjungan 404; tamu diarahkan ke login', function () {
    $other = $this->visit->addMediaFromString($this->pdfBytes)->usingFileName(Str::random(40).'.pdf')->toMediaCollection('default', 'medical');
    $this->actingAs($this->owner)->get(($this->downloadUrl)($other))->assertNotFound();
    $this->get(($this->downloadUrl)(Media::query()->max('id') + 1000))->assertNotFound();
    $this->get('/files/abc/download')->assertNotFound();

    $media = ($this->makeFile)(true);
    auth()->logout();
    $this->get(($this->downloadUrl)($media))->assertRedirect(route('login'));
    ($this->assertNoDownloadAudit)();
});

it('FILE-04: file fisik hilang dijawab 404 tanpa audit unduhan', function () {
    $media = ($this->makeFile)(true);
    Storage::disk('medical')->delete($media->id.'/'.$media->file_name);

    $this->actingAs($this->owner)->get(($this->downloadUrl)($media))->assertNotFound();
    ($this->assertNoDownloadAudit)();
});

it('04-security-privacy.md §File, D-185: PDF = attachment, gambar = inline; nosniff, tanpa cache; nama unduhan nama asli + ekstensi, bukan nama acak disk', function (string $type, string $mime, string $disposition) {
    $media = ($this->makeFile)(true, 'Hasil Lab Budi', $type);

    $response = $this->actingAs($this->owner)->get(($this->downloadUrl)($media))->assertOk();
    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', $mime);
    expect($response->headers->get('Content-Disposition'))->toBe($disposition.'; filename="Hasil Lab Budi.'.$type.'"')
        ->and($response->headers->get('Content-Disposition'))->not->toContain(pathinfo($media->file_name, PATHINFO_FILENAME))
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->headers->get('Pragma'))->not->toBe('public');
})->with([
    'pdf' => ['pdf', 'application/pdf', 'attachment'],
    'png' => ['png', 'image/png', 'inline'],
]);

it('04-security-privacy.md §File: nama asli dengan karakter sulit tetap menjadi header sah dan tidak membuka header lain', function () {
    $media = ($this->makeFile)(true, 'Rontgen "gigi" \\ kiri/kanan');

    $response = $this->actingAs($this->owner)->get(($this->downloadUrl)($media))->assertOk();
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename=')->not->toContain("\n");
    expect($response->headers->get('Content-Disposition'))->not->toContain('/');
});

it('FILE-07, 04-security-privacy.md §Audit: setiap unduhan staf dan pasien tercatat medical-files/download_medical_file tanpa isi dan tanpa nama acak', function () {
    $media = ($this->makeFile)(true);
    $this->actingAs($this->owner)->get(($this->downloadUrl)($media))->assertOk();
    $this->actingAs($this->patientUser)->get(($this->downloadUrl)($media))->assertOk();
    $this->actingAs($this->owner)->get(($this->downloadUrl)($media))->assertOk();

    $logs = Activity::query()->orderBy('id')->get();
    expect($logs)->toHaveCount(3);
    foreach ($logs as $log) {
        expect($log->log_name)->toBe('medical-files')->and($log->description)->toBe('download_medical_file')
            ->and($log->subject_type)->toBe(Media::class)->and($log->subject_id)->toBe($media->id)
            ->and($log->properties->all())->toEqual([
                'visit_id' => $this->visit->id, 'name' => 'Hasil Lab Budi', 'size' => $media->size, 'mime_type' => 'application/pdf',
            ]);
        expect(json_encode($log->properties))->not->toContain($media->file_name);
    }
    expect($logs->pluck('causer_id')->all())->toBe([$this->owner->id, $this->patientUser->id, $this->owner->id]);
});

it('FILE-04, NFR-13: file medis tidak dapat diakses dari URL publik dan path disk tidak terekspos', function () {
    $media = ($this->makeFile)(true);
    $path = $media->id.'/'.$media->file_name;
    Storage::disk('medical')->assertExists($path);

    // (1) disk medical tanpa URL dan tidak di-link; file tidak ada di disk public.
    expect(config('filesystems.disks.medical'))->not->toHaveKey('url')
        ->and(Storage::disk('public')->allFiles())->toBe([]);
    // (2) tidak ada route yang menyajikan path disk atau storage secara langsung.
    // `storage/{path}` adalah route bawaan Laravel untuk disk `local` (wajib URL bertanda tangan): 403 di development, 404 di production.
    foreach (['/storage/'.$path, '/medical/'.$path, '/storage/medical/'.$path, '/storage/private/medical/'.$path, '/'.$path] as $url) {
        foreach ([$this->get($url), $this->actingAs($this->owner)->get($url)] as $response) {
            expect($response->status())->toBeIn([403, 404])
                ->and((string) $response->getContent())->not->toContain('%PDF');
        }
        auth()->logout();
    }
    // (3) tidak ada tautan simbolik public/storage untuk disk medical.
    foreach (config('filesystems.links') as $target) {
        expect(str_starts_with((string) config('filesystems.disks.medical.root'), (string) $target))->toBeFalse();
    }
    expect(file_exists(public_path('storage/medical')))->toBeFalse();
    // (4) route unduh meminta login.
    $this->get(($this->downloadUrl)($media))->assertRedirect(route('login'));
});

it('FILE-07, 03-data-model.md §1: tidak ada route penghapusan atau penggantian media; hanya unggah, unduh, dan visibilitas', function () {
    $fileRoutes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'files') || str_contains($route->uri(), '{media}'));

    expect($fileRoutes->map(fn ($route) => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri())->sort()->values()->all())->toBe([
        'GET files/{media}/download',
        'POST staff/visits/{visit}/files',
        'PUT staff/files/{media}/visibility',
    ]);
});

it('FILE-04, D-185: lampiran tetap utuh di disk dan database setelah diunduh atau ditolak', function () {
    $media = ($this->makeFile)(false);
    $this->actingAs($this->patientUser)->get(($this->downloadUrl)($media))->assertNotFound();
    $this->actingAs($this->owner)->get(($this->downloadUrl)($media))->assertOk();

    expect(Media::query()->count())->toBe(1);
    Storage::disk('medical')->assertExists($media->id.'/'.$media->file_name);
});
