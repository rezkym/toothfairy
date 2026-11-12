<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Baris lampiran tab Lampiran petugas [D-185, D-186]; whitelist: tanpa path, `file_name` acak, ID pengunggah, custom properties.
 * `$uploaderNames` = peta ID pengunggah → nama (satu query oleh pemanggil, tanpa N+1).
 *
 * @mixin Media
 */
class StaffMedicalFileResource extends JsonResource
{
    /** @param array<int, string> $uploaderNames */
    public function __construct(Media $resource, protected array $uploaderNames = [])
    {
        parent::__construct($resource);
    }

    /**
     * Lampiran semua kunjungan di `$visits` (sudah dibatasi scope pemanggil), terbaru dulu, tanpa pagination [D-186];
     * query tetap: Media (+ kunjungan dan dokter bila `$withVisit`) dan nama pengunggah.
     *
     * @param  Builder<Visit>  $visits
     * @return list<array<string, mixed>>
     */
    public static function listFor(Builder $visits, Request $request, bool $withVisit = false): array
    {
        $media = Media::query()->where('model_type', (new Visit)->getMorphClass())->where('collection_name', Visit::MEDICAL_FILES_COLLECTION)
            ->whereIn('model_id', $visits->select('visits.id'))->orderByDesc('created_at')->orderByDesc('id')
            ->when($withVisit, fn (Builder $query) => $query->with('model.doctor'))->get();
        $ids = $media->map(fn (Media $file): mixed => $file->getCustomProperty('uploaded_by_user_id'))->filter(fn (mixed $id): bool => is_int($id))->unique()->values();
        /** @var array<int, string> $names */
        $names = User::query()->whereKey($ids)->pluck('name', 'id')->all();

        return array_values($media->map(fn (Media $file): array => ($withVisit ? new StaffPatientMedicalFileResource($file, $names) : new self($file, $names))->resolve($request))->all());
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $uploaderId = $this->getCustomProperty('uploaded_by_user_id');

        return [
            'id' => $this->id, 'name' => $this->name, 'size' => $this->size, 'mime_type' => $this->mime_type,
            'created_at' => $this->created_at->toISOString(),
            'uploaded_by_name' => is_int($uploaderId) ? ($this->uploaderNames[$uploaderId] ?? null) : null,
            'visible_to_patient' => $this->getCustomProperty('visible_to_patient') === true,
            'download_url' => route('files.download', $this->id, false),
        ];
    }
}
