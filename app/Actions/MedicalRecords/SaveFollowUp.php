<?php

namespace App\Actions\MedicalRecords;

use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\FollowUpScheduled;
use App\Support\ClinicalVersion;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveFollowUp
{
    private const FIELDS = ['due_on', 'note', 'status'];

    /**
     * Membuat ($followUp null) atau mengubah tindak lanjut/kontrol [MED-07, MED-10, D-188]. Hanya dokter pemilik kunjungan.
     * Batal = status `cancelled`, tidak pernah menghapus baris (03-data-model.md §Hapus permanen). Nilai lama/baru tercatat di activitylog
     * `medical-records` (MED-10, D-28); perubahan yang tidak nyata sukses tanpa tulis, audit, dan notifikasi.
     * Mengembalikan FollowUp dengan relasi `patient` untuk toast.
     *
     * @param  array<string, mixed>  $attributes  key `due_on` (Y-m-d|null), `note`, `status` (hanya saat mengubah); key absen = tidak diubah.
     *                                            Saat mengubah wajib memuat `base_version`, yaitu versi baris yang dibaca layar pengirim.
     */
    public function handle(Visit $visit, ?FollowUp $followUp, array $attributes, User $actor): FollowUp
    {
        return DB::transaction(function () use ($visit, $followUp, $attributes, $actor): FollowUp {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateFollowUp', $currentVisit);
            $currentVisit->load('patient.accountUser', 'branch');
            $record = $followUp === null
                ? new FollowUp
                : FollowUp::query()->where('visit_id', $currentVisit->id)->lockForUpdate()->findOrFail($followUp->id);
            $isNew = ! $record->exists;
            if (! $isNew) {
                ClinicalVersion::ensureCurrent($record->version, (int) $attributes['base_version']);
            }
            $old = $isNew
                ? ['due_on' => null, 'note' => null, 'status' => FollowUpStatus::Scheduled->value]
                : ['due_on' => $record->due_on?->toDateString(), 'note' => $record->note, 'status' => $record->status->value];
            $new = [...$old, ...Arr::only($attributes, $isNew ? ['due_on', 'note'] : self::FIELDS)];
            $new['status'] = $new['status'] instanceof FollowUpStatus ? $new['status']->value : $new['status'];
            $changes = array_filter($new, fn (mixed $value, string $field): bool => $value !== $old[$field], ARRAY_FILTER_USE_BOTH);
            $record->setRelation('patient', $currentVisit->patient);
            if (! $isNew && $changes === []) {
                return $record;
            }

            $this->ensureAllowed($currentVisit, $old, $new, $changes, $isNew);
            $record->fill($new);
            if ($isNew) {
                $record->fill([
                    'visit_id' => $currentVisit->id, 'patient_id' => $currentVisit->patient_id,
                    'doctor_id' => $currentVisit->doctor_id, 'created_by_user_id' => $actor->id,
                ]);
            } else {
                $record->version++;
            }
            $record->save();
            activity('medical-records')->causedBy($actor)->performedOn($record)->withProperties([
                'old' => $isNew ? null : Arr::only($old, array_keys($changes)),
                'new' => $isNew ? $new : $changes, 'method' => 'direct',
            ])->log('save_follow_up');
            $this->notifyPatientAccount($currentVisit, $record, $isNew);

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $changes
     */
    private function ensureAllowed(Visit $visit, array $old, array $new, array $changes, bool $isNew): void
    {
        // D-188: selesai dan dibatalkan final.
        if (! $isNew && $old['status'] !== FollowUpStatus::Scheduled->value) {
            throw ValidationException::withMessages(['status' => trans('follow-ups.final')]);
        }
        if ($new['due_on'] === null && $new['note'] === null) {
            throw ValidationException::withMessages(['due_on' => trans('follow-ups.due_on_or_note_required')]);
        }
        // D-188 (keputusan user): tanggal baru/diubah tidak boleh sebelum hari ini menurut zona cabang kunjungan.
        if ($new['due_on'] !== null && ($isNew || array_key_exists('due_on', $changes)) && $new['due_on'] < now($visit->branch->timezone)->toDateString()) {
            throw ValidationException::withMessages(['due_on' => trans('follow-ups.due_on_past')]);
        }
    }

    /** Pemilik akun saja; selesai bukan kabar baru bagi pasien. Snapshot dan penerima dibekukan, kirim setelah commit terluar. */
    private function notifyPatientAccount(Visit $visit, FollowUp $followUp, bool $created): void
    {
        $recipient = $visit->patient->accountUser;
        if ($recipient === null || $followUp->status === FollowUpStatus::Completed) {
            return;
        }

        $notification = new FollowUpScheduled($followUp, $created);
        DB::afterCommit(fn () => $recipient->notify($notification));
    }
}
