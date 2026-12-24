<?php

use App\Enums\AppointmentStatus;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

/**
 * D-255, jawaban orchestrator Q4–Q6: tab Kunjungan, Kontrol, dan Lampiran di `staff/patients/show` berpaginasi di server
 * dan bisa dicari. Parameter satu halaman satu tab: `?tab=&q=&page=`; hanya tab aktif yang memuat daftar (lainnya `null`).
 * Kolom cari = kolom yang tampil dan bukan isi klinis: kunjungan (dokter, cabang), kontrol (dokter), lampiran (nama berkas, dokter).
 */
beforeEach(function () {
    $this->withoutVite();
    Storage::fake('medical');
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina Pertama']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Melati']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->patient = Patient::factory()->create();
    $this->slot = 0;
    $this->makeVisit = function (?User $doctorUser = null, ?Branch $branch = null): Visit {
        $doctor = ($doctorUser ?? $this->owner)->doctor()->sole();
        $branch ??= $this->branch;
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);
        $start = Carbon::parse('2036-02-01 01:00:00', 'UTC')->addHours(++$this->slot);
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30)]);

        return Visit::factory()->for(Appointment::factory()->for($session, 'session')->for($this->patient))->create(['started_at' => $start]);
    };
    $this->makeFile = function (Visit $visit, string $name): Media {
        return $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName($name)->usingFileName(Str::random(40).'.pdf')
            ->withCustomProperties(['uploaded_by_user_id' => $this->owner->id, 'visible_to_patient' => false])
            ->toMediaCollection('medical_files');
    };
    $this->open = fn (array $query = []) => $this->actingAs($this->owner)->get(route('staff.patients.show', ['patient' => $this->patient, ...$query]))->assertOk();
    $this->otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $this->otherDoctor->doctor()->sole()->update(['display_name' => 'drg. Budi Kedua']);
});

it('D-255, D-286, Q5: tab Kunjungan berpaginasi 10 per halaman terbaru dulu; tab lain tidak dimuat; tautan membawa tab dan kata kunci', function () {
    foreach (range(1, ListPagination::PER_PAGE + 2) as $unused) {
        ($this->makeVisit)();
    }

    $first = ($this->open)(['tab' => 'visits']);
    $ids = array_column($first->inertiaProps('visits.data'), 'id');

    expect($ids)->toHaveCount(ListPagination::PER_PAGE)
        ->and($first->inertiaProps('visits.meta'))->toMatchArray(['total' => ListPagination::PER_PAGE + 2, 'last_page' => 2, 'from' => 1, 'to' => ListPagination::PER_PAGE])
        ->and($first->inertiaProps('visits.links.next'))->toContain('tab=visits')->toContain('page=2')
        ->and($first->inertiaProps('files'))->toBeNull()->and($first->inertiaProps('follow_ups'))->toBeNull()
        ->and($first->inertiaProps('filters'))->toBe(['q' => null]);

    $second = ($this->open)(['tab' => 'visits', 'page' => 2]);
    expect($second->inertiaProps('visits.data'))->toHaveCount(2)
        ->and(array_merge($ids, array_column($second->inertiaProps('visits.data'), 'id')))->toBe(Visit::query()->orderByDesc('started_at')->orderByDesc('id')->pluck('id')->all());
});

it('D-255, Q6: cari kunjungan lewat nama dokter atau cabang, bukan isi klinis', function () {
    $mine = ($this->makeVisit)();
    $theirs = ($this->makeVisit)(null, Branch::factory()->create(['name' => 'Cabang Kenanga']));
    MedicalRecord::factory()->create(['visit_id' => $mine->id, 'complaint' => 'Nyeri geraham rahasia', 'diagnosis' => 'Pulpitis rahasia']);

    $ids = fn (string $q): array => array_column(($this->open)(['tab' => 'visits', 'q' => $q])->inertiaProps('visits.data'), 'id');

    expect($ids('Rina Pertama'))->toBe([$theirs->id, $mine->id])
        ->and($ids('Melati'))->toBe([$mine->id])
        ->and($ids('Kenanga'))->toBe([$theirs->id])
        ->and($ids('Nyeri geraham'))->toBe([])->and($ids('Pulpitis'))->toBe([])
        ->and($ids('Rina%'))->toBe([]);
    expect(($this->open)(['tab' => 'visits', 'q' => 'Melati'])->inertiaProps('filters'))->toBe(['q' => 'Melati']);
});

it('D-255: kata cari kurang dari 2 huruf atau lebih dari 150 ditolak, tab tak dikenal jatuh ke Ringkasan', function () {
    ($this->makeVisit)(); // pasien harus terbuka bagi petugas (D-132) agar validasi yang dicapai, bukan 404
    $this->actingAs($this->owner)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'visits', 'q' => 'R']))->assertSessionHasErrors(['q' => 'Ketik minimal 2 huruf.']);
    $this->actingAs($this->owner)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'visits', 'q' => str_repeat('a', 151)]))->assertSessionHasErrors('q');

    foreach ([['tab' => 'odontogram'], []] as $query) {
        $page = ($this->open)($query);
        expect($page->inertiaProps('visits'))->toBeNull()->and($page->inertiaProps('files'))->toBeNull()->and($page->inertiaProps('follow_ups'))->toBeNull();
    }
});

it('D-255, D-244 butir 4: tanpa hak baca klinis tab klinis tidak dimuat walau diminta lewat URL', function () {
    $visit = ($this->makeVisit)();
    $visit->appointment->update(['status' => AppointmentStatus::Completed]);
    MedicalRecord::factory()->create([
        'visit_id' => $visit->id,
        'complaint' => 'Keluhan klinis unik fixture',
        'diagnosis' => 'Diagnosis klinis unik fixture',
    ]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view'); // tanpa hak baca klinis

    foreach (['visits', 'files', 'follow-ups'] as $tab) {
        $page = $this->actingAs($superadmin)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => $tab]))->assertOk();
        expect($page->inertiaProps('visits'))->toBeNull()->and($page->inertiaProps('files'))->toBeNull()->and($page->inertiaProps('follow_ups'))->toBeNull()
            ->and($page->inertiaProps('summary.recent_visits'))->toBeNull()
            ->and($page->getContent())->not->toContain('drg. Rina Pertama')
            ->and($page->getContent())->not->toContain('Keluhan klinis unik fixture')->not->toContain('Diagnosis klinis unik fixture');
    }
});

it('D-255, D-286, Q5: tab Kontrol berpaginasi (id turun), cari lewat nama dokter, Saran kontrol tidak dicari', function () {
    $mine = ($this->makeVisit)();
    $theirs = ($this->makeVisit)();
    $note = FollowUp::factory()->create(['visit_id' => $mine->id, 'created_by_user_id' => $this->owner->id, 'note' => 'Kontrol karang gigi rahasia']);
    $other = FollowUp::factory()->create(['visit_id' => $theirs->id, 'created_by_user_id' => $this->owner->id, 'doctor_id' => $this->doctor->id]);
    foreach (range(1, ListPagination::PER_PAGE + 1) as $unused) {
        FollowUp::factory()->create(['visit_id' => $mine->id, 'created_by_user_id' => $this->owner->id]);
    }

    $first = ($this->open)(['tab' => 'follow-ups']);
    expect($first->inertiaProps('follow_ups.data'))->toHaveCount(ListPagination::PER_PAGE)
        ->and($first->inertiaProps('follow_ups.meta.total'))->toBe(ListPagination::PER_PAGE + 3)
        ->and($first->inertiaProps('follow_ups.links.next'))->toContain('tab=follow-ups')
        ->and($first->inertiaProps('visits'))->toBeNull()->and($first->inertiaProps('files'))->toBeNull();

    $byDoctor = ($this->open)(['tab' => 'follow-ups', 'q' => 'Rina Pertama', 'page' => 2]);
    expect($byDoctor->inertiaProps('follow_ups.data'))->toHaveCount(3)
        ->and(array_slice(array_column($byDoctor->inertiaProps('follow_ups.data'), 'id'), -2))->toBe([$other->id, $note->id]);
    expect(($this->open)(['tab' => 'follow-ups', 'q' => 'karang gigi'])->inertiaProps('follow_ups.data'))->toBe([])
        ->and(($this->open)(['tab' => 'follow-ups', 'q' => 'Budi Kedua'])->inertiaProps('follow_ups.data'))->toBe([]);
});

it('D-255, D-286, Q5/Q6: tab Lampiran berpaginasi terbaru dulu; cari nama berkas atau nama dokter kunjungan', function () {
    $mine = ($this->makeVisit)();
    $named = ($this->makeFile)($mine, 'Rontgen Panoramik');
    foreach (range(1, ListPagination::PER_PAGE + 1) as $number) {
        ($this->makeFile)($mine, 'Foto '.$number);
    }

    $first = ($this->open)(['tab' => 'files']);
    expect($first->inertiaProps('files.data'))->toHaveCount(ListPagination::PER_PAGE)
        ->and($first->inertiaProps('files.meta.total'))->toBe(ListPagination::PER_PAGE + 2)
        ->and($first->inertiaProps('files.links.next'))->toContain('tab=files')
        ->and($first->inertiaProps('visits'))->toBeNull()->and($first->inertiaProps('follow_ups'))->toBeNull();

    expect(array_column(($this->open)(['tab' => 'files', 'q' => 'Panoramik'])->inertiaProps('files.data'), 'id'))->toBe([$named->id])
        ->and(($this->open)(['tab' => 'files', 'q' => 'Rina Pertama'])->inertiaProps('files.meta.total'))->toBe(ListPagination::PER_PAGE + 2)
        ->and(($this->open)(['tab' => 'files', 'q' => 'Budi Kedua'])->inertiaProps('files.data'))->toBe([]);
});

it('D-186, D-255: tanpa izin kelola lampiran tab Lampiran tidak memuat daftar (null) dan can_view_files false', function () {
    ($this->makeFile)(($this->makeVisit)(), 'Rahasia Dokter');
    Role::findByName('doctor')->revokePermissionTo('medical-files.manage');

    $page = ($this->open)(['tab' => 'files']);
    expect($page->inertiaProps('files'))->toBeNull()->and($page->inertiaProps('can_view_files'))->toBeFalse()
        ->and($page->getContent())->not->toContain('Rahasia Dokter');
});

it('D-128/D-191: cakupan data tab tidak melebar — kunjungan dokter lain tidak ikut walau cocok dengan kata cari', function () {
    ($this->makeVisit)();
    $foreign = ($this->makeVisit)($this->otherDoctor, Branch::factory()->create(['name' => 'Cabang Asing']));
    FollowUp::factory()->create(['visit_id' => $foreign->id, 'created_by_user_id' => $this->otherDoctor->id]);
    ($this->makeFile)($foreign, 'Berkas Dokter Lain');

    expect(($this->open)(['tab' => 'visits', 'q' => 'Budi Kedua'])->inertiaProps('visits.data'))->toBe([])
        ->and(($this->open)(['tab' => 'follow-ups', 'q' => 'Budi Kedua'])->inertiaProps('follow_ups.data'))->toBe([])
        ->and(($this->open)(['tab' => 'files', 'q' => 'Berkas Dokter Lain'])->inertiaProps('files.data'))->toBe([]);
});

it('D-255, 05-code-style.md §7.3: query tiap tab tidak tumbuh seiring jumlah baris (eager loading, preventLazyLoading aktif)', function (string $tab) {
    $seed = function (int $count) {
        foreach (range(1, $count) as $unused) {
            $visit = ($this->makeVisit)(null, Branch::factory()->create());
            FollowUp::factory()->create(['visit_id' => $visit->id, 'created_by_user_id' => $this->owner->id]);
            ($this->makeFile)($visit, 'Berkas '.Str::random(5));
        }
    };
    $countQueries = function () use ($tab): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->open)(['tab' => $tab]);

        return count(DB::getQueryLog());
    };

    $seed(2);
    ($this->open)(['tab' => $tab]); // pemanasan: cache izin/role
    $few = $countQueries();
    $seed(15);

    expect($countQueries())->toBe($few);
})->with(['visits', 'files', 'follow-ups']);
