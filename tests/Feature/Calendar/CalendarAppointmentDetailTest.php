<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\MedicalRecordVisibility;
use App\Models\Patient;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

// domains/08-assistant-calendar/backend.md §5 (JSON detail) `GET /staff/calendar/appointments/{appointment}` (D-308, D-310, D-312 U2/U3). Harapan dari kontrak.
const DELEGABLE = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation'];

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('medical');
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->doctorUser = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->doctorUser->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'starts_at' => '2036-11-10 00:50:00', 'ends_at' => '2036-11-10 02:00:00']);
    $this->patient = Patient::factory()->create(['name' => 'Pasien A', 'nik' => '3201010101010001', 'address' => 'Jl. Rahasia 1', 'birth_date' => '1990-01-01']);
    $this->make = fn (AppointmentStatus $status = AppointmentStatus::Registered, ?AppointmentSession $session = null, ?int $queue = 1): Appointment => Appointment::factory()->registered()
        ->for($session ?? $this->session, 'session')->create(['status' => $status, 'queue_number' => $queue, 'patient_id' => $this->patient->id]);
    $this->appointment = ($this->make)();
    $this->visitOf = fn (Appointment $appointment): Visit => Visit::factory()->create(['appointment_id' => $appointment->id]);
    $this->detail = fn (?Appointment $appointment = null, ?User $user = null) => $this->actingAs($user ?? $this->assistant)
        ->getJson('/staff/calendar/appointments/'.($appointment ?? $this->appointment)->id)->assertOk()->json();
    $this->delegate = fn (array $fields, bool $visibility = false, ?CarbonImmutable $until = null) => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => $fields, 'can_manage_visibility' => $visibility, 'valid_until' => $until ?? now()->addDay(),
    ]);
    $this->forgetPermissions = function (): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assistant = $this->assistant->fresh();
    };
});

it('D-311: whitelist datar tanpa NIK, HP, e-mail, alamat, tanggal lahir, atau akun', function () {
    $json = ($this->detail)();
    expect(array_keys($json))->toBe(['id', 'reference_number', 'source', 'source_label', 'status', 'status_label', 'queue_number', 'rejection_reason', 'cancellation_reason',
        'patient_name', 'medical_record_number', 'session_id', 'doctor_name', 'branch_name', 'branch_timezone', 'starts_at', 'ends_at', 'session_delay_minutes', 'session_past_hours_unserved_count', 'visit_id', 'visit_url', 'patient_url', 'actions', 'wizard',
        // D-323 (v2): ringkasan jadwal lama, null untuk pendaftaran yang bukan permintaan ubah jadwal menunggu.
        'reschedule_from'])
        ->and($json)->toMatchArray([
            'id' => $this->appointment->id, 'reference_number' => $this->appointment->reference_number, 'source' => 'offline', 'source_label' => 'Langsung (petugas)',
            'status' => 'registered', 'status_label' => 'Terdaftar', 'queue_number' => 1, 'patient_name' => 'Pasien A', 'medical_record_number' => $this->patient->medical_record_number,
            'session_id' => $this->session->id, 'doctor_name' => 'drg. Rina', 'branch_name' => 'Cabang Utama', 'branch_timezone' => 'Asia/Jakarta',
            'starts_at' => '2036-11-10T00:50:00.000000Z', 'ends_at' => '2036-11-10T02:00:00.000000Z', 'visit_id' => null, 'visit_url' => null, 'reschedule_from' => null,
        ]);
    $text = json_encode($json);
    expect($text)->not->toContain($this->patient->phone)->not->toContain('3201010101010001')->not->toContain('Jl. Rahasia')->not->toContain('1990-01-01')
        ->and($json['patient_url'])->toBe('/staff/patients/'.$this->patient->id);
    foreach (['nik', 'phone', 'email', 'address', 'birth_date', 'account_user_id', 'internal_note'] as $key) {
        expect($text)->not->toContain('"'.$key.'"');
    }
});

it('OQ-25: visit_id dan visit_url hanya setelah kunjungan ada dan Policy view mengizinkan', function () {
    $visit = ($this->visitOf)($this->appointment);
    $json = ($this->detail)();
    expect($json['visit_id'])->toBe($visit->id)->and($json['visit_url'])->toBe('/staff/visits/'.$visit->id);
    // Tanpa medical-records.view Policy view menolak: visit_url null (visit_id tetap data pendaftaran).
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('medical-records.view'));
    ($this->forgetPermissions)();
    expect(($this->detail)()['visit_url'])->toBeNull();
});

it('D-132: patient_url null bila PatientPolicy::viewForStaff menolak', function () {
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('patients.manage'));
    ($this->forgetPermissions)();
    expect(($this->detail)()['patient_url'])->toBeNull();
});

it('D-311: detail pendaftaran praktik nonaktif 404', function () {
    $this->doctor->update(['is_active' => false]);
    $this->actingAs($this->assistant)->getJson("/staff/calendar/appointments/{$this->appointment->id}")->assertNotFound();
});

it('domains/08-assistant-calendar/backend.md §5 (JSON detail): actions per status mengikuti aturan status dan Policy; complete_reason dari server', function (AppointmentStatus $status, array $flags, ?string $reason) {
    $appointment = ($this->make)($status, null, 2);
    $actions = ($this->detail)($appointment)['actions'];
    // D-315/D-316 (v2): approve/reject (pending) dan reorder/reschedule (sama flag kotak) ditambahkan; harapan lama tetap.
    $expected = ['check_in' => false, 'call' => false, 'complete' => false, 'complete_reason' => $reason, 'mark_no_show' => false, 'restore' => false, 'cancel' => false,
        'approve' => false, 'reject' => false, 'reorder' => false, 'reschedule' => false, ...$flags];
    expect($actions)->toBe($expected);
})->with([
    'registered' => [AppointmentStatus::Registered, ['check_in' => true, 'mark_no_show' => true, 'cancel' => true, 'reorder' => true, 'reschedule' => true], 'Pasien belum check-in.'],
    'late' => [AppointmentStatus::Late, ['check_in' => true, 'mark_no_show' => true, 'restore' => true, 'cancel' => true, 'reorder' => true, 'reschedule' => true], 'Pasien belum check-in.'],
    'waiting' => [AppointmentStatus::Waiting, ['call' => true, 'mark_no_show' => true, 'cancel' => true, 'reorder' => true], 'Pasien belum dipanggil.'],
    'in_service' => [AppointmentStatus::InService, ['complete' => true], null],
    'completed' => [AppointmentStatus::Completed, [], 'Pemeriksaan sudah selesai.'],
    'no_show' => [AppointmentStatus::NoShow, ['restore' => true], 'Pasien ditandai tidak hadir.'],
    'pending_approval' => [AppointmentStatus::PendingApproval, ['cancel' => true, 'approve' => true, 'reject' => true], 'Pendaftaran belum disetujui.'],
    'rejected' => [AppointmentStatus::Rejected, [], 'Pendaftaran ditolak.'],
    'cancelled' => [AppointmentStatus::Cancelled, [], 'Pendaftaran dibatalkan.'],
]);

it('domains/08-assistant-calendar/backend.md §5 (JSON detail): call false bila ada pasien lain in_service di sesi yang sama', function () {
    ($this->make)(AppointmentStatus::InService, null, 2);
    $waiting = ($this->make)(AppointmentStatus::Waiting, null, 3);
    expect(($this->detail)($waiting)['actions'])->toMatchArray(['call' => false, 'mark_no_show' => true, 'cancel' => true]);
    // Pasien in_service di sesi lain tidak menghalangi.
    $other = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'starts_at' => '2036-11-10 05:00:00', 'ends_at' => '2036-11-10 06:00:00']);
    $inOther = ($this->make)(AppointmentStatus::Waiting, $other, 1);
    expect(($this->detail)($inOther)['actions']['call'])->toBeTrue();
});

it('D-312 U3 (3): Policy menolak membuat flag aksi false dan complete_reason forbidden', function () {
    $inService = ($this->make)(AppointmentStatus::InService, null, 2);
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('queue.manage'));
    ($this->forgetPermissions)();
    $actions = ($this->detail)($inService)['actions'];
    expect($actions['complete'])->toBeFalse()->and($actions['complete_reason'])->toBe('Anda tidak punya izin menyelesaikan pemeriksaan.')
        ->and($actions['check_in'])->toBeFalse()->and($actions['mark_no_show'])->toBeFalse()->and($actions['restore'])->toBeFalse();
    // Pembatalan memakai Policy sendiri (cancelForStaff = approve) dan tidak butuh queue.manage; in_service tidak bisa dibatalkan.
    expect(($this->detail)(($this->make)(AppointmentStatus::Registered, null, 3))['actions']['cancel'])->toBeTrue()
        ->and($actions['cancel'])->toBeFalse();
});

it('D-308 U2: tanpa kunjungan wizard nonaktif dengan alasan dan data kosong', function () {
    $wizard = ($this->detail)()['wizard'];
    expect($wizard)->toBe([
        'active' => false, 'reason' => 'Catatan pemeriksaan bisa diisi setelah pasien dipanggil.', 'mode' => null,
        'direct_fields' => [], 'request_fields' => [], 'can_manage_visibility' => false, 'can_manage_files' => false,
        'has_record' => false, 'has_content' => false, 'record' => null, 'record_version' => 0, 'treatment_options' => [], 'fields' => [], 'files' => [],
    ]);
});

it('D-308: kunjungan di luar hak baca (tanpa medical-records.view) membuat wizard nonaktif dengan alasan akses', function () {
    ($this->visitOf)($this->appointment);
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('medical-records.view'));
    ($this->forgetPermissions)();
    $wizard = ($this->detail)()['wizard'];
    expect($wizard['active'])->toBeFalse()->and($wizard['reason'])->toBe('Anda tidak punya akses ke kunjungan ini.')->and($wizard['mode'])->toBeNull()
        ->and($wizard['record'])->toBeNull()->and($wizard['fields'])->toBe([])->and($wizard['files'])->toBe([])->and($wizard['direct_fields'])->toBe([]);
});

it('D-312 U2 / OQ-67: tanpa delegasi dan catatan belum ada = unavailable', function () {
    ($this->visitOf)($this->appointment);
    $wizard = ($this->detail)()['wizard'];
    expect($wizard)->toMatchArray(['active' => true, 'reason' => null, 'mode' => 'unavailable', 'direct_fields' => [], 'request_fields' => [],
        'has_record' => false, 'has_content' => false])
        ->and($wizard['record'])->toBe([...array_fill_keys(DELEGABLE, null), 'treatment_choices' => []])
        ->and(array_column($wizard['fields'], 'key'))->toBe(DELEGABLE)
        ->and($wizard['fields'][0])->toBe(['key' => 'complaint', 'label' => 'Keluhan', 'is_visible_to_patient' => false])
        ->and(collect($wizard['fields'])->firstWhere('key', 'summary')['is_visible_to_patient'])->toBeTrue(); // default enum (DL-26)
});

it('D-312 U2: tanpa delegasi dan catatan ada = request_change dengan semua field lewat permintaan', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'Sakit gigi', 'internal_note' => 'RAHASIA-DOKTER']);
    MedicalRecordVisibility::factory()->create(['medical_record_id' => $record->id, 'field_key' => 'complaint', 'is_visible_to_patient' => true]);
    $json = ($this->detail)();
    $wizard = $json['wizard'];
    expect($wizard)->toMatchArray(['active' => true, 'mode' => 'request_change', 'direct_fields' => [], 'request_fields' => DELEGABLE,
        'has_record' => true, 'has_content' => true, 'can_manage_visibility' => false])
        ->and($wizard['record'])->toBe(['complaint' => 'Sakit gigi', 'findings' => null, 'diagnosis' => null, 'treatment' => null, 'medication' => null, 'summary' => null, 'recommendation' => null, 'treatment_choices' => []])
        ->and($wizard['fields'][0])->toBe(['key' => 'complaint', 'label' => 'Keluhan', 'is_visible_to_patient' => true])
        ->and(json_encode($json))->not->toContain('internal_note')->not->toContain('RAHASIA-DOKTER')->not->toContain('odontogram');
});

it('D-312 U3 (2): has_content hanya bila minimal satu field teks berisi', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id, 'internal_note' => 'hanya catatan internal']);
    expect(($this->detail)()['wizard'])->toMatchArray(['has_record' => true, 'has_content' => false]);
    $record->update(['summary' => '']);
    expect(($this->detail)()['wizard']['has_content'])->toBeFalse();
    $record->update(['summary' => 'Selesai scaling']);
    expect(($this->detail)()['wizard']['has_content'])->toBeTrue();
});

it('D-308, D-312 U2: delegasi sebagian = direct dengan sisanya lewat permintaan; delegasi penuh tanpa request_fields', function () {
    $visit = ($this->visitOf)($this->appointment);
    MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    // Gabungan beberapa delegasi berlaku; field di luar DELEGABLE (odontogram) dan delegasi kedaluwarsa tidak dihitung.
    ($this->delegate)(['treatment', 'diagnosis', 'odontogram']);
    ($this->delegate)(['complaint']);
    ($this->delegate)(['findings'], false, now()->subMinute());
    $wizard = ($this->detail)()['wizard'];
    expect($wizard)->toMatchArray(['mode' => 'direct', 'direct_fields' => ['complaint', 'diagnosis', 'treatment'], 'request_fields' => ['findings', 'medication', 'summary', 'recommendation']]);
    ($this->delegate)(array_merge(DELEGABLE, ['odontogram']));
    $full = ($this->detail)()['wizard'];
    expect($full['mode'])->toBe('direct')->and($full['direct_fields'])->toBe(DELEGABLE)->and($full['request_fields'])->toBe([]);
});

it('D-312 U2: delegasi tanpa catatan ada = direct; request_fields tetap terisi (catatan dibuat PATCH dulu)', function () {
    ($this->visitOf)($this->appointment);
    ($this->delegate)(['diagnosis']);
    $wizard = ($this->detail)()['wizard'];
    expect($wizard)->toMatchArray(['mode' => 'direct', 'has_record' => false, 'direct_fields' => ['diagnosis']])
        ->and($wizard['request_fields'])->toBe(['complaint', 'findings', 'treatment', 'medication', 'summary', 'recommendation']);
});

it('D-312 U2: tanpa izin request-change request_fields kosong; mode tanpa delegasi jatuh ke unavailable', function () {
    $visit = ($this->visitOf)($this->appointment);
    MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    ($this->delegate)(['diagnosis']);
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('medical-records.request-change'));
    ($this->forgetPermissions)();
    expect(($this->detail)()['wizard'])->toMatchArray(['mode' => 'direct', 'direct_fields' => ['diagnosis'], 'request_fields' => []]);
    MedicalEditDelegation::query()->delete();
    expect(($this->detail)()['wizard'])->toMatchArray(['mode' => 'unavailable', 'direct_fields' => [], 'request_fields' => []]);
});

it('D-308: can_manage_visibility dari delegasi dan can_manage_files dari medical-files.manage, terpisah dari mode', function () {
    $visit = ($this->visitOf)($this->appointment);
    expect(($this->detail)()['wizard'])->toMatchArray(['mode' => 'unavailable', 'can_manage_visibility' => false, 'can_manage_files' => true]);
    ($this->delegate)(['diagnosis'], true);
    expect(($this->detail)()['wizard'])->toMatchArray(['can_manage_visibility' => true, 'can_manage_files' => true]);
    $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('medical-files.manage'));
    ($this->forgetPermissions)();
    $wizard = ($this->detail)()['wizard'];
    expect($wizard['can_manage_files'])->toBeFalse()->and($wizard['files'])->toBe([])->and($visit->id)->toBeInt();
});

it('D-308: files hanya bila can_manage_files, bentuk StaffMedicalFile', function () {
    $visit = ($this->visitOf)($this->appointment);
    $media = $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Rontgen')->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->assistant->id, 'visible_to_patient' => true])->toMediaCollection('medical_files');
    $files = ($this->detail)()['wizard']['files'];
    expect($files)->toHaveCount(1)->and($files[0])->toMatchArray(['id' => $media->id, 'name' => 'Rontgen', 'mime_type' => 'application/pdf', 'visible_to_patient' => true,
        'uploaded_by_name' => $this->assistant->name, 'download_url' => '/files/'.$media->id.'/download']);
});

it('D-382: wizard aktif hanya memuat key kontrak domains/08-assistant-calendar/backend.md §5 (JSON wizard), tanpa latest_change_request', function () {
    $visit = ($this->visitOf)($this->appointment);
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'Sakit gigi']);

    expect(array_keys(($this->detail)()['wizard']))->toBe([
        'active', 'reason', 'mode', 'direct_fields', 'request_fields', 'can_manage_visibility', 'can_manage_files',
        'has_record', 'has_content', 'record', 'record_version', 'treatment_options', 'fields', 'files',
    ]);
});

it('PK-40, domains/08-assistant-calendar/spec.md §4.11 butir 8: wizard membawa record_version catatan, nol bila catatan belum ada atau wizard tidak aktif', function () {
    expect(($this->detail)()['wizard'])->toMatchArray(['active' => false, 'record_version' => 0]);

    $visit = ($this->visitOf)($this->appointment);
    expect(($this->detail)()['wizard'])->toMatchArray(['active' => true, 'record_version' => 0]);

    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'version' => 5]);
    expect(($this->detail)()['wizard']['record_version'])->toBe(5);
});

it('NFR-08, domains/08-assistant-calendar/data.md §2 (Anggaran query), keputusan orchestrator (opsi A): query detail konstan terhadap lampiran, permintaan, dan delegasi, tanpa N+1, ≤ 40', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'x']);
    ($this->delegate)(['diagnosis'], true);
    $addFile = fn (int $index) => $visit->addMediaFromString("%PDF-1.4\n%%EOF\n")->usingName('Berkas '.$index)->usingFileName(Str::random(40).'.pdf')
        ->withCustomProperties(['uploaded_by_user_id' => $this->assistant->id])->toMediaCollection('medical_files');
    $addFile(1);
    MedicalChangeRequest::factory()->create(['medical_record_id' => $record->id, 'requested_by_user_id' => $this->assistant->id]);
    $measure = function (): int {
        ($this->detail)(); // hangatkan izin
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson("/staff/calendar/appointments/{$this->appointment->id}")->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $small = $measure();
    foreach (range(2, 6) as $index) {
        $addFile($index);
        MedicalChangeRequest::factory()->create(['medical_record_id' => $record->id, 'requested_by_user_id' => $this->assistant->id]);
        ($this->delegate)(['complaint']);
    }
    $large = $measure();
    // Batas "≤ 15" di kontrak lama diganti keputusan orchestrator (batas berlaku: domains/08-assistant-calendar/data.md §2): konstan, tanpa N+1, ≤ 40 (tiap flag memanggil Policy yang memeriksa scope praktik sendiri).
    expect($large)->toBe($small)->and($large)->toBeLessThanOrEqual(40);
});

it('domains/08-assistant-calendar/backend.md §5: detail membawa session_delay_minutes bila jadwal mundur sesi aktif dan null bila tidak', function () {
    expect(($this->detail)()['session_delay_minutes'])->toBeNull();
    $this->session->forceFill(['delay_minutes' => 40, 'delay_reason' => 'doctor_late', 'delay_set_by_user_id' => $this->assistant->id, 'delay_set_at' => now()])->save();
    expect(($this->detail)()['session_delay_minutes'])->toBe(40);

    $this->appointment->update(['status' => AppointmentStatus::Completed]);
    expect(($this->detail)()['session_delay_minutes'])->toBeNull();
});

/*
| Penanda lewat jam praktik pada detail pendaftaran kalender (domains/08-assistant-calendar/backend.md §5 JSON detail; domains/05-queue/spec.md §Lewat jam praktik, D-781):
| hitungan seluruh sesi, bukan hanya pendaftaran ini; null sebelum `ends_at` dan sesudah hari sesi berakhir. Sesi pada beforeEach 07.50–09.00 WIB.
*/
it('domains/08-assistant-calendar/backend.md §5, D-781: detail membawa session_past_hours_unserved_count null sebelum ends_at, hitungan seluruh sesi sesudahnya, dan null sesudah hari sesi', function () {
    ($this->make)(AppointmentStatus::Waiting, null, 2);
    ($this->make)(AppointmentStatus::Completed, null, 3);

    expect(($this->detail)()['session_past_hours_unserved_count'])->toBeNull();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 02:00:00', 'UTC')); // tepat ends_at
    expect(($this->detail)()['session_past_hours_unserved_count'])->toBe(2);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 16:59:59', 'UTC')); // 23.59.59 WIB
    expect(($this->detail)()['session_past_hours_unserved_count'])->toBe(2);
    $this->travelTo(CarbonImmutable::parse('2036-11-10 17:00:00', 'UTC')); // tengah malam WIB: hari sesi berakhir
    expect(($this->detail)()['session_past_hours_unserved_count'])->toBeNull();
});

it('NFR-08, domains/08-assistant-calendar/data.md §2: di dalam jendela lewat jam praktik detail menambah tepat satu query dan tetap ≤ 40; di luar jendela tidak menambah', function () {
    $measure = function (): int {
        ($this->detail)(); // hangatkan izin
        DB::enableQueryLog();
        DB::flushQueryLog();
        ($this->detail)();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $before = $measure();
    $this->travelTo(CarbonImmutable::parse('2036-11-10 02:30:00', 'UTC'));
    $inside = $measure();
    $this->travelTo(CarbonImmutable::parse('2036-11-11 02:30:00', 'UTC'));
    $outside = $measure();

    expect($inside)->toBe($before + 1)->and($inside)->toBeLessThanOrEqual(40)->and($outside)->toBe($before);
});

/*
| Pilihan tindakan dari bank di wizard (domains/06-clinical-records/spec.md §4.17 D-1025, D-1026, D-1029;
| domains/08-assistant-calendar/backend.md §5 JSON wizard).
*/
it('D-1026: wizard membawa pilihan berlaku dengan nama salinan, urut dipilih, tanpa yang sudah dilepas', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $scaling = Treatment::factory()->create(['name' => 'Scaling']);
    $extraction = Treatment::factory()->create(['name' => 'Cabut gigi']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $scaling->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $extraction->id, 'superseded_at' => now()]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $filling->id]);
    $filling->update(['name' => 'Tambal gigi komposit', 'is_active' => false]);

    expect(($this->detail)()['wizard']['record']['treatment_choices'])
        ->toBe([['id' => $scaling->id, 'name' => 'Scaling'], ['id' => $filling->id, 'name' => 'Tambal gigi']]);
});

it('D-1029: wizard mengirim daftar tindakan hanya bila bagian Tindakan boleh diisi atau diajukan', function (array $delegated, bool $mayRequest, bool $offered) {
    $visit = ($this->visitOf)($this->appointment);
    MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    $second = Treatment::factory()->create(['name' => 'Scaling', 'sort_order' => 2]);
    $first = Treatment::factory()->forBranch($this->branch)->create(['name' => 'Konsultasi', 'sort_order' => 1]);
    Treatment::factory()->inactive()->create(['name' => 'Nonaktif']);
    Treatment::factory()->forBranch(Branch::factory()->create())->create(['name' => 'Cabang lain']);
    if ($delegated !== []) {
        ($this->delegate)($delegated);
    }
    if (! $mayRequest) {
        $this->assistant->roles->each(fn ($role) => $role->revokePermissionTo('medical-records.request-change'));
        ($this->forgetPermissions)();
    }

    DB::enableQueryLog();
    $options = ($this->detail)()['wizard']['treatment_options'];
    $bankQueries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'from `treatments`'));
    DB::disableQueryLog();

    expect($options)->toBe($offered ? [['id' => $first->id, 'name' => 'Konsultasi'], ['id' => $second->id, 'name' => 'Scaling']] : [])
        ->and(count($bankQueries))->toBe($offered ? 1 : 0);
})->with([
    'simpan langsung' => [['treatment'], false, true],
    'lewat permintaan perubahan' => [[], true, true],
    'delegasi bagian lain, Tindakan lewat permintaan' => [['diagnosis'], true, true],
    'delegasi bagian lain tanpa izin mengajukan' => [['diagnosis'], false, false],
    'tanpa delegasi dan tanpa izin mengajukan' => [[], false, false],
]);

it('D-312 U3 (2): has_content benar juga bila catatan hanya berisi pilihan tindakan yang masih berlaku', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    $choice = MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'superseded_at' => now()]);
    expect(($this->detail)()['wizard']['has_content'])->toBeFalse();
    $choice->update(['superseded_at' => null]);
    expect(($this->detail)()['wizard']['has_content'])->toBeTrue();
});

it('D-1013, D-1029: Superadmin tidak menerima pilihan maupun daftar tindakan', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => Treatment::factory()->create(['name' => 'Scaling'])->id]);
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');

    $json = ($this->detail)(null, $superadmin);

    expect($json['wizard'])->toMatchArray(['active' => false, 'record' => null, 'treatment_options' => []])
        ->and(json_encode($json))->not->toContain('Scaling');
});

it('NFR-08, domains/08-assistant-calendar/data.md §2: query detail dengan pilihan tindakan konstan terhadap jumlah pilihan dan isi bank, ≤ 40', function () {
    $visit = ($this->visitOf)($this->appointment);
    $record = MedicalRecord::factory()->create(['visit_id' => $visit->id]);
    ($this->delegate)(['treatment'], true);
    $choose = fn () => MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id]);
    $choose();
    $measure = function (): int {
        ($this->detail)(); // hangatkan izin
        DB::enableQueryLog();
        DB::flushQueryLog();
        ($this->detail)();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $small = $measure();
    foreach (range(1, 8) as $ignored) {
        $choose();
    }
    $large = $measure();

    expect($large)->toBe($small)->and($large)->toBeLessThanOrEqual(40);
});
