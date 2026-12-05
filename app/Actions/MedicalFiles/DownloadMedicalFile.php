<?php

namespace App\Actions\MedicalFiles;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class DownloadMedicalFile
{
    /**
     * Mengotorisasi ulang dan mencatat satu unduhan lampiran [FILE-04, FILE-07, D-185]. Unduhan staf dan pasien sama-sama
     * diaudit. File fisik yang hilang = 404 tanpa audit (tidak ada yang terunduh). Streaming ada di controller.
     */
    public function handle(Media $media, User $actor): Media
    {
        Gate::forUser($actor)->authorize('download', $media);

        if (! Storage::disk($media->disk)->exists($media->getPathRelativeToRoot())) {
            throw (new ModelNotFoundException)->setModel(Media::class, [$media->id]);
        }

        activity('medical-files')->causedBy($actor)->performedOn($media)->withProperties([
            'visit_id' => $media->model_id, 'name' => $media->name, 'size' => $media->size, 'mime_type' => $media->mime_type,
        ])->log('download_medical_file');

        return $media;
    }
}
