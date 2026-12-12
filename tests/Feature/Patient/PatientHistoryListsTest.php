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
use App\Support\ListPagination;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * D-255, jawaban orchestrator Q5/Q6/Q8: `patient/visits/index` dan `patient/follow-ups/index` berpaginasi di server dan bisa
 * dicari lewat `?q=&page=` (+ `?patient=` di Riwayat). Kolom cari = kolom yang tampil: nama anggota keluarga, dokter, cabang;
 * Saran kontrol dan isi klinis tidak dicari. Urutan lama tetap (D-189, D-191 a), kini deterministik di SQL.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->slot = 0;
    $this->owner = User::factory()->withCurrentConsent()->patientWithSelfProfile()->create(['name' => 'Budi Pemilik']);
    $this->self = Patient::query()->where('account_user_id', $this->owner->id)->sole();
    $this->self->update(['name' => 'Budi Pemilik']);
    $this->child = Patient::factory()->create(['account_user_id' => $this->owner->id, 'name' => 'Anak Pertama']);
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visitFor = function (Patient $patient, ?Branch $branch = null): Visit {
        $branch ??= $this->branch;
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id]);
        $start = Carbon::parse('2036-02-01 01:00:00', 'UTC')->addDays(++$this->slot);
        $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $branch->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30)]);

        return Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($patient))->create(['started_at' => $start]);
    };
    $this->followUp = fn (Patient $patient, array $attributes = [], ?Branch $branch = null): FollowUp => FollowUp::factory()->create([
        'visit_id' => ($this->visitFor)($patient, $branch)->id, 'created_by_user_id' => $this->doctorUser->id, ...$attributes,
    ]);
    $this->get = fn (string $url) => $this->actingAs($this->owner)->get($url)->assertOk();
});

it('D-255, D-286, Q5: riwayat kunjungan berpaginasi 10 per halaman terbaru dulu; tautan membawa kata cari dan anggota', function () {
    foreach (range(1, ListPagination::PER_PAGE + 2) as $unused) {
        ($this->visitFor)($this->child);
    }

    $first = ($this->get)('/visits');
    $ids = array_column($first->inertiaProps('visits.data'), 'id');

    expect($ids)->toHaveCount(ListPagination::PER_PAGE)
        ->and($first->inertiaProps('visits.meta'))->toMatchArray(['total' => ListPagination::PER_PAGE + 2, 'last_page' => 2, 'from' => 1, 'to' => ListPagination::PER_PAGE])
        ->and($first->inertiaProps('visits.links.next'))->toContain('page=2')
        ->and($first->inertiaProps('filters'))->toBe(['patient' => null, 'q' => null]);

    $second = ($this->get)('/visits?page=2&patient='.$this->child->id.'&q=Anak');
    expect($second->inertiaProps('visits.data'))->toHaveCount(2)
        ->and($second->inertiaProps('visits.links.prev'))->toContain('patient='.$this->child->id)->toContain('q=Anak')
        ->and($second->inertiaProps('filters'))->toBe(['patient' => $this->child->id, 'q' => 'Anak'])
        ->and(array_merge($ids, array_column($second->inertiaProps('visits.data'), 'id')))->toBe(Visit::query()->orderByDesc('started_at')->orderByDesc('id')->pluck('id')->all());
});

it('D-255, Q6: cari riwayat lewat nama anggota, dokter, atau cabang; isi klinis tidak dicari; wildcard dianggap teks', function () {
    $a = ($this->visitFor)($this->self);
    $b = ($this->visitFor)($this->child, Branch::factory()->create(['name' => 'Cabang Kenanga']));
    MedicalRecord::factory()->create(['visit_id' => $a->id, 'complaint' => 'Nyeri geraham rahasia', 'diagnosis' => 'Pulpitis rahasia']);
    $ids = fn (string $q): array => array_column(($this->get)('/visits?q='.urlencode($q))->inertiaProps('visits.data'), 'id');

    expect($ids('Anak Pertama'))->toBe([$b->id])->and($ids('Budi Pemilik'))->toBe([$a->id])
        ->and($ids('drg. Rina'))->toBe([$b->id, $a->id])->and($ids('Kenanga'))->toBe([$b->id])
        ->and($ids('Nyeri geraham'))->toBe([])->and($ids('Pulpitis'))->toBe([])->and($ids('An%'))->toBe([]);
});

it('D-255: kata cari kurang dari 2 huruf atau lebih dari 150 ditolak di Riwayat dan Jadwal kontrol', function (string $url) {
    $this->actingAs($this->owner)->get($url.'?q=A')->assertSessionHasErrors(['q' => 'Ketik minimal 2 huruf.']);
    $this->actingAs($this->owner)->get($url.'?q='.str_repeat('a', 151))->assertSessionHasErrors('q');
})->with(['/visits', '/follow-ups']);

it('D-191 a: anggota di luar akun tetap 404 walau ada kata cari', function () {
    $other = Patient::factory()->create();
    $this->actingAs($this->owner)->get('/visits?q=Anak&patient='.$other->id)->assertNotFound();
});

it('D-255, D-286, Q8: jadwal kontrol berpaginasi dengan urutan D-189 (Terjadwal bertanggal naik, tanpa tanggal, lalu selesai/batal id turun) lintas halaman', function () {
    $closedOld = ($this->followUp)($this->self, ['status' => FollowUpStatus::Completed]);
    $undated = ($this->followUp)($this->child);
    $later = ($this->followUp)($this->self, ['due_on' => '2036-03-20']);
    $sooner = ($this->followUp)($this->child, ['due_on' => '2036-03-01']);
    $cancelled = ($this->followUp)($this->self, ['status' => FollowUpStatus::Cancelled]);
    foreach (range(1, ListPagination::PER_PAGE) as $number) {
        ($this->followUp)($this->self, ['status' => FollowUpStatus::Completed]);
    }

    $first = ($this->get)('/follow-ups');
    $second = ($this->get)('/follow-ups?page=2');
    $all = array_merge(array_column($first->inertiaProps('followUps.data'), 'id'), array_column($second->inertiaProps('followUps.data'), 'id'));

    $closedIds = FollowUp::query()->where('status', '!=', FollowUpStatus::Scheduled)->orderByDesc('id')->pluck('id')->all();

    expect($first->inertiaProps('followUps.meta'))->toMatchArray(['total' => ListPagination::PER_PAGE + 5, 'last_page' => 2])
        ->and($first->inertiaProps('followUps.links.next'))->toContain('page=2')
        ->and($all)->toBe([$sooner->id, $later->id, $undated->id, ...$closedIds])
        ->and($closedIds)->toContain($cancelled->id)->toContain($closedOld->id);
});

it('D-255, Q6: cari jadwal kontrol lewat nama anggota, dokter, atau cabang; Saran kontrol tidak dicari', function () {
    $mine = ($this->followUp)($this->self, ['note' => 'Kontrol karang gigi rahasia']);
    $theirs = ($this->followUp)($this->child, [], Branch::factory()->create(['name' => 'Cabang Kenanga']));
    $ids = fn (string $q): array => array_column(($this->get)('/follow-ups?q='.urlencode($q))->inertiaProps('followUps.data'), 'id');

    expect($ids('Anak Pertama'))->toBe([$theirs->id])->and($ids('Budi Pemilik'))->toBe([$mine->id])
        ->and($ids('Kenanga'))->toBe([$theirs->id])->and($ids('drg. Rina'))->toHaveCount(2)
        ->and($ids('karang gigi'))->toBe([]);
    expect(($this->get)('/follow-ups?q=Kenanga')->inertiaProps('filters'))->toBe(['q' => 'Kenanga']);
});

it('D-255, 05-code-style.md §7.3: query tidak tumbuh seiring jumlah baris di Riwayat dan Jadwal kontrol (preventLazyLoading aktif)', function (string $url) {
    $seed = function (int $count) {
        foreach (range(1, $count) as $number) {
            ($this->followUp)($number % 2 === 0 ? $this->self : $this->child, ['due_on' => '2036-04-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT)], Branch::factory()->create());
        }
    };
    $countQueries = function () use ($url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->get)($url);

        return count(DB::getQueryLog());
    };

    $seed(2);
    ($this->get)($url); // pemanasan: cache izin/role
    $few = $countQueries();
    $seed(15);

    expect($countQueries())->toBe($few);
})->with(['/visits', '/follow-ups']);
