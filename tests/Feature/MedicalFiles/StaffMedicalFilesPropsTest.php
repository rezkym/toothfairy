<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Role;

// Props tab Lampiran [D-185, D-186, MT-T6.7-03]: `files` + `can_manage_files` di staff/visits/show dan staff/patients/show.
beforeEach(function () {
    $this->withoutVite();
    Storage::fake('medical');
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Pengunggah']);
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Pengunggah']);
    $this->patient = Patient::factory()->create();
    $this->slot = 0;
    $this->visitFor = function (int $doctorId, int $branchId, ?Patient $patient = null) {
        $start = Carbon::parse('2036-02-01 01:00:00', 'UTC')->addHours(++$this->slot);
        $session = AppointmentSession::factory()->create(['doctor_id' => $doctorId, 'branch_id' => $branchId, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30)]);
        $appointment = Appointment::factory()->for($session, 'session');

        return Visit::factory()->for($patient ? $appointment->for($patient) : $appointment)->create();
    };
    $this->makeVisit = function (?User $doctorUser = null, ?Branch $branch = null) {
        $doctorUser ??= $this->owner;
        $branch ??= $this->branch;
        $doctor = $doctorUser->doctor()->sole();
        DoctorBranch::query()->firstOrCreate(['doctor_id' => $doctor->id, 'branch_id' => $branch->id]);

        return ($this->visitFor)($doctor->id, $branch->id, $this->patient);
    };
    $this->visit = ($this->makeVisit)();
    $this->makeFile = function (Visit $visit, string $name, string $createdAt, bool $visible = false, ?User $uploader = null): Media {
        $media = $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName($name)->usingFileName(Str::random(40).'.pdf')
            ->withCustomProperties(['uploaded_by_user_id' => ($uploader ?? $this->owner)->id, 'visible_to_patient' => $visible])
            ->toMediaCollection('medical_files');
        $media->forceFill(['created_at' => Carbon::parse($createdAt, 'UTC')])->save();

        return $media;
    };
    $this->item = fn (Media $media, string $uploader, bool $visible = false) => [
        'id' => $media->id, 'name' => $media->name, 'size' => $media->size, 'mime_type' => 'application/pdf',
        'created_at' => $media->created_at->toISOString(), 'uploaded_by_name' => $uploader, 'visible_to_patient' => $visible,
        'download_url' => '/files/'.$media->id.'/download',
    ];
});

it('FILE-02, D-185: visits/show mengirim files kunjungan itu terbaru dulu dengan bentuk tepat dan can_manage_files', function () {
    $old = ($this->makeFile)($this->visit, 'Foto Lama', '2036-01-01 01:00:00');
    $new = ($this->makeFile)($this->visit, 'Rontgen Baru', '2036-01-02 01:00:00', true, $this->assistant);
    ($this->makeFile)(($this->makeVisit)(), 'Kunjungan Lain', '2036-01-03 01:00:00');

    $props = $this->actingAs($this->owner)->get('/staff/visits/'.$this->visit->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/visits/show', false)
            ->where('files', [($this->item)($new, 'Asisten Pengunggah', true), ($this->item)($old, 'Dokter Pengunggah')])
            ->where('can_manage_files', true))->inertiaProps();
    expect(array_keys($props['files'][0]))->toBe(['id', 'name', 'size', 'mime_type', 'created_at', 'uploaded_by_name', 'visible_to_patient', 'download_url']);
});

it('FILE-02, D-185: urutan terbaru dulu memakai id turun bila created_at sama', function () {
    $first = ($this->makeFile)($this->visit, 'Pertama', '2036-01-01 01:00:00');
    $second = ($this->makeFile)($this->visit, 'Kedua', '2036-01-01 01:00:00');
    $this->actingAs($this->owner)->get('/staff/visits/'.$this->visit->id)
        ->assertInertia(fn (Assert $page) => $page->where('files.0.id', $second->id)->where('files.1.id', $first->id));
});

it('FILE-02, D-185: visits/show tanpa lampiran mengirim files kosong dengan can_manage_files true', function () {
    $this->actingAs($this->owner)->get('/staff/visits/'.$this->visit->id)
        ->assertInertia(fn (Assert $page) => $page->where('files', [])->where('can_manage_files', true));
});

it('FILE-02, D-186: asisten dalam scope melihat files dan hak kelola; tanpa medical-files.manage files kosong dan false', function () {
    $file = ($this->makeFile)($this->visit, 'Hasil Lab', '2036-01-01 01:00:00');
    $this->actingAs($this->assistant)->get('/staff/visits/'.$this->visit->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('files', [($this->item)($file, 'Dokter Pengunggah')])->where('can_manage_files', true));

    Role::findByName('assistant')->revokePermissionTo('medical-files.manage');
    $this->actingAs($this->assistant)->get('/staff/visits/'.$this->visit->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('files', [])->where('can_manage_files', false))
        ->assertDontSee('Hasil Lab');
});

it('FILE-02, D-186: file tanpa pengunggah yang dikenal mengirim uploaded_by_name null dan tanpa kebocoran path atau ID pengunggah', function () {
    $media = ($this->makeFile)($this->visit, 'Tanpa Pengunggah', '2036-01-01 01:00:00');
    $media->setCustomProperty('uploaded_by_user_id', 999999)->save();
    $response = $this->actingAs($this->owner)->get('/staff/visits/'.$this->visit->id)
        ->assertInertia(fn (Assert $page) => $page->where('files.0.uploaded_by_name', null));
    $response->assertDontSee($media->file_name, false)->assertDontSee('uploaded_by_user_id', false)->assertDontSee('custom_properties', false);
});

it('FILE-02, D-186: patients/show mengirim lampiran lintas kunjungan dalam scope dengan info kunjungan, terbaru dulu', function () {
    $secondVisit = ($this->makeVisit)();
    $a = ($this->makeFile)($this->visit, 'Pertama', '2036-01-01 01:00:00');
    $b = ($this->makeFile)($secondVisit, 'Kedua', '2036-01-02 01:00:00', true);
    $extra = fn (Media $media, Visit $visit, bool $visible = false) => [
        ...($this->item)($media, 'Dokter Pengunggah', $visible),
        'visit_id' => $visit->id, 'visit_started_at' => $visit->started_at->toISOString(), 'doctor_name' => 'drg. Rina',
    ];
    $props = $this->actingAs($this->owner)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'files']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/patients/show')
            ->where('files.data', [$extra($b, $secondVisit, true), $extra($a, $this->visit)])
            ->where('can_view_files', true))->inertiaProps();
    expect(array_keys($props['files']['data'][0]))->toBe(['id', 'name', 'size', 'mime_type', 'created_at', 'uploaded_by_name', 'visible_to_patient', 'download_url', 'visit_id', 'visit_started_at', 'doctor_name']);
});

it('FILE-02, D-186, domains/06-clinical-records/backend.md §4.1: patients/show tidak memuat lampiran kunjungan dokter lain atau pasien lain', function () {
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $foreignVisit = ($this->makeVisit)($otherDoctor, Branch::factory()->create());
    ($this->makeFile)($foreignVisit, 'Milik Dokter Lain', '2036-01-01 01:00:00');
    $otherPatientVisit = ($this->visitFor)($this->doctor->id, $this->branch->id);
    ($this->makeFile)($otherPatientVisit, 'Pasien Lain', '2036-01-01 01:00:00');
    $own = ($this->makeFile)($this->visit, 'Milik Saya', '2036-01-01 01:00:00');

    $this->actingAs($this->owner)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'files']))
        ->assertInertia(fn (Assert $page) => $page->has('files.data', 1)->where('files.data.0.id', $own->id))
        ->assertDontSee('Milik Dokter Lain')->assertDontSee('Pasien Lain');
});

it('FILE-02, D-186: patients/show untuk asisten hanya praktik assignment aktif, Superadmin membaca; tanpa izin kelola files kosong dan false', function () {
    $own = ($this->makeFile)($this->visit, 'Dalam Scope', '2036-01-01 01:00:00');
    $this->actingAs($this->assistant)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'files']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('files.data', 1)->where('files.data.0.id', $own->id)->where('can_view_files', true));

    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($superadmin)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'files']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('files.data', 1)->where('files.data.0.id', $own->id)->where('can_view_files', true));

    Role::findByName('assistant')->revokePermissionTo('medical-files.manage');
    $this->actingAs($this->assistant)->get(route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'files']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('files', null)->where('can_view_files', false))->assertDontSee('Dalam Scope');
});

it('FILE-02, D-186: jumlah query tidak bertambah menurut jumlah lampiran (tanpa N+1) di kedua halaman', function () {
    $count = function (string $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->get($url)->assertOk();

        return count(DB::getQueryLog());
    };
    $urls = ['/staff/visits/'.$this->visit->id, route('staff.patients.show', ['patient' => $this->patient, 'tab' => 'files'])];
    ($this->makeFile)($this->visit, 'Satu', '2036-01-01 01:00:00');
    array_map($count, $urls); // pemanasan cache izin/peran
    $before = array_map($count, $urls);
    foreach (range(1, 4) as $i) {
        ($this->makeFile)(($this->makeVisit)(), "Tambahan $i", '2036-01-0'.($i + 1).' 01:00:00', false, $this->assistant);
    }
    ($this->makeFile)($this->visit, 'Dua', '2036-01-07 01:00:00', false, $this->assistant);
    expect(array_map($count, $urls))->toBe($before);
});
