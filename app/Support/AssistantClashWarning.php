<?php

namespace App\Support;

use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Peringatan bahwa seorang asisten bertugas di dua cabang pada jam yang beririsan (domains/03-schedule-sessions/spec.md §4 "Asisten dan sesi
 * di dua cabang"; D-516, D-531, D-649, D-650). Hanya membaca dan menyusun teks; dipanggil controller sesudah simpanan selesai, tidak pernah
 * menggagalkannya. Yang dibandingkan: jam yang baru disimpan di satu praktik lawan jam penugasan Aktif atau Perlu Konfigurasi asisten itu di
 * cabang BERBEDA (rumus irisan hanya di `OccupiedTimes`). Teks tidak memuat nama dokter atau cabang bagi pelaku yang tidak berhak atas
 * praktik lain itu.
 */
final class AssistantClashWarning
{
    /** Paling banyak kalimat yang ditulis; sisanya dirangkum satu kalimat "Ada n bentrok tugas asisten lainnya.". */
    public const MAX_LISTED_SENTENCES = 3;

    public function __construct(private readonly PracticeUpcomingHours $upcomingHours) {}

    /**
     * Toast simpanan: sukses biasa, atau peringatan yang memuat kalimat sukses lalu peringatan.
     *
     * @return array{type: string, message: string}
     */
    public static function toast(string $successMessage, ?string $warning): array
    {
        return $warning === null
            ? ['type' => 'success', 'message' => $successMessage]
            : ['type' => 'warning', 'message' => $successMessage.' '.$warning];
    }

    /** Jadwal mingguan yang baru dibuat, berubah jam, atau diaktifkan kembali; tidak ada peringatan bila slotnya tidak baru. */
    public function forSchedule(PracticeSchedule $schedule, User $actor): ?string
    {
        if (! $schedule->hasNewSlots()) {
            return null;
        }

        return $this->message($this->clashes($schedule->branch_id, $this->scheduleIntervals([$schedule]), $this->practiceAssistantIds($schedule->doctor_id, $schedule->branch_id)), $actor);
    }

    /** Sesi manual baru, jam atau tanggal berubah, atau dibuka kembali dari Dibatalkan. */
    public function forSession(AppointmentSession $session, User $actor): ?string
    {
        if ($session->state === SessionState::Cancelled || ! $this->hasNewHours($session)) {
            return null;
        }

        return $this->message($this->clashes($session->branch_id, [[$session->starts_at->getTimestamp(), $session->ends_at->getTimestamp()]], $this->practiceAssistantIds($session->doctor_id, $session->branch_id)), $actor);
    }

    /** Asisten menerima undangan: seluruh jam praktik yang baru diikutinya lawan penugasannya yang lain. */
    public function forAcceptedInvite(DoctorAssistantAssignment $assignment, User $actor): ?string
    {
        return $this->message($this->clashes($assignment->branch_id, $this->practiceIntervals($assignment), [$assignment->assistant_user_id]), $actor);
    }

    /**
     * Onboarding: untuk asisten yang menyelesaikannya seluruh jam praktik; untuk asisten lain di praktik itu hanya slot dari jadwal yang
     * baru atau berubah dalam permintaan itu (relasi `savedSchedules` diisi `CompleteAssignmentOnboarding`).
     */
    public function forOnboarding(DoctorAssistantAssignment $assignment, User $actor): ?string
    {
        $clashes = $this->clashes($assignment->branch_id, $this->practiceIntervals($assignment), [$assignment->assistant_user_id]);
        $changed = $assignment->getRelation('savedSchedules')->filter(fn (PracticeSchedule $schedule): bool => $schedule->hasNewSlots())->values()->all();
        $others = array_values(array_diff($this->practiceAssistantIds($assignment->doctor_id, $assignment->branch_id), [$assignment->assistant_user_id]));
        if ($changed !== []) {
            array_push($clashes, ...$this->clashes($assignment->branch_id, $this->scheduleIntervals($changed), $others));
        }

        return $this->message($clashes, $actor);
    }

    private function hasNewHours(AppointmentSession $session): bool
    {
        if ($session->wasRecentlyCreated || $session->wasChanged(['starts_at', 'ends_at'])) {
            return true;
        }

        return $session->wasChanged('state') && ($session->getPrevious()['state'] ?? null) === SessionState::Cancelled->value;
    }

    /** @return list<int> asisten dengan penugasan Aktif atau Perlu Konfigurasi di praktik itu */
    private function practiceAssistantIds(int $doctorId, int $branchId): array
    {
        return array_values(DoctorAssistantAssignment::query()->where('doctor_id', $doctorId)->where('branch_id', $branchId)
            ->whereIn('status', $this->countedStatuses())->pluck('assistant_user_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /** @return list<array{int, int}> */
    private function practiceIntervals(DoctorAssistantAssignment $assignment): array
    {
        return $this->upcomingHours->forPractices([[$assignment->doctor_id, $assignment->branch_id]])[PracticeUpcomingHours::key($assignment->doctor_id, $assignment->branch_id)];
    }

    /**
     * Slot baru dari jadwal-jadwal itu: yang terbit dalam simpanan yang sama (relasi `issuedSlots` diisi `GenerateSessions`), atau yang masih
     * akan terbit bila jadwalnya belum diterbitkan. Sesi lama yang sudah terbit dari pola sebelumnya tidak dihitung.
     *
     * @param  list<PracticeSchedule>  $savedSchedules  jadwal satu dokter
     * @return list<array{int, int}>
     */
    private function scheduleIntervals(array $savedSchedules): array
    {
        $intervals = [];
        $unissued = [];
        foreach ($savedSchedules as $schedule) {
            if ($schedule->relationLoaded('issuedSlots')) {
                array_push($intervals, ...$schedule->getRelation('issuedSlots')->map(fn (ScheduleSlot $slot): array => $slot->interval())->all());
            } else {
                $unissued[] = $schedule;
            }
        }
        if ($unissued === []) {
            return $intervals;
        }

        $stored = DoctorStoredSessions::forDoctor($unissued[0]->doctor_id, CarbonImmutable::now('UTC'));
        foreach (PracticeSchedule::query()->issuable()->whereKey(array_column($unissued, 'id'))->withSlotData()->get() as $schedule) {
            foreach ($stored->pendingSlots(PracticeScheduleSlots::untilHorizon($schedule)) as $slot) {
                $intervals[] = $slot->interval();
            }
        }

        return $intervals;
    }

    /**
     * Pasangan asisten dan praktik lain di cabang berbeda yang jamnya beririsan dengan `$intervals`.
     *
     * @param  list<array{int, int}>  $intervals
     * @param  list<int>  $assistantIds
     * @return list<array{assistant_id: int, assistant: string, doctor_id: int, branch_id: int, doctor: string, branch: string}>
     */
    private function clashes(int $branchId, array $intervals, array $assistantIds): array
    {
        if ($intervals === [] || $assistantIds === []) {
            return [];
        }

        $others = DoctorAssistantAssignment::query()->whereIn('assistant_user_id', $assistantIds)->whereIn('status', $this->countedStatuses())
            ->where('branch_id', '!=', $branchId)->with(['assistantUser', 'doctor', 'branch'])->get();
        if ($others->isEmpty()) {
            return [];
        }

        $practices = [];
        foreach ($others as $other) {
            $practices[PracticeUpcomingHours::key($other->doctor_id, $other->branch_id)] = [$other->doctor_id, $other->branch_id];
        }
        $hours = $this->upcomingHours->forPractices(array_values($practices));
        $occupiedByPractice = [];
        $clashes = [];
        foreach ($others as $other) {
            $key = PracticeUpcomingHours::key($other->doctor_id, $other->branch_id);
            $occupied = $occupiedByPractice[$key] ??= new OccupiedTimes($hours[$key]);
            foreach ($intervals as [$start, $end]) {
                if ($occupied->overlaps($start, $end)) {
                    $clashes[] = [
                        'assistant_id' => $other->assistant_user_id, 'assistant' => $other->assistantUser->name,
                        'doctor_id' => $other->doctor_id, 'branch_id' => $other->branch_id,
                        'doctor' => $other->doctor->display_name, 'branch' => $other->branch->name,
                    ];

                    break;
                }
            }
        }

        return $clashes;
    }

    /**
     * Satu toast: kalimat bernama bila pelaku berhak atas praktik lain itu, kalimat tersembunyi (satu per asisten, tanpa nama dokter atau
     * cabang) bila tidak, dan "Anda" bila pelaku asisten itu sendiri. Paling banyak `MAX_LISTED_SENTENCES`, urut nama.
     *
     * @param  list<array{assistant_id: int, assistant: string, doctor_id: int, branch_id: int, doctor: string, branch: string}>  $clashes
     */
    private function message(array $clashes, User $actor): ?string
    {
        if ($clashes === []) {
            return null;
        }

        $operable = $this->operablePractices(array_values(array_filter($clashes, fn (array $clash): bool => $clash['assistant_id'] !== $actor->id)), $actor);
        $sentences = [];
        foreach ($clashes as $clash) {
            $key = PracticeUpcomingHours::key($clash['doctor_id'], $clash['branch_id']);
            $details = ['doctor' => $clash['doctor'], 'branch' => $clash['branch']];
            if ($clash['assistant_id'] === $actor->id) {
                $sentences["self|{$key}"] = [$clash['assistant'], $clash['doctor'], $clash['branch'], trans('assistant-clashes.self', $details)];
            } elseif (isset($operable[$key])) {
                $sentences["named|{$clash['assistant_id']}|{$key}"] = [$clash['assistant'], $clash['doctor'], $clash['branch'], trans('assistant-clashes.named', ['assistant' => $clash['assistant']] + $details)];
            } else {
                $sentences["hidden|{$clash['assistant_id']}"] = [$clash['assistant'], '', '', trans('assistant-clashes.hidden', ['assistant' => $clash['assistant']])];
            }
        }

        $ordered = collect($sentences)->sortBy(fn (array $sentence): array => [Str::lower($sentence[0]), Str::lower($sentence[1]), Str::lower($sentence[2])])->values();
        $parts = $ordered->take(self::MAX_LISTED_SENTENCES)->map(fn (array $sentence): string => $sentence[3])->all();
        if ($ordered->count() > self::MAX_LISTED_SENTENCES) {
            $parts[] = trans('assistant-clashes.more', ['count' => $ordered->count() - self::MAX_LISTED_SENTENCES]);
        }

        return implode(' ', $parts);
    }

    /**
     * Praktik lain yang boleh dioperasikan pelaku, dengan satu query; syaratnya sama dengan `User::canOperatePractice`.
     *
     * @param  list<array{assistant_id: int, assistant: string, doctor_id: int, branch_id: int, doctor: string, branch: string}>  $clashes
     * @return array<string, true>
     */
    private function operablePractices(array $clashes, User $actor): array
    {
        if ($clashes === []) {
            return [];
        }

        $practices = DoctorBranch::query()->operableBy($actor)->where(function (Builder $query) use ($clashes): void {
            foreach ($clashes as $clash) {
                $query->orWhere(fn (Builder $pair) => $pair->where('doctor_branches.doctor_id', $clash['doctor_id'])->where('doctor_branches.branch_id', $clash['branch_id']));
            }
        })->get(['doctor_branches.doctor_id', 'doctor_branches.branch_id']);

        $keys = [];
        foreach ($practices as $practice) {
            $keys[PracticeUpcomingHours::key($practice->doctor_id, $practice->branch_id)] = true;
        }

        return $keys;
    }

    /** @return list<string> */
    private function countedStatuses(): array
    {
        return [AssignmentStatus::Active->value, AssignmentStatus::PendingConfiguration->value];
    }
}
