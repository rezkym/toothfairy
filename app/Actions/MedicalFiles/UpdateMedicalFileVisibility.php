<?php

namespace App\Actions\MedicalFiles;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class UpdateMedicalFileVisibility
{
    /**
     * Mengatur satu lampiran terlihat atau tersembunyi bagi pasien [FILE-05, D-25, D-185]. Hanya `visible_to_patient` di
     * `custom_properties` yang berubah; lampiran tidak pernah dihapus (03-data-model.md §Hapus permanen, FILE-07: penggantian = unggah baru
     * + sembunyikan yang lama). Nilai efektif yang sudah sama: tanpa tulis dan tanpa audit [D-181]. Mengembalikan Visit
     * dengan relasi `patient` untuk toast.
     */
    public function handle(Media $media, bool $visible, User $actor): Visit
    {
        return DB::transaction(function () use ($media, $visible, $actor): Visit {
            $visit = Visit::query()->lockForUpdate()->findOrFail($media->model_id);
            $current = Media::query()->lockForUpdate()->findOrFail($media->id);
            Gate::forUser($actor)->authorize('updateVisibility', $current);

            $old = $current->getCustomProperty('visible_to_patient') === true;
            if ($old !== $visible) {
                $current->setCustomProperty('visible_to_patient', $visible)->save();
                activity('medical-files')->causedBy($actor)->performedOn($current)->withProperties([
                    'visit_id' => $visit->id, 'name' => $current->name, 'old' => $old, 'new' => $visible,
                ])->log('update_medical_file_visibility');
            }

            return $visit->load('patient');
        });
    }
}
