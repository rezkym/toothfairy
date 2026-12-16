<?php

use App\Enums\BranchTimezone;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

// PK-26, D-341, D-384, D-497: "hari ini" menurut zona cabang sesi, untuk ketiga zona (WIB, WITA, WIT). Daftar zona yang dicocokkan scope
// diambil dari `BranchTimezone` (satu sumber), bukan dari tabel cabang. Perilaku ini sudah ada sebelum PK-26 (rujukan:
// project_doc/domains/04-booking/spec.md §4.13 dan project_doc/domains/05-queue/spec.md §Hari sesi dan sesi Dibatalkan).
// Waktu beku 2036-11-10 23:30 UTC: tanggal UTC Senin 10 November, tetapi tanggal lokal Selasa 11 November di ketiga zona
// (WIB 06.30, WITA 07.30, WIT 08.30).
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 23:30:00', 'UTC'));
    $this->sessions = [];
    foreach (BranchTimezone::cases() as $zone) {
        $branch = Branch::factory()->create(['timezone' => $zone->value]);
        $startOfTodayUtc = CarbonImmutable::parse('2036-11-11 00:00:00', $zone->value)->utc();
        // Hari ini lokal: Selasa 09.00 lokal.
        $this->sessions[$zone->value] = [
            'today' => AppointmentSession::factory()->create(['branch_id' => $branch->id, 'starts_at' => $startOfTodayUtc->addHours(9), 'ends_at' => $startOfTodayUtc->addHours(10)]),
            // Senin 20.00 lokal: menurut tanggal UTC masih hari ini, menurut zona cabang sudah kemarin.
            'yesterday' => AppointmentSession::factory()->create(['branch_id' => $branch->id, 'starts_at' => $startOfTodayUtc->subHours(4), 'ends_at' => $startOfTodayUtc->subHours(3)]),
            'tomorrow' => AppointmentSession::factory()->create(['branch_id' => $branch->id, 'starts_at' => $startOfTodayUtc->addHours(33), 'ends_at' => $startOfTodayUtc->addHours(34)]),
        ];
    }
});

it('PK-26, D-341, D-384, D-497: startingFromToday dan startingToday memakai awal hari lokal tiap zona cabang (WIB, WITA, WIT)', function () {
    $ids = fn (string $key) => collect($this->sessions)->map(fn (array $set) => $set[$key]->id)->sort()->values()->all();
    $all = collect($this->sessions)->flatten()->map->id->all();

    expect(AppointmentSession::query()->whereKey($all)->startingToday()->pluck('id')->sort()->values()->all())->toBe($ids('today'))
        ->and(AppointmentSession::query()->whereKey($all)->startingFromToday()->pluck('id')->sort()->values()->all())
        ->toBe(collect($ids('today'))->merge($ids('tomorrow'))->sort()->values()->all());
});

it('PK-26, D-497: Pengingat dashboard menghitung pendaftaran menunggu pada sesi hari ini di ketiga zona dan tidak pada kemarin atau besok', function () {
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    foreach ($this->sessions as $set) {
        foreach ($set as $kind => $session) {
            DoctorBranch::factory()->create(['doctor_id' => $session->doctor_id, 'branch_id' => $session->branch_id]);
            Appointment::factory()->pendingApproval()->for($session, 'session')->create();
        }
    }

    $this->actingAs($admin)->get('/staff/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('pendingApprovalsReminderCount', 3));
});
