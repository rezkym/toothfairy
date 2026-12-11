<?php

use App\Enums\FollowUpStatus;
use App\Http\Resources\NotificationResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\FollowUpScheduled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// Data kontrol untuk pasien [D-189, MT-T6.8-02, MED-07]: `patient/follow-ups/index`, kartu "Kontrol berikutnya" di Beranda, url notifikasi.
const PATIENT_FOLLOW_UP_KEYS = ['id', 'patient_name', 'doctor_name', 'branch_name', 'branch_timezone', 'due_on', 'note', 'status', 'status_label'];

beforeEach(function () {
    $this->withoutVite();
    $this->slot = 0;
    // 12 Nov 2026 10:00 UTC = 12 Nov 17:00 WIB (cabang Asia/Jakarta): hari ini lokal cabang = 2026-11-12.
    $this->travelTo(now('UTC')->setDate(2026, 11, 12)->setTime(10, 0));
    $this->owner = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create(['name' => 'Budi Pemilik']);
    $this->self = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->child = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Pertama']);
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visitFor = function (Patient $patient): Visit {
        $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => now('UTC')->addDays(++$this->slot), 'ends_at' => now('UTC')->addDays($this->slot)->addMinutes(30)]);

        return Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($patient))->create();
    };
    $this->followUp = fn (Patient $patient, array $attributes = []): FollowUp => FollowUp::factory()->create([
        'visit_id' => ($this->visitFor)($patient)->id, 'created_by_user_id' => $this->doctorUser->id, ...$attributes,
    ]);
    $this->rows = fn (): array => $this->actingAs($this->owner)->get('/follow-ups')->assertOk()->inertiaProps()['followUps']['data'];
});

it('MED-07, D-189: pemilik akun membuka /follow-ups dan menerima patient/follow-ups/index dengan satu prop followUps', function () {
    $this->actingAs($this->owner)->get('/follow-ups')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('patient/follow-ups/index', false)->where('followUps.data', []));
    expect(route('patient.follow-ups.index', absolute: false))->toBe('/follow-ups');
});

it('D-189, ACCESS: tamu dialihkan ke login; staf, dokter, asisten, dan Superadmin 403', function () {
    $this->get('/follow-ups')->assertRedirect('/login');
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    foreach ([$this->doctorUser, $assistant, $superadmin] as $user) {
        $this->actingAs($user)->get('/follow-ups')->assertForbidden();
    }
});

it('D-189, domains/06-clinical-records/spec.md §6: semua status tampil untuk seluruh anggota keluarga; Terjadwal dulu (tanggal naik, tanpa tanggal terakhir) lalu Selesai/Dibatalkan id turun', function () {
    $late = ($this->followUp)($this->self, ['due_on' => '2026-11-30', 'note' => 'Akhir bulan']);
    $soon = ($this->followUp)($this->child, ['due_on' => '2026-11-20', 'note' => 'Cek tambalan']);
    $noDate = ($this->followUp)($this->self, ['due_on' => null, 'note' => 'Saran saja']);
    $done = ($this->followUp)($this->self, ['due_on' => '2026-10-01', 'status' => FollowUpStatus::Completed]);
    $cancelled = ($this->followUp)($this->child, ['due_on' => '2026-10-15', 'status' => FollowUpStatus::Cancelled]);

    $rows = ($this->rows)();
    expect(array_column($rows, 'id'))->toBe([$soon->id, $late->id, $noDate->id, $cancelled->id, $done->id])
        ->and($rows[0])->toBe([
            'id' => $soon->id, 'patient_name' => 'Anak Pertama', 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama',
            'branch_timezone' => 'Asia/Jakarta', 'due_on' => '2026-11-20', 'note' => 'Cek tambalan', 'status' => 'scheduled', 'status_label' => 'Terjadwal',
        ])
        ->and($rows[2]['due_on'])->toBeNull()
        ->and([$rows[3]['status_label'], $rows[4]['status_label']])->toBe(['Dibatalkan', 'Selesai']);
});

it('D-189, DL-32: Resource whitelist; tanpa ID pasien/dokter/akun/kunjungan, catatan medis, atau catatan internal', function () {
    $followUp = ($this->followUp)($this->self, ['due_on' => '2026-11-20', 'note' => 'Saran kontrol']);
    MedicalRecord::factory()->create(['visit_id' => $followUp->visit_id, 'recommendation' => 'Rekomendasi tersembunyi', 'internal_note' => 'Rahasia internal']);

    $response = $this->actingAs($this->owner)->get('/follow-ups')->assertOk();
    expect(array_keys($response->inertiaProps()['followUps']['data'][0]))->toBe(PATIENT_FOLLOW_UP_KEYS);
    $response->assertDontSee('Rahasia internal')->assertDontSee('Rekomendasi tersembunyi')
        ->assertDontSee('internal_note', false)->assertDontSee('visit_id', false)->assertDontSee('patient_id', false)
        ->assertDontSee('doctor_id', false)->assertDontSee('created_by', false);
});

it('D-189, 04-security-privacy.md §Otorisasi berlapis: pasien hanya melihat tindak lanjut pasien dalam akunnya', function () {
    $other = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create();
    $foreign = ($this->followUp)(Patient::query()->where('account_user_id', $other->id)->sole(), ['note' => 'Milik Akun Lain']);
    $mine = ($this->followUp)($this->self, ['note' => 'Milik Saya']);

    expect(array_column(($this->rows)(), 'id'))->toBe([$mine->id]);
    $this->actingAs($other)->get('/follow-ups')->assertInertia(fn (Assert $page) => $page->has('followUps.data', 1)->where('followUps.data.0.id', $foreign->id))
        ->assertDontSee('Milik Saya');
});

it('D-189: jumlah query /follow-ups tidak bertambah menurut jumlah tindak lanjut (tanpa N+1)', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get('/follow-ups')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    ($this->followUp)($this->self, ['note' => 'Satu']);
    $count(); // pemanasan: cache role/permission pada request pertama
    $baseline = $count();
    foreach (range(1, 4) as $i) {
        ($this->followUp)($i % 2 === 0 ? $this->child : $this->self, ['note' => 'Tambahan '.$i]);
    }

    expect($count())->toBe($baseline);
});

it('D-189, domains/06-clinical-records/spec.md §6: Beranda mengirim nextFollowUp = Terjadwal bertanggal terdekat (hari ini menurut zona cabang) lintas anggota keluarga, selain itu null', function () {
    $dashboard = fn () => $this->actingAs($this->owner)->get('/dashboard')->assertOk()->inertiaProps();
    expect($dashboard()['nextFollowUp'])->toBeNull();

    ($this->followUp)($this->self, ['due_on' => '2026-11-11', 'note' => 'Sudah lewat']);
    ($this->followUp)($this->self, ['due_on' => null, 'note' => 'Tanpa tanggal']);
    ($this->followUp)($this->self, ['due_on' => '2026-11-13', 'status' => FollowUpStatus::Completed]);
    ($this->followUp)($this->self, ['due_on' => '2026-11-14', 'status' => FollowUpStatus::Cancelled]);
    ($this->followUp)(Patient::query()->where('account_user_id', User::factory()->withCurrentConsent()->patientWithSelfProfile()->create()->id)->sole(), ['due_on' => '2026-11-12']);
    expect($dashboard()['nextFollowUp'])->toBeNull();

    ($this->followUp)($this->self, ['due_on' => '2026-11-25']);
    $nearest = ($this->followUp)($this->child, ['due_on' => '2026-11-12', 'note' => 'Hari ini']);
    $next = $dashboard()['nextFollowUp'];
    expect($next['id'])->toBe($nearest->id)->and(array_keys($next))->toBe(PATIENT_FOLLOW_UP_KEYS)
        ->and($next['patient_name'])->toBe('Anak Pertama')->and($next['due_on'])->toBe('2026-11-12');
});

it('D-189, D-188: tanggal kontrol hari kemarin menurut zona cabang bukan "berikutnya" walau di UTC masih hari yang sama', function () {
    ($this->followUp)($this->self, ['due_on' => '2026-11-12']);
    // 12 Nov 18:00 UTC = 13 Nov 01:00 WIB → hari ini cabang = 13 Nov.
    $this->travelTo(now('UTC')->setDate(2026, 11, 12)->setTime(18, 0));

    $this->actingAs($this->owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('nextFollowUp', null)->has('upcomingAppointments')->etc());
});

it('D-189, D-173: notifikasi FollowUpScheduled mengarah ke /follow-ups untuk pasien pemilik akun dan null untuk non-pasien', function () {
    $followUp = ($this->followUp)($this->self, ['due_on' => '2026-11-20']);
    $this->owner->notify(new FollowUpScheduled($followUp->load('patient'), true));
    $notification = $this->owner->notifications()->sole();
    $resolve = function (User $user) use ($notification): array {
        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $user);

        return (new NotificationResource($notification))->resolve($request);
    };

    expect($resolve($this->owner)['url'])->toBe('/follow-ups')->and($resolve($this->doctorUser)['url'])->toBeNull();
});
