<?php

namespace App\Actions\Audit;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\Visit;
use App\Support\Audit\PracticeAuditScope;
use Illuminate\Support\Arr;
use Spatie\Activitylog\Models\Activity;

/**
 * Penentu pasangan (dokter, cabang) satu catatan audit [D-250]: SATU sumber aturan untuk penulisan (`LogActivityWithBranches`) dan
 * backfill. Sumbernya selalu tersimpan di catatan atau tidak berubah (properti, sesi, kunjungan), jadi backfill boleh mengisi semua jenis.
 * Cabang NULL = berlaku di semua cabang dokter (toleransi keterlambatan). Aturan per jenis ada di jalur/m10-catatan.md MT-T11.8-01.
 */
class ResolveActivityPracticePairs
{
    /**
     * @return list<array{doctor_id: int, branch_id: int|null}> unik, terurut; `$verify` memastikan dokter/cabangnya ada (FK).
     */
    public function handle(Activity $activity, bool $verify = true): array
    {
        $logName = (string) $activity->log_name;
        $description = (string) $activity->description;
        if (! PracticeAuditScope::matches($logName, $description)) {
            return [];
        }
        $properties = $activity->properties?->toArray() ?? [];

        /** @var list<array{0: int, 1: int|null}> $pairs */
        $pairs = match (true) {
            $logName === 'medical-records' => $this->fromMedicalRecords($activity, $description, $properties),
            $logName === 'medical-files' => $this->fromVisitIds([Arr::get($properties, 'visit_id')]),
            $logName === 'doctor-settings' => $this->fromDoctorOnly($activity, $properties),
            $logName === 'appointments' => $this->fromSessions($properties),
            $description === 'update_doctor_branches' => $this->fromDoctorBranchLists($properties),
            default => $this->fromScopeOrSubject($activity, $properties),
        };

        return $this->normalize($pairs, $verify);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<array{0: int, 1: int|null}>
     */
    private function fromScopeOrSubject(Activity $activity, array $properties): array
    {
        foreach (['scope', ''] as $prefix) {
            $doctorId = Arr::get($properties, $prefix === '' ? 'doctor_id' : "{$prefix}.doctor_id");
            $branchId = Arr::get($properties, $prefix === '' ? 'branch_id' : "{$prefix}.branch_id");
            if ($this->isId($doctorId) && $this->isId($branchId)) {
                return [[(int) $doctorId, (int) $branchId]];
            }
        }

        return $this->fromSubjectSession($activity);
    }

    /** @return list<array{0: int, 1: int|null}> */
    private function fromSubjectSession(Activity $activity): array
    {
        if ($activity->subject_type !== (new AppointmentSession)->getMorphClass() || $activity->subject_id === null) {
            return [];
        }
        $session = AppointmentSession::query()->find($activity->subject_id);

        return $session === null ? [] : [[$session->doctor_id, $session->branch_id]];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<array{0: int, 1: int|null}>
     */
    private function fromSessions(array $properties): array
    {
        $ids = array_values(array_filter([
            Arr::get($properties, 'appointment_session_id'), Arr::get($properties, 'before.appointment_session_id'), Arr::get($properties, 'after.appointment_session_id'),
        ], fn (mixed $id): bool => $this->isId($id)));

        $pairs = [];
        foreach ($ids === [] ? [] : AppointmentSession::query()->whereIn('id', $ids)->get(['doctor_id', 'branch_id']) as $session) {
            $pairs[] = [$session->doctor_id, $session->branch_id];
        }

        return $pairs;
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<array{0: int, 1: int|null}>
     */
    private function fromDoctorOnly(Activity $activity, array $properties): array
    {
        $doctorId = Arr::get($properties, 'doctor_id');
        if (! $this->isId($doctorId) && $activity->subject_type === (new Doctor)->getMorphClass()) {
            $doctorId = $activity->subject_id;
        }

        return $this->isId($doctorId) ? [[(int) $doctorId, null]] : [];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<array{0: int, 1: int|null}>
     */
    private function fromDoctorBranchLists(array $properties): array
    {
        $doctorId = Arr::get($properties, 'scope.doctor_id');
        if (! $this->isId($doctorId)) {
            return [];
        }
        $branchIds = [...Arr::wrap(Arr::get($properties, 'before.branch_ids')), ...Arr::wrap(Arr::get($properties, 'after.branch_ids'))];

        return array_map(fn (mixed $branchId): array => [(int) $doctorId, (int) $branchId], array_values(array_filter($branchIds, fn (mixed $id): bool => $this->isId($id))));
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<array{0: int, 1: int|null}>
     */
    private function fromMedicalRecords(Activity $activity, string $description, array $properties): array
    {
        $visit = $this->visitOfSubject($activity);
        if ($visit === null) {
            return [];
        }
        $doctorIds = [$visit->doctor_id];
        if ($description === 'view_cross_doctor_history') {
            // Dokter sebagai pembaca (pemilik kunjungan ini) atau pemilik data yang dibaca (doctor_ids).
            $doctorIds = [...$doctorIds, ...array_values(array_filter(Arr::wrap(Arr::get($properties, 'doctor_ids')), fn (mixed $id): bool => $this->isId($id)))];
        }

        return array_map(fn (mixed $doctorId): array => [(int) $doctorId, $visit->branch_id], $doctorIds);
    }

    private function visitOfSubject(Activity $activity): ?Visit
    {
        if ($activity->subject_id === null) {
            return null;
        }
        $subjectType = $activity->subject_type;

        return match (true) {
            $subjectType === (new Visit)->getMorphClass() => Visit::query()->find($activity->subject_id),
            $subjectType === (new MedicalRecord)->getMorphClass() => Visit::query()->whereIn('id', MedicalRecord::query()->whereKey($activity->subject_id)->select('visit_id'))->first(),
            $subjectType === (new MedicalChangeRequest)->getMorphClass() => Visit::query()->whereIn('id', MedicalRecord::query()
                ->whereIn('id', MedicalChangeRequest::query()->whereKey($activity->subject_id)->select('medical_record_id'))->select('visit_id'))->first(),
            default => null,
        };
    }

    /**
     * @param  list<mixed>  $visitIds
     * @return list<array{0: int, 1: int|null}>
     */
    private function fromVisitIds(array $visitIds): array
    {
        $ids = array_values(array_filter($visitIds, fn (mixed $id): bool => $this->isId($id)));

        $pairs = [];
        foreach ($ids === [] ? [] : Visit::query()->whereIn('id', $ids)->get(['doctor_id', 'branch_id']) as $visit) {
            $pairs[] = [$visit->doctor_id, $visit->branch_id];
        }

        return $pairs;
    }

    /**
     * @param  list<array{0: int, 1: int|null}>  $pairs
     * @return list<array{doctor_id: int, branch_id: int|null}>
     */
    private function normalize(array $pairs, bool $verify): array
    {
        $unique = [];
        foreach ($pairs as [$doctorId, $branchId]) {
            $unique[$doctorId.':'.($branchId ?? '-')] = ['doctor_id' => (int) $doctorId, 'branch_id' => $branchId === null ? null : (int) $branchId];
        }
        ksort($unique);
        $pairs = array_values($unique);
        if (! $verify || $pairs === []) {
            return $pairs;
        }

        $doctors = array_flip(Doctor::query()->whereIn('id', array_column($pairs, 'doctor_id'))->pluck('id')->all());
        $branchIds = array_values(array_filter(array_column($pairs, 'branch_id'), fn (?int $id): bool => $id !== null));
        $branches = array_flip($branchIds === [] ? [] : Branch::query()->whereIn('id', $branchIds)->pluck('id')->all());

        return array_values(array_filter($pairs, fn (array $pair): bool => isset($doctors[$pair['doctor_id']]) && ($pair['branch_id'] === null || isset($branches[$pair['branch_id']]))));
    }

    private function isId(mixed $value): bool
    {
        return is_int($value) || (is_string($value) && ctype_digit($value));
    }
}
