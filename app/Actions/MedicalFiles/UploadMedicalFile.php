<?php

namespace App\Actions\MedicalFiles;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;
use UnexpectedValueException;

class UploadMedicalFile
{
    private const STORED_NAME_LENGTH = 40;

    private const NAME_MAX_LENGTH = 255;

    /**
     * Mengunggah satu atau banyak lampiran ke kunjungan [FILE-01..03, D-184]. Semua file atau tidak sama sekali: satu
     * transaksi untuk baris media + audit per file. Tipe/ukuran sudah divalidasi FormRequest. Mengembalikan Visit dengan
     * relasi `patient` untuk toast.
     *
     * @param  list<UploadedFile>  $files
     */
    public function handle(Visit $visit, array $files, User $actor): Visit
    {
        $created = [];

        try {
            return DB::transaction(function () use ($visit, $files, $actor, &$created): Visit {
                $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
                Gate::forUser($actor)->authorize('uploadMedicalFile', $currentVisit);

                foreach ($files as $file) {
                    $media = $this->store($currentVisit, $file, $actor);
                    $created[] = $media;
                    $this->audit($currentVisit, $media, $actor);
                }

                return $currentVisit->load('patient');
            });
        } catch (Throwable $exception) {
            $this->discardUncommittedFiles($created);

            throw $exception;
        }
    }

    private function store(Visit $visit, UploadedFile $file, User $actor): Media
    {
        // Nama di disk acak dengan ekstensi dari ISI file; nama asli hanya metadata [04-security-privacy.md §File, FILE-08].
        $extension = $file->guessExtension() ?? throw new UnexpectedValueException('Ekstensi lampiran tidak dapat ditentukan dari isi file.');

        return $visit->addMedia($file)
            ->usingName($this->displayName($file))
            ->usingFileName(Str::random(self::STORED_NAME_LENGTH).'.'.$extension)
            ->withCustomProperties(['uploaded_by_user_id' => $actor->id, 'visible_to_patient' => false])
            ->toMediaCollection(Visit::MEDICAL_FILES_COLLECTION);
    }

    private function displayName(UploadedFile $file): string
    {
        $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        return mb_substr((string) preg_replace('/\p{C}+/u', '', $name), 0, self::NAME_MAX_LENGTH);
    }

    private function audit(Visit $visit, Media $media, User $actor): void
    {
        activity('medical-files')->causedBy($actor)->performedOn($media)->withProperties([
            'visit_id' => $visit->id, 'name' => $media->name, 'size' => $media->size, 'mime_type' => $media->mime_type,
        ])->log('upload_medical_file');
    }

    /**
     * Baris media panggilan yang gagal sudah di-rollback sehingga file fisiknya tidak pernah tercatat; hanya file itu
     * yang dibersihkan. Lampiran yang sudah tersimpan tidak pernah dihapus (03-data-model.md §Hapus permanen, D-184).
     *
     * @param  list<Media>  $created
     */
    private function discardUncommittedFiles(array $created): void
    {
        foreach ($created as $media) {
            Storage::disk($media->disk)->deleteDirectory(dirname($media->getPathRelativeToRoot()));
        }
    }
}
