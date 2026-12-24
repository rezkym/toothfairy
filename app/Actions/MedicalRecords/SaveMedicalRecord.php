<?php

namespace App\Actions\MedicalRecords;

use App\Enums\MedicalRecordField;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveMedicalRecord
{
    public const FIELDS = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];

    /** Catatan internal tidak pernah bisa didelegasikan [D-36]. */
    public const DELEGABLE_FIELDS = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation'];

    /**
     * @param  array<string, mixed>  $attributes
     * @param  int  $baseVersion  versi catatan yang dibaca layar pengirim; 0 = catatan belum ada
     */
    public function handle(Visit $visit, array $attributes, User $actor, int $baseVersion): MedicalRecord
    {
        return DB::transaction(function () use ($visit, $attributes, $actor, $baseVersion): MedicalRecord {
            // D-165: kunci induk juga melindungi simpan pertama ketika record belum ada.
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateMedicalRecord', $currentVisit);
            // D-986: tanpa lockForUpdate, karena mengunci catatan yang belum ada mengambil gap lock yang bisa membuat deadlock antar-kunjungan.
            // Kunci kunjungan harus tetap query pertama: bacaan biasa sebelumnya membekukan snapshot REPEATABLE READ, sehingga versi lama bisa menimpa.
            $record = MedicalRecord::query()->where('visit_id', $currentVisit->id)->firstOrNew();
            $isNew = ! $record->exists;
            ClinicalVersion::ensureCurrent($isNew ? 0 : $record->version, $baseVersion);
            $before = $isNew ? null : $record->only(self::FIELDS);
            $record->fill(Arr::only($attributes, self::FIELDS));
            $changes = Arr::only($record->getDirty(), self::FIELDS);
            // D-599: jalur dicatat menurut peran akun pada kunjungan ini (akun dokter sekaligus asisten = jalur asisten di praktik penugasannya).
            $method = Gate::forUser($actor)->allows('actsAsAssistant', $currentVisit)
                ? ['method' => 'delegation', ...$this->authorizeDelegatedChanges($currentVisit, $actor, $changes, $before ?? [])]
                : ['method' => 'direct'];

            if ($isNew || $changes !== []) {
                $record->visit_id = $currentVisit->id;
                $record->version = $isNew ? 1 : $record->version + 1;
                $record->updatedByUser()->associate($actor);
                $record->save();
                activity('medical-records')->causedBy($actor)->performedOn($record)->withProperties([
                    'old' => $before === null ? null : Arr::only($before, array_keys($changes)),
                    'new' => $changes, 'version' => $record->version, ...$method,
                ])->log('save_medical_record');
            }

            return $record->setRelation('visit', $currentVisit->load('patient'));
        });
    }

    /**
     * D-169: delegasi dibaca ulang dengan kunci setelah kunci kunjungan; hanya field yang nilainya benar-benar berbeda
     * dari DB yang harus tercakup (gabungan semua delegasi berlaku), selain itu seluruh simpan ditolak.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $before
     * @return array{delegation_ids: list<int>, giver_user_id: int}
     */
    private function authorizeDelegatedChanges(Visit $visit, User $actor, array $changes, array $before): array
    {
        $delegations = MedicalEditDelegation::query()->effectiveFor($actor->id, $visit->doctor_id, $visit->branch_id)
            ->orderBy('id')->lockForUpdate()->get();
        if ($delegations->isEmpty()) {
            throw new AuthorizationException;
        }

        // Record baru: field yang dikirim kosong bukan perubahan, agar form penuh asisten tetap bisa disimpan.
        $changedFields = array_keys(array_filter($changes, fn (mixed $value, string $field): bool => ($before[$field] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        $notDelegated = array_filter($changedFields, fn (string $field): bool => ! $this->delegationsCovering($delegations, $field)->isNotEmpty());
        if ($notDelegated !== []) {
            throw ValidationException::withMessages(array_map(
                fn (string $field): string => trans('medical-records.field_not_delegated', ['field' => MedicalRecordField::from($field)->label()]),
                array_combine($notDelegated, $notDelegated),
            ));
        }

        $usedDelegations = $delegations->filter(fn (MedicalEditDelegation $delegation): bool => array_intersect($delegation->allowed_fields, $changedFields) !== []);

        return [
            'delegation_ids' => array_values($usedDelegations->map(fn (MedicalEditDelegation $delegation): int => $delegation->id)->all()),
            'giver_user_id' => $visit->doctor()->firstOrFail()->user_id,
        ];
    }

    /**
     * @param  Collection<int, MedicalEditDelegation>  $delegations
     * @return Collection<int, MedicalEditDelegation>
     */
    private function delegationsCovering(Collection $delegations, string $field): Collection
    {
        return in_array($field, self::DELEGABLE_FIELDS, true)
            ? $delegations->filter(fn (MedicalEditDelegation $delegation): bool => in_array($field, $delegation->allowed_fields, true))
            : new Collection;
    }
}
