<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * D-485, D-599, FILE-03 (domains/06-clinical-records/spec.md §4.4, §4.10): akun dokter sekaligus asisten mengelola lampiran kunjungan
 * dokter pemberi seperti asisten biasa (`medical-files.manage` + penugasan aktif pada praktik sah), tanpa syarat delegasi.
 */
beforeEach(function () {
    Storage::fake('medical');
    Storage::fake('public');
    $this->uploadDirectory = storage_path('logs/testing-uploads-dual');
    File::ensureDirectoryExists($this->uploadDirectory);
    $this->branch = Branch::factory()->create();
    $this->giver = User::factory()->doctor()->withCurrentConsent()->create();
    $this->giverDoctor = $this->giver->doctor()->sole();
    DoctorBranch::factory()->create(['doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id]);
    $this->dual = User::factory()->doctor()->assistantOf($this->giverDoctor, $this->branch)->withCurrentConsent()->create();
    $this->visit = Visit::factory()->create(['doctor_id' => $this->giverDoctor->id, 'branch_id' => $this->branch->id]);
    $this->media = $this->visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Hasil Lab')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->giver->id, 'visible_to_patient' => false])->toMediaCollection('medical_files');
    $this->pdf = function (): UploadedFile {
        $path = $this->uploadDirectory.'/'.uniqid('upload-', true);
        file_put_contents($path, "%PDF-1.4\n%%EOF\n");

        return new UploadedFile($path, 'rontgen.pdf', null, null, true);
    };
    $this->revokeAssignment = fn () => DoctorAssistantAssignment::query()->where('assistant_user_id', $this->dual->id)
        ->update(['status' => AssignmentStatus::Revoked]);
});

afterEach(function () {
    File::deleteDirectory($this->uploadDirectory);
});

it('D-599, FILE-03, 06 §4.10: akun ganda mengunggah, mengunduh, dan mengatur visibilitas lampiran kunjungan dokter pemberi tanpa delegasi', function () {
    $this->actingAs($this->dual)->post('/staff/visits/'.$this->visit->id.'/files', ['files' => [($this->pdf)()]])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/files/'.$this->media->id.'/download')->assertOk();
    $this->put('/staff/files/'.$this->media->id.'/visibility', ['is_visible_to_patient' => true])->assertRedirect()->assertSessionHasNoErrors();

    expect(Media::query()->where('model_id', $this->visit->id)->count())->toBe(2)
        ->and($this->media->refresh()->getCustomProperty('visible_to_patient'))->toBeTrue()
        ->and(Activity::query()->orderBy('id')->pluck('description')->all())
        ->toBe(['upload_medical_file', 'download_medical_file', 'update_medical_file_visibility']);
});

it('D-599, D-186: halaman kunjungan dokter pemberi memuat daftar lampiran dan hak kelola bagi akun ganda', function () {
    $this->withoutVite();

    $props = $this->actingAs($this->dual)->get('/staff/visits/'.$this->visit->id)->assertOk()->inertiaProps();

    expect($props['can_manage_files'])->toBeTrue()->and(array_column($props['files'], 'id'))->toBe([$this->media->id]);
});

it('D-599, D-444, FILE-03: penugasan dicabut → akun ganda tidak mengunggah, mengunduh, atau mengatur lampiran (404, tanpa audit)', function () {
    ($this->revokeAssignment)();

    $this->actingAs($this->dual)->post('/staff/visits/'.$this->visit->id.'/files', ['files' => [($this->pdf)()]])->assertNotFound();
    $this->get('/files/'.$this->media->id.'/download')->assertNotFound();
    $this->put('/staff/files/'.$this->media->id.'/visibility', ['is_visible_to_patient' => true])->assertNotFound();

    expect(Media::query()->count())->toBe(1)->and(Activity::query()->count())->toBe(0);
});
