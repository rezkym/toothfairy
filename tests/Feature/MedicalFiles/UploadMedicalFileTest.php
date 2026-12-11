<?php

use App\Actions\MedicalFiles\UploadMedicalFile;
use App\Enums\AssignmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('medical');
    Storage::fake('public');
    $this->uploadDirectory = storage_path('logs/testing-uploads');
    File::ensureDirectoryExists($this->uploadDirectory);

    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->url = '/staff/visits/'.$this->visit->id.'/files';

    // File sungguhan di disk (bukan UploadedFile::fake) agar tipe dibaca dari ISI file, bukan dari nama [FILE-08].
    $this->realFile = function (string $name, string $content, ?int $error = null): UploadedFile {
        $path = $this->uploadDirectory.'/'.uniqid('upload-', true);
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, $error, true);
    };
    $this->jpegBytes = function (): string {
        ob_start();
        imagejpeg(imagecreatetruecolor(8, 8));

        return (string) ob_get_clean();
    };
    $this->pngBytes = function (): string {
        ob_start();
        imagepng(imagecreatetruecolor(8, 8));

        return (string) ob_get_clean();
    };
    $this->pdfBytes = fn (int $bytes = 0): string => str_pad("%PDF-1.4\n%%EOF\n", max($bytes, 15), ' ');
    $this->validFiles = fn (): array => [
        ($this->realFile)('foto-depan.jpg', ($this->jpegBytes)()),
        ($this->realFile)('foto-samping.jpeg', ($this->jpegBytes)()),
        ($this->realFile)('rontgen.png', ($this->pngBytes)()),
        ($this->realFile)('hasil-lab.pdf', ($this->pdfBytes)()),
    ];
    $this->mediaRows = fn () => Media::query()->orderBy('id')->get();
    $this->assertNothingStored = function (): void {
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('activity_log', 0);
        expect(Storage::disk('medical')->allFiles())->toBe([])->and(Storage::disk('public')->allFiles())->toBe([]);
    };
});

afterEach(function () {
    File::deleteDirectory($this->uploadDirectory);
});

it('TC-29, FILE-01, FILE-02: dokter pemilik mengunggah JPG, JPEG, PNG, dan PDF sekaligus ke disk medical collection medical_files', function () {
    $this->actingAs($this->owner)->from('/staff/dashboard')->post($this->url, ['files' => ($this->validFiles)()])
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();

    $rows = ($this->mediaRows)();
    expect($rows)->toHaveCount(4)
        ->and($rows->pluck('collection_name')->unique()->all())->toBe(['medical_files'])
        ->and($rows->pluck('disk')->unique()->all())->toBe(['medical'])
        ->and($rows->pluck('model_type')->unique()->all())->toBe([Visit::class])
        ->and($rows->pluck('model_id')->unique()->all())->toBe([$this->visit->id])
        ->and($rows->pluck('mime_type')->all())->toBe(['image/jpeg', 'image/jpeg', 'image/png', 'application/pdf']);
    foreach ($rows as $media) {
        Storage::disk('medical')->assertExists($media->id.'/'.$media->file_name);
    }
});

it('FILE-02: unggahan berikutnya menambah lampiran dan tidak menghapus atau mengganti yang lama', function () {
    $this->actingAs($this->owner);
    $this->post($this->url, ['files' => [($this->realFile)('satu.pdf', ($this->pdfBytes)())]])->assertSessionHasNoErrors();
    $first = ($this->mediaRows)()->sole();
    $this->post($this->url, ['files' => [($this->realFile)('dua.pdf', ($this->pdfBytes)())]])->assertSessionHasNoErrors();

    $rows = ($this->mediaRows)();
    expect($rows)->toHaveCount(2)->and($rows->first()->id)->toBe($first->id);
    Storage::disk('medical')->assertExists($first->id.'/'.$first->file_name);
});

it('FILE-01: file tepat 10 MB diterima', function () {
    $file = ($this->realFile)('tepat.pdf', ($this->pdfBytes)(10240 * 1024));
    $this->actingAs($this->owner)->post($this->url, ['files' => [$file]])->assertSessionHasNoErrors();
    expect(($this->mediaRows)())->toHaveCount(1)->and(($this->mediaRows)()->sole()->size)->toBe(10240 * 1024);
});

it('FILE-01: file lebih dari 10 MB ditolak dengan pesan jelas dan tidak ada yang tersimpan', function () {
    $file = ($this->realFile)('besar.pdf', ($this->pdfBytes)(10240 * 1024 + 1));
    $this->actingAs($this->owner)->post($this->url, ['files' => [$file]])
        ->assertSessionHasErrors(['files.0' => 'File ke-1 tidak boleh lebih dari 10 MB.']);
    ($this->assertNothingStored)();
});

it('FILE-01: tipe file di luar JPG, JPEG, PNG, PDF ditolak walau isinya sah', function (string $name, string $content) {
    $this->actingAs($this->owner)->post($this->url, ['files' => [($this->realFile)($name, $content)]])
        ->assertSessionHasErrors(['files.0' => 'File ke-1 harus berupa JPG, JPEG, PNG, atau PDF.']);
    ($this->assertNothingStored)();
})->with([
    'gif asli' => ['animasi.gif', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"],
    'teks biasa' => ['catatan.txt', 'hanya teks biasa'],
    'html' => ['halaman.html', '<html><body>halo</body></html>'],
]);

it('FILE-08, TC-29: yang dinilai isi file, bukan ekstensi: teks atau skrip berganti nama menjadi pdf, png, jpg ditolak', function (string $name, string $content) {
    $this->actingAs($this->owner)->post($this->url, ['files' => [($this->realFile)($name, $content)]])
        ->assertSessionHasErrors(['files.0' => 'File ke-1 harus berupa JPG, JPEG, PNG, atau PDF.']);
    ($this->assertNothingStored)();
})->with([
    'teks bernama pdf' => ['laporan.pdf', 'ini hanya teks biasa, bukan pdf'],
    'skrip php bernama png' => ['gambar.png', '<?php echo "dieksekusi";'],
    'html bernama jpg' => ['foto.jpg', '<script>alert(1)</script>'],
]);

it('TC-29: satu file tidak valid di antara file valid membatalkan seluruh unggahan', function () {
    $files = [...($this->validFiles)(), ($this->realFile)('rusak.pdf', 'bukan pdf')];
    $this->actingAs($this->owner)->post($this->url, ['files' => $files])
        ->assertSessionHasErrors(['files.4' => 'File ke-5 harus berupa JPG, JPEG, PNG, atau PDF.']);
    ($this->assertNothingStored)();
});

it('FILE-01: file yang gagal diunggah ditolak dengan pesan jelas', function () {
    $file = ($this->realFile)('gagal.pdf', ($this->pdfBytes)(), UPLOAD_ERR_PARTIAL);
    $this->actingAs($this->owner)->post($this->url, ['files' => [$file]])
        ->assertSessionHasErrors(['files.0' => 'File ke-1 gagal diunggah. Coba lagi.']);
    ($this->assertNothingStored)();
});

it('FILE-02, D-184: tanpa file, files bukan array, atau array kosong ditolak; unggah tidak membuat apa pun', function (mixed $files) {
    $this->actingAs($this->owner)->post($this->url, $files === null ? [] : ['files' => $files])
        ->assertSessionHasErrors(['files' => 'Pilih minimal satu file untuk diunggah.']);
    ($this->assertNothingStored)();
})->with(['tanpa key' => [null], 'array kosong' => [[]], 'bukan array' => ['abc']]);

it('FILE-06, DL-18: metadata mencatat uploader, kunjungan, nama asli, ukuran, MIME, waktu; visible_to_patient false', function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $bytes = ($this->pdfBytes)(2048);
    $this->actingAs($this->owner)->post($this->url, ['files' => [($this->realFile)('Hasil Lab Budi.pdf', $bytes)]])->assertSessionHasNoErrors();

    $media = ($this->mediaRows)()->sole();
    expect($media->getCustomProperty('uploaded_by_user_id'))->toBe($this->owner->id)
        ->and($media->custom_properties)->toEqual(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => false])
        ->and($media->model_id)->toBe($this->visit->id)
        ->and($media->name)->toBe('Hasil Lab Budi')
        ->and($media->size)->toBe(strlen($bytes))
        ->and($media->mime_type)->toBe('application/pdf')
        ->and($media->created_at->equalTo(now('UTC')))->toBeTrue();
});

it('FILE-08, 04-security-privacy.md §File: nama file tersimpan acak dengan ekstensi dari isi, tanpa nama asli; konversi tidak dibuat', function () {
    $file = ($this->realFile)('rontgen-budi.jpg', ($this->pngBytes)());
    $this->actingAs($this->owner)->post($this->url, ['files' => [$file]])->assertSessionHasNoErrors();

    $media = ($this->mediaRows)()->sole();
    expect($media->file_name)->toMatch('/^[A-Za-z0-9]{40}\.png$/')
        ->and($media->file_name)->not->toContain('rontgen')
        ->and($media->name)->toBe('rontgen-budi')
        ->and($media->generated_conversions)->toBe([])
        ->and(Storage::disk('medical')->allFiles())->toBe([$media->id.'/'.$media->file_name]);
});

it('04-security-privacy.md §File: nama asli disanitasi (karakter kontrol dibuang) dan dipotong 255 karakter', function () {
    $this->actingAs($this->owner)->post($this->url, ['files' => [
        ($this->realFile)("ron\x07tgen\x00.pdf", ($this->pdfBytes)()),
        ($this->realFile)(str_repeat('a', 300).'.pdf', ($this->pdfBytes)()),
    ]])->assertSessionHasNoErrors();

    $rows = ($this->mediaRows)();
    expect($rows->first()->name)->toBe('rontgen')->and($rows->last()->name)->toBe(str_repeat('a', 255));
});

it('FILE-04, NFR-13: file hanya di disk medical dan tidak pernah di disk public, tanpa URL', function () {
    $this->actingAs($this->owner)->post($this->url, ['files' => ($this->validFiles)()])->assertSessionHasNoErrors();

    expect(Storage::disk('public')->allFiles())->toBe([])->and(Storage::disk('medical')->allFiles())->toHaveCount(4);
    foreach (($this->mediaRows)() as $media) {
        expect($media->disk)->toBe('medical');
    }
});

it('FILE-06, 04-security-privacy.md §File dan §Audit: audit medical-files per file dengan kunjungan, nama, ukuran, MIME, tanpa isi dan tanpa nama acak', function () {
    $this->actingAs($this->owner)->post($this->url, ['files' => ($this->validFiles)()])->assertSessionHasNoErrors();

    $media = ($this->mediaRows)();
    $logs = Activity::query()->orderBy('id')->get();
    expect($logs)->toHaveCount(4);
    foreach ($logs as $index => $log) {
        $row = $media[$index];
        expect($log->log_name)->toBe('medical-files')->and($log->description)->toBe('upload_medical_file')
            ->and($log->causer_id)->toBe($this->owner->id)->and($log->subject_type)->toBe(Media::class)->and($log->subject_id)->toBe($row->id)
            ->and($log->properties->all())->toEqual([
                'visit_id' => $this->visit->id, 'name' => $row->name, 'size' => $row->size, 'mime_type' => $row->mime_type,
            ]);
        expect(json_encode($log->properties))->not->toContain($row->file_name);
    }
});

it('MED-02, D-184: toast sukses menyebut jumlah lampiran dan nama pasien', function () {
    $this->actingAs($this->owner)->from('/staff/dashboard')->post($this->url, ['files' => ($this->validFiles)()])->assertRedirect('/staff/dashboard');
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => '4 lampiran untuk '.$this->visit->patient->name.' berhasil diunggah.',
    ]));
});

it('FILE-03, D-184: asisten dalam scope praktik boleh mengunggah tanpa delegasi; uploader tercatat', function () {
    $this->actingAs($this->assistant)->post($this->url, ['files' => [($this->realFile)('asisten.pdf', ($this->pdfBytes)())]])->assertSessionHasNoErrors();

    $media = ($this->mediaRows)()->sole();
    expect($media->getCustomProperty('uploaded_by_user_id'))->toBe($this->assistant->id);
    expect(Activity::query()->sole()->causer_id)->toBe($this->assistant->id);
});

it('FILE-03, D-184: input tambahan (visible_to_patient, uploader, disk, collection) diabaikan', function () {
    $this->actingAs($this->owner)->post($this->url, [
        'files' => [($this->realFile)('x.pdf', ($this->pdfBytes)())],
        'visible_to_patient' => true, 'uploaded_by_user_id' => 999999, 'disk' => 'public', 'collection_name' => 'default', 'model_id' => 999999,
    ])->assertSessionHasNoErrors();

    $media = ($this->mediaRows)()->sole();
    expect($media->custom_properties)->toEqual(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => false])
        ->and($media->disk)->toBe('medical')->and($media->collection_name)->toBe('medical_files')->and($media->model_id)->toBe($this->visit->id);
});

it('FILE-03, ACCESS-07: tanpa hak atau di luar scope ditolak tanpa menyimpan apa pun', function (string $who, int $status) {
    $files = ['files' => [($this->realFile)('x.pdf', ($this->pdfBytes)())]];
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
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'pasien dengan izin manual' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create()->givePermissionTo('medical-files.manage'),
        'admin dengan izin manual' => User::factory()->withCurrentConsent()->create()->assignRole('admin')->givePermissionTo('medical-files.manage'),
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
        'superadmin dengan izin manual' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin')->givePermissionTo('medical-files.manage'),
    };

    $this->actingAs($actor)->post($this->url, $files)->assertStatus($status);
    ($this->assertNothingStored)();
})->with([
    'dokter lain 404' => ['dokter lain', 404],
    'asisten dokter lain 404' => ['asisten dokter lain', 404],
    'asisten assignment dicabut 404' => ['asisten assignment dicabut', 404],
    'dokter tanpa izin file 403' => ['dokter tanpa izin file', 403],
    'asisten tanpa izin file 403' => ['asisten tanpa izin file', 403],
    'pasien 403' => ['pasien', 403],
    'pasien dengan izin manual 403' => ['pasien dengan izin manual', 403],
    'admin dengan izin manual 403' => ['admin dengan izin manual', 403],
    'superadmin 403' => ['superadmin', 403],
    'superadmin dengan izin manual 403' => ['superadmin dengan izin manual', 403],
]);

it('FILE-03: kunjungan tidak ada 404 dan tamu diarahkan ke login, tanpa menyimpan apa pun', function () {
    $files = ['files' => [($this->realFile)('x.pdf', ($this->pdfBytes)())]];
    $this->actingAs($this->owner)->post('/staff/visits/'.($this->visit->id + 1000).'/files', $files)->assertNotFound();
    auth()->logout();
    $this->post($this->url, $files)->assertRedirect(route('login'));
    ($this->assertNothingStored)();
});

it('FILE-03, D-165: dokter pemilik tetap boleh mengunggah ke kunjungan yang sudah selesai', function () {
    $this->visit->update(['finished_at' => now('UTC')]);
    $this->actingAs($this->owner)->post($this->url, ['files' => [($this->realFile)('susulan.pdf', ($this->pdfBytes)())]])->assertSessionHasNoErrors();
    expect(($this->mediaRows)())->toHaveCount(1);
});

it('D-184: Action mengotorisasi ulang setelah mengunci kunjungan', function () {
    $other = User::factory()->doctor()->create()->doctor()->sole();
    Visit::query()->whereKey($this->visit->id)->update(['doctor_id' => $other->id]);
    $this->visit->load('doctor');

    expect(fn () => app(UploadMedicalFile::class)->handle($this->visit, [($this->realFile)('x.pdf', ($this->pdfBytes)())], $this->owner))
        ->toThrow(AuthorizationException::class);
    ($this->assertNothingStored)();
});

it('D-184, 03-data-model.md §1: audit gagal di file kedua membatalkan semua baris, audit, dan membersihkan file fisik panggilan itu', function () {
    $event = 'eloquent.creating: '.Activity::class;
    $count = 0;
    Event::listen($event, function () use (&$count) {
        if (++$count === 2) {
            throw new RuntimeException('Audit gagal.');
        }
    });
    try {
        expect(fn () => app(UploadMedicalFile::class)->handle($this->visit, ($this->validFiles)(), $this->owner))
            ->toThrow(RuntimeException::class, 'Audit gagal.');
    } finally {
        Event::forget($event);
    }

    ($this->assertNothingStored)();
});

it('D-184, 03-data-model.md §1: kegagalan tidak membersihkan file lampiran yang sudah tercatat dari unggahan sebelumnya', function () {
    app(UploadMedicalFile::class)->handle($this->visit, [($this->realFile)('lama.pdf', ($this->pdfBytes)())], $this->owner);
    $old = ($this->mediaRows)()->sole();

    $event = 'eloquent.creating: '.Activity::class;
    Event::listen($event, fn () => throw new RuntimeException('Audit gagal.'));
    try {
        expect(fn () => app(UploadMedicalFile::class)->handle($this->visit, ($this->validFiles)(), $this->owner))->toThrow(RuntimeException::class);
    } finally {
        Event::forget($event);
    }

    expect(($this->mediaRows)())->toHaveCount(1)->and(Storage::disk('medical')->allFiles())->toBe([$old->id.'/'.$old->file_name]);
});
