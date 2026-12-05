<?php

namespace App\Http\Resources;

use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Lampiran yang terlihat pasien di detail riwayat kunjungan [D-191 (a), FILE-05, DL-32]; whitelist: tanpa path, `file_name` acak,
 * ID pengunggah, penanda visibilitas, atau custom properties. Unduh lewat `files.download` (Policy memeriksa ulang, D-185).
 *
 * @mixin Media
 */
class PatientMedicalFileResource extends JsonResource
{
    /**
     * Lampiran `$visit` dengan penanda `visible_to_patient === true` saja (boolean persis), terbaru dulu, tanpa pagination.
     *
     * @return list<array<string, mixed>>
     */
    public static function listFor(Visit $visit, Request $request): array
    {
        return array_values(Media::query()->where('model_type', $visit->getMorphClass())->where('model_id', $visit->id)
            ->where('collection_name', Visit::MEDICAL_FILES_COLLECTION)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->filter(fn (Media $file): bool => $file->getCustomProperty('visible_to_patient') === true)
            ->map(fn (Media $file): array => (new self($file))->resolve($request))->all());
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'size' => $this->size, 'mime_type' => $this->mime_type,
            'created_at' => $this->created_at->toISOString(), 'download_url' => route('files.download', $this->id, false),
        ];
    }
}
