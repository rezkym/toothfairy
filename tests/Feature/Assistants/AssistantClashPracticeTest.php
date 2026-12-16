<?php

use App\Enums\AssignmentStatus;
use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\BranchSessionQuota;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * PK-10, D-516, D-531, D-649, D-650 (domains/03-schedule-sessions/spec.md §4 "Asisten dan sesi di dua cabang", domains/02-access-organization/
 * spec-aturan-operasional.md §4.9-4.10): terima undangan dan onboarding memberi peringatan bila praktik yang baru diikuti beririsan dengan
 * penugasan asisten di cabang lain. Sekarang Minggu 2036-11-09 07.00 WIB.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-09 00:00:00', 'UTC'));
    $this->makeDoctor = function (string $name, Branch $branch): Doctor {
        $doctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
        $doctor->update(['display_name' => $name, 'late_after_minutes' => 15]);
        DoctorBranch::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

        return $doctor;
    };
    $this->assign = fn (string $name, Doctor $doctor, Branch $branch, AssignmentStatus $status = AssignmentStatus::Active): DoctorAssistantAssignment => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'status' => $status,
        'assistant_user_id' => (User::query()->where('name', $name)->first() ?? User::factory()->withCurrentConsent()->create(['name' => $name]))->id,
        'configured_at' => $status === AssignmentStatus::Active ? now() : null,
    ]);
    $this->schedule = fn (Doctor $doctor, Branch $branch, int $day, string $start, string $end): PracticeSchedule => PracticeSchedule::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'day_of_week' => $day,
        'start_time' => "{$start}:00", 'end_time' => "{$end}:00", 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ]);
    $this->padang = Branch::factory()->withOpeningHours()->create(['name' => 'Padang Uji', 'timezone' => 'Asia/Jakarta']);
    $this->bukittinggi = Branch::factory()->withOpeningHours()->create(['name' => 'Bukittinggi Uji', 'timezone' => 'Asia/Jakarta']);
    BranchSessionQuota::factory()->create(['branch_id' => $this->bukittinggi->id, 'initial_capacity' => 7, 'max_capacity' => 10]);
    $this->sari = ($this->makeDoctor)('drg. Sari Uji', $this->padang);
    $this->budi = ($this->makeDoctor)('drg. Budi Uji', $this->bukittinggi);
    $this->rinaAtSari = ($this->assign)('Rina Uji', $this->sari, $this->padang);
    $this->rina = $this->rinaAtSari->assistantUser;
    ($this->schedule)($this->sari, $this->padang, 1, '09:00', '12:00');
    $this->code = 'ABCDEFG2';
    $this->invite = DoctorAssistantInvite::factory()->create([
        'doctor_id' => $this->budi->id, 'branch_id' => $this->bukittinggi->id, 'code_hash' => hash('sha256', $this->code),
    ]);
    $this->accept = function (User $actor): array {
        $redirect = $this->actingAs($actor)->from('/dashboard')->post(route('staff.assistant-invites.accept'), ['code' => $this->code]);
        $session = json_encode(session()->all(), JSON_THROW_ON_ERROR);

        $page = $this->get($redirect->headers->get('Location'));
        while ($page->isRedirect()) {
            $page = $this->get($page->headers->get('Location'));
        }

        return [$redirect, $page, $session];
    };
    $this->payload = fn (array $rows): array => ['late_after_minutes' => 15, 'late_tolerance_confirmed' => true, 'schedules_confirmed' => true, 'practice_schedules' => $rows];
    $this->row = fn (int $day, string $start, string $end, array $changes = []): array => array_replace([
        'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end, 'session_duration_minutes' => 60, 'default_capacity' => 5,
    ], $changes);
    $this->complete = function (User $actor, DoctorAssistantAssignment $assignment, array $rows): array {
        $redirect = $this->actingAs($actor)->post(route('staff.onboarding.complete', $assignment), ($this->payload)($rows));
        $session = json_encode(session()->all(), JSON_THROW_ON_ERROR);

        $page = $this->get($redirect->headers->get('Location'));
        while ($page->isRedirect()) {
            $page = $this->get($page->headers->get('Location'));
        }

        return [$redirect, $page, $session];
    };
    $this->expectToast = fn ($page, string $type, string $message) => $page->assertInertia(fn (Assert $inertia) => $inertia->hasFlash('toast', ['type' => $type, 'message' => $message]));
    $this->accepted = 'Undangan berhasil diterima. Silakan selesaikan konfigurasi praktik.';
    $this->completed = 'Onboarding berhasil diselesaikan.';
    $this->self = 'Anda juga bertugas untuk drg. Sari Uji di cabang Padang Uji pada jam ini.';
});

// ------------------------------------------------------------------ terima undangan

it('PK-10, D-531, D-649: asisten yang menerima undangan ke praktik yang beririsan dengan penugasannya melihat kalimat "Anda"', function () {
    ($this->schedule)($this->budi, $this->bukittinggi, 1, '10:00', '13:00');

    [$redirect, $page] = ($this->accept)($this->rina);

    $redirect->assertRedirect('/dashboard')->assertSessionHasNoErrors();
    expect(DoctorAssistantAssignment::query()->where('assistant_user_id', $this->rina->id)->where('doctor_id', $this->budi->id)->sole()->status)->toBe(AssignmentStatus::PendingConfiguration);
    ($this->expectToast)($page, 'warning', $this->accepted.' '.$this->self);
});

it('PK-10, D-650: undangan membandingkan sesi tersimpan dokter dan slot jadwalnya, tanpa peringatan bila bersambung, cabang sama, dicabut, atau Dibatalkan', function (string $case) {
    match ($case) {
        'sesi tersimpan beririsan' => AppointmentSession::factory()->create(['doctor_id' => $this->budi->id, 'branch_id' => $this->bukittinggi->id, 'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 06:00:00']),
        'bersambung' => ($this->schedule)($this->budi, $this->bukittinggi, 1, '12:00', '14:00'),
        'cabang sama' => (function () {
            $this->rinaAtSari->update(['branch_id' => $this->bukittinggi->id]);
            DoctorBranch::factory()->create(['doctor_id' => $this->sari->id, 'branch_id' => $this->bukittinggi->id]);
            ($this->schedule)($this->budi, $this->bukittinggi, 1, '10:00', '13:00');
        })(),
        'penugasan dicabut' => (function () {
            $this->rinaAtSari->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()]);
            ($this->schedule)($this->budi, $this->bukittinggi, 1, '10:00', '13:00');
        })(),
        'sesi Dibatalkan' => AppointmentSession::factory()->create(['doctor_id' => $this->budi->id, 'branch_id' => $this->bukittinggi->id, 'starts_at' => '2036-11-10 03:00:00', 'ends_at' => '2036-11-10 06:00:00', 'state' => SessionState::Cancelled]),
    };

    [, $page] = ($this->accept)($this->rina);

    $warned = $case === 'sesi tersimpan beririsan';
    ($this->expectToast)($page, $warned ? 'warning' : 'success', $this->accepted.($warned ? ' '.$this->self : ''));
})->with(['sesi tersimpan beririsan', 'bersambung', 'cabang sama', 'penugasan dicabut', 'sesi Dibatalkan']);

it('PK-10: undangan yang ditolak tidak memberi toast peringatan', function () {
    ($this->schedule)($this->budi, $this->bukittinggi, 1, '10:00', '13:00');
    $this->invite->update(['expires_at' => now()]);

    [, $page, $session] = ($this->accept)($this->rina);

    expect($session)->toContain('Kode undangan tidak dapat digunakan');
    $page->assertInertia(fn (Assert $inertia) => $inertia->missingFlash('toast'));
});

// ------------------------------------------------------------------ onboarding

it('PK-10, D-531, D-649: onboarding yang membuat jam beririsan dengan penugasan lain pelaku memberi kalimat "Anda" dan data tersimpan', function () {
    $assignment = ($this->assign)('Rina Uji', $this->budi, $this->bukittinggi, AssignmentStatus::PendingConfiguration);

    [$redirect, $page] = ($this->complete)($this->rina, $assignment, [($this->row)(1, '10:00', '13:00')]);

    $redirect->assertRedirect(route('dashboard'));
    expect($assignment->refresh()->status)->toBe(AssignmentStatus::Active)->and(PracticeSchedule::query()->where('doctor_id', $this->budi->id)->count())->toBe(1);
    ($this->expectToast)($page, 'warning', $this->completed.' '.$this->self);
});

it('PK-10, D-650: onboarding tanpa irisan atau dengan jam bersambung memberi toast sukses biasa', function (string $start, string $end) {
    $assignment = ($this->assign)('Rina Uji', $this->budi, $this->bukittinggi, AssignmentStatus::PendingConfiguration);

    [, $page] = ($this->complete)($this->rina, $assignment, [($this->row)(1, $start, $end)]);

    ($this->expectToast)($page, 'success', $this->completed);
})->with([['12:00', '14:00'], ['06:00', '09:00']]);

it('PK-10, D-650: onboarding membandingkan seluruh jam praktik untuk pelaku, termasuk jadwal lama yang tidak diubah', function () {
    ($this->schedule)($this->budi, $this->bukittinggi, 1, '10:00', '13:00');
    $assignment = ($this->assign)('Rina Uji', $this->budi, $this->bukittinggi, AssignmentStatus::PendingConfiguration);
    $existing = PracticeSchedule::query()->where('doctor_id', $this->budi->id)->sole();

    [, $page] = ($this->complete)($this->rina, $assignment, [($this->row)(1, '10:00', '13:00', ['id' => $existing->id])]);

    ($this->expectToast)($page, 'warning', $this->completed.' '.$this->self);
});

it('PK-10, D-649, D-650: asisten lain di praktik itu diperingatkan bernama hanya bila baris yang disimpan baru atau berubah, tanpa nama dokter atau cabang', function (bool $changed) {
    $this->rinaAtSari->delete(); // Rina tidak bertugas di Padang: ia tidak berhak atas praktik Sari di sana dan tidak ikut bentrok.
    ($this->assign)('Dina Uji', $this->sari, $this->padang);
    ($this->assign)('Dina Uji', $this->budi, $this->bukittinggi);
    ($this->schedule)($this->sari, $this->padang, 2, '09:00', '12:00');
    $existing = ($this->schedule)($this->budi, $this->bukittinggi, 1, '10:00', '13:00');
    $assignment = ($this->assign)('Rina Uji', $this->budi, $this->bukittinggi, AssignmentStatus::PendingConfiguration);
    $rows = [($this->row)(1, '10:00', '13:00', ['id' => $existing->id])];
    if ($changed) {
        $rows[] = ($this->row)(2, '10:00', '11:00');
    }

    [$redirect, $page, $session] = ($this->complete)($this->rina, $assignment, $rows);

    $redirect->assertRedirect(route('dashboard'));
    ($this->expectToast)($page, $changed ? 'warning' : 'success', $this->completed.($changed ? ' Asisten Dina Uji juga bertugas di cabang lain pada jam ini.' : ''));
    foreach ([$redirect->getContent(), $session, $page->getContent()] as $content) {
        expect($content)->not->toContain('Sari')->not->toContain('Padang');
    }
})->with([false, true]);

it('PK-10, D-649: pelaku dan asisten lain sekaligus menjadi dua kalimat dalam satu toast, urut nama; pelaku berhak atas praktik Sari sehingga kalimat asisten lain bernama lengkap', function () {
    ($this->assign)('Ani Uji', $this->sari, $this->padang);
    ($this->assign)('Ani Uji', $this->budi, $this->bukittinggi);
    $assignment = ($this->assign)('Rina Uji', $this->budi, $this->bukittinggi, AssignmentStatus::PendingConfiguration);

    [, $page] = ($this->complete)($this->rina, $assignment, [($this->row)(1, '10:00', '13:00')]);

    ($this->expectToast)($page, 'warning', $this->completed.' Asisten Ani Uji juga bertugas untuk drg. Sari Uji di cabang Padang Uji pada jam ini. '.$this->self);
});
