<?php

use App\Enums\FollowUpStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

// Props tab Kontrol petugas [D-189, MT-T6.8-02, MED-07, D-188]: `follow_ups` (+ `can_update_follow_ups`) di staff/visits/show dan staff/patients/show.
const STAFF_FOLLOW_UP_KEYS = ['id', 'due_on', 'note', 'status', 'status_label', 'can_update', 'version'];

beforeEach(function () {
    $this->withoutVite();
    $this->slot = 0;
    $this->travelTo(now('UTC')->setDate(2026, 11, 12)->setTime(10, 0));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Pemilik']);
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->patient = Patient::factory()->create();
    $this->makeVisit = function (?User $doctorUser = null, ?Branch $branch = null, ?Patient $patient = null): Visit {
        $doctor = ($doctorUser ?? $this->owner)->doctor()->sole();
        $branch ??= $this->branch;
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => now('UTC')->addDays(++$this->slot), 'ends_at' => now('UTC')->addDays($this->slot)->addMinutes(30)]);

        return Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($patient ?? $this->patient))->create();
    };
    $this->visit = ($this->makeVisit)();
    $this->followUp = fn (Visit $visit, array $attributes = []): FollowUp => FollowUp::factory()->create([
        'visit_id' => $visit->id, 'created_by_user_id' => $this->owner->id, ...$attributes,
    ]);
    $this->item = fn (FollowUp $followUp, bool $canUpdate) => [
        'id' => $followUp->id, 'due_on' => $followUp->due_on?->toDateString(), 'note' => $followUp->note,
        'status' => $followUp->status->value, 'status_label' => $followUp->status->label(), 'can_update' => $canUpdate,
        'version' => (int) DB::table('follow_ups')->where('id', $followUp->id)->value('version'),
    ];
    $this->visitUrl = fn (?Visit $visit = null): string => '/staff/visits/'.($visit ?? $this->visit)->id;
    $this->patientUrl = fn (): string => route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'follow-ups']);
});

it('MED-07, D-189: visits/show mengirim follow_ups kunjungan itu (id turun) dengan bentuk tepat, can_update hanya Terjadwal, dan can_update_follow_ups', function () {
    $first = ($this->followUp)($this->visit, ['due_on' => '2026-11-20', 'note' => 'Kontrol tambalan']);
    $done = ($this->followUp)($this->visit, ['due_on' => '2026-11-01', 'status' => FollowUpStatus::Completed]);
    $cancelled = ($this->followUp)($this->visit, ['due_on' => null, 'note' => 'Batal', 'status' => FollowUpStatus::Cancelled]);
    ($this->followUp)(($this->makeVisit)(), ['note' => 'Kunjungan Lain']);

    $props = $this->actingAs($this->owner)->get(($this->visitUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/visits/show', false)
            ->where('follow_ups', [($this->item)($cancelled, false), ($this->item)($done, false), ($this->item)($first, true)])
            ->where('can_update_follow_ups', true))->assertDontSee('Kunjungan Lain')->inertiaProps();
    expect(array_keys($props['follow_ups'][0]))->toBe(STAFF_FOLLOW_UP_KEYS);
});

it('PK-40: baris tindak lanjut membawa versi simpanannya di kedua halaman', function () {
    $followUp = ($this->followUp)($this->visit, ['note' => 'Sudah diubah dua kali']);
    DB::table('follow_ups')->where('id', $followUp->id)->update(['version' => 3]);

    $this->actingAs($this->owner)->get(($this->visitUrl)())->assertInertia(fn (Assert $page) => $page->where('follow_ups.0.version', 3));
    $this->get(($this->patientUrl)())->assertInertia(fn (Assert $page) => $page->where('follow_ups.data.0.version', 3));
});

it('MED-07, D-189: visits/show tanpa tindak lanjut mengirim follow_ups kosong', function () {
    $this->actingAs($this->owner)->get(($this->visitUrl)())
        ->assertInertia(fn (Assert $page) => $page->where('follow_ups', [])->where('can_update_follow_ups', true));
});

it('D-188, D-189: asisten dalam scope melihat tab hanya-baca (semua can_update false); dokter lain 404; Superadmin membaca tanpa hak ubah', function () {
    $followUp = ($this->followUp)($this->visit, ['due_on' => '2026-11-20']);
    $this->actingAs($this->assistant)->get(($this->visitUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('follow_ups', [($this->item)($followUp, false)])->where('can_update_follow_ups', false));

    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($otherDoctor)->get(($this->visitUrl)())->assertNotFound();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($superadmin)->get(($this->visitUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('follow_ups', [($this->item)($followUp, false)])->where('can_update_follow_ups', false));
});

it('D-188, D-189: dokter pemilik tanpa medical-records.edit melihat tab tetapi tanpa hak ubah', function () {
    $followUp = ($this->followUp)($this->visit, ['due_on' => '2026-11-20']);
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');

    $this->actingAs($this->owner)->get(($this->visitUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('follow_ups', [($this->item)($followUp, false)])->where('can_update_follow_ups', false));
});

it('MED-07, D-189: patients/show mengirim follow_ups lintas kunjungan dalam scope dengan info kunjungan, id turun', function () {
    $secondVisit = ($this->makeVisit)();
    $a = ($this->followUp)($this->visit, ['due_on' => '2026-11-20', 'note' => 'Pertama']);
    $b = ($this->followUp)($secondVisit, ['due_on' => '2026-10-01', 'status' => FollowUpStatus::Completed]);
    $extra = fn (FollowUp $followUp, Visit $visit, bool $canUpdate) => [
        ...($this->item)($followUp, $canUpdate),
        'visit_id' => $visit->id, 'visit_started_at' => $visit->started_at->toISOString(), 'doctor_name' => 'drg. Rina',
    ];

    $props = $this->actingAs($this->owner)->get(($this->patientUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/patients/show')
            ->where('follow_ups.data', [$extra($b, $secondVisit, false), $extra($a, $this->visit, true)]))->inertiaProps();
    expect(array_keys($props['follow_ups']['data'][0]))->toBe([...STAFF_FOLLOW_UP_KEYS, 'visit_id', 'visit_started_at', 'doctor_name']);
});

it('D-189, domains/06-clinical-records/backend.md §4: patients/show tidak memuat tindak lanjut dokter lain atau pasien lain (lintas dokter ditunda MT-T6.9-01)', function () {
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    ($this->followUp)(($this->makeVisit)($otherDoctor, Branch::factory()->create()), ['note' => 'Milik Dokter Lain']);
    ($this->followUp)(($this->makeVisit)(patient: Patient::factory()->create()), ['note' => 'Pasien Lain']);
    $own = ($this->followUp)($this->visit, ['note' => 'Milik Saya']);

    $this->actingAs($this->owner)->get(($this->patientUrl)())
        ->assertInertia(fn (Assert $page) => $page->has('follow_ups.data', 1)->where('follow_ups.data.0.id', $own->id))
        ->assertDontSee('Milik Dokter Lain')->assertDontSee('Pasien Lain');
});

it('D-189: patients/show untuk asisten hanya scope praktik aktif dan hanya-baca, Superadmin membaca tanpa hak ubah; tanpa medical-records.view follow_ups kosong', function () {
    $own = ($this->followUp)($this->visit, ['due_on' => '2026-11-20', 'note' => 'Dalam Scope']);
    $this->actingAs($this->assistant)->get(($this->patientUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('follow_ups.data', 1)->where('follow_ups.data.0.id', $own->id)->where('follow_ups.data.0.can_update', false));

    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($superadmin)->get(($this->patientUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('follow_ups.data', 1)->where('follow_ups.data.0.id', $own->id)->where('follow_ups.data.0.can_update', false));

    Role::findByName('assistant')->revokePermissionTo('medical-records.view');
    $this->actingAs($this->assistant)->get(($this->patientUrl)())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('follow_ups', null))->assertDontSee('Dalam Scope');
});

it('D-189, DL-32: halaman staf tidak membocorkan ID pembuat/pasien/dokter pada baris tindak lanjut atau catatan internal ke tab Kontrol', function () {
    ($this->followUp)($this->visit, ['note' => 'Saran kontrol']);
    MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'internal_note' => 'Rahasia internal']);

    $visitRow = $this->actingAs($this->owner)->get(($this->visitUrl)())->inertiaProps()['follow_ups'][0];
    $patientRow = $this->actingAs($this->owner)->get(($this->patientUrl)())->inertiaProps()['follow_ups']['data'][0];
    expect(array_keys($visitRow))->toBe(STAFF_FOLLOW_UP_KEYS)->and(array_keys($patientRow))->toBe([...STAFF_FOLLOW_UP_KEYS, 'visit_id', 'visit_started_at', 'doctor_name'])
        ->and($patientRow)->not->toHaveKeys(['patient_id', 'doctor_id', 'created_by_user_id']);
    $this->actingAs($this->owner)->get(($this->patientUrl)())->assertDontSee('Rahasia internal');
});

it('D-189: jumlah query tidak bertambah menurut jumlah tindak lanjut (tanpa N+1) di kedua halaman', function () {
    $count = function (string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get($url)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    ($this->followUp)($this->visit, ['note' => 'Satu']);
    $count(($this->visitUrl)()); // pemanasan: cache role/permission pada request pertama
    $baseline = [$count(($this->visitUrl)()), $count(($this->patientUrl)())];
    foreach (range(1, 3) as $i) {
        ($this->followUp)(($this->makeVisit)(), ['note' => 'Tambahan '.$i]);
        ($this->followUp)($this->visit, ['note' => 'Sekunder '.$i]);
    }

    expect([$count(($this->visitUrl)()), $count(($this->patientUrl)())])->toBe($baseline);
});
