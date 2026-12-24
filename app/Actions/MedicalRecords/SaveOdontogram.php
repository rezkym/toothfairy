<?php

namespace App\Actions\MedicalRecords;

use App\Models\MedicalEditDelegation;
use App\Models\OdontogramEntry;
use App\Models\User;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use App\Support\OdontogramEntries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveOdontogram
{
    /** Nama field odontogram di delegasi dan change request [MedicalRecordField::Odontogram]. */
    public const FIELD = 'odontogram';

    /**
     * @param  array<int, array<string, mixed>>  $entries
     * @param  int  $baseVersion  `visits.odontogram_version` yang dibaca layar pengirim
     */
    public function handle(Visit $visit, array $entries, User $actor, int $baseVersion): Visit
    {
        return DB::transaction(function () use ($visit, $entries, $actor, $baseVersion): Visit {
            $currentVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            Gate::forUser($actor)->authorize('updateOdontogram', $currentVisit);
            ClinicalVersion::ensureCurrent($currentVisit->odontogram_version, $baseVersion);
            $method = Gate::forUser($actor)->allows('actsAsAssistant', $currentVisit)
                ? ['method' => 'delegation', ...$this->delegationContext($currentVisit, $actor)]
                : ['method' => 'direct'];
            $this->replace($currentVisit, $entries, $actor, $method);

            return $currentVisit->load('patient');
        });
    }

    /**
     * Mengganti seluruh entri aktif kunjungan (domains/07-odontogram/backend.md §3.1): entri lama ditandai `superseded_at`, bukan dihapus [D-179],
     * lalu set baru ditulis. Visit harus sudah terkunci dan pemanggil sudah mengotorisasi.
     * Perubahan menaikkan `visits.odontogram_version`; versi tidak dibandingkan di sini karena persetujuan memakai snapshotnya sendiri.
     * Mengembalikan false bila himpunan entri tidak berubah: tanpa tulis, tanpa naik versi, dan tanpa audit.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @param  array<string, mixed>  $method
     */
    public function replace(Visit $visit, array $entries, User $actor, array $method): bool
    {
        $new = OdontogramEntries::canonical($entries);
        $old = OdontogramEntries::forVisit($visit->id);
        if ($new === $old) {
            return false;
        }

        $now = now();
        // UPDATE tanpa baris yang cocok mengambil gap lock; pada isian pertama dua kunjungan sekaligus itu deadlock.
        if ($old !== []) {
            OdontogramEntry::query()->active()->where('visit_id', $visit->id)->update(['superseded_at' => $now, 'updated_at' => $now]);
        }
        OdontogramEntry::query()->insert(array_map(fn (array $entry): array => [
            ...$entry, 'visit_id' => $visit->id, 'patient_id' => $visit->patient_id,
            'recorded_by_user_id' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
        ], $new));
        // Penanda versi saja: kolom lain kunjungan, termasuk `updated_at`, tidak berubah.
        Visit::withoutTimestamps(fn () => $visit->increment('odontogram_version'));
        activity('medical-records')->causedBy($actor)->performedOn($visit)->withProperties([
            'old' => $old, 'new' => $new, ...$method,
        ])->log('save_odontogram');

        return true;
    }

    /**
     * D-169: delegasi dibaca ulang dengan kunci setelah kunci kunjungan; hanya delegasi berlaku yang memuat odontogram.
     *
     * @return array{delegation_ids: list<int>, giver_user_id: int}
     */
    public function delegationContext(Visit $visit, User $actor): array
    {
        $delegations = MedicalEditDelegation::query()->effectiveFor($actor->id, $visit->doctor_id, $visit->branch_id)
            ->orderBy('id')->lockForUpdate()->get()
            ->filter(fn (MedicalEditDelegation $delegation): bool => in_array(self::FIELD, $delegation->allowed_fields, true));
        if ($delegations->isEmpty()) {
            throw new AuthorizationException;
        }

        return [
            'delegation_ids' => array_values($delegations->map(fn (MedicalEditDelegation $delegation): int => $delegation->id)->all()),
            'giver_user_id' => $visit->doctor()->firstOrFail()->user_id,
        ];
    }
}
