<?php

use App\Actions\MedicalRecords\SaveMedicalRecord;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * OPS-05, NFR-15, domains/10-reports-audit/spec.md §4.2, 04-security-privacy.md §Audit, domains/10-reports-audit/ui.md §2.2 (`admin/audit-log`), D-218 (keputusan orchestrator + user untuk
 * MT-T8.4-01 bagian A). Halaman React dibuat bagian B (D-219): `withoutVite()` dan argumen `false` dilepas (A2).
 * Fixture log dibuat langsung (kolom `activity_log`) agar waktu, pelaku, dan isi properti terkendali.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-14 03:00:00', 'UTC'));
    $this->admin = User::factory()->withCurrentConsent()->create(['name' => 'Zeta Superadmin', 'phone' => '6280000000001'])->assignRole('superadmin');
});

/** @param array<string, mixed> $properties */
function auditLogRow(string $logName, string $description, array $properties = [], ?User $causer = null, ?string $subjectType = null, ?int $subjectId = null, ?string $at = null): Activity
{
    return Activity::query()->create([
        'log_name' => $logName, 'description' => $description, 'properties' => $properties,
        'causer_type' => $causer?->getMorphClass(), 'causer_id' => $causer?->id,
        'subject_type' => $subjectType, 'subject_id' => $subjectId,
        'created_at' => $at ?? '2026-11-14 02:00:00', 'updated_at' => $at ?? '2026-11-14 02:00:00',
    ]);
}

/** @return array<string, mixed> */
function auditLogProps(Assert $page): array
{
    return $page->toArray()['props'];
}

it('OPS-05, D-218: tamu ke login; pasien dan Admin tanpa cabang 403 tanpa isi log (dokter dan asisten kini boleh dengan lingkup praktik, D-250)', function () {
    auditLogRow('consents', 'publish_consent_text', ['consent_type' => 'privacy_notice', 'version' => 'ISI-LOG-RAHASIA']);
    $actors = [
        User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        User::factory()->withCurrentConsent()->create()->assignRole('admin'),
    ];

    foreach ($actors as $actor) {
        $this->actingAs($actor)->get('/admin/audit-log')->assertForbidden()->assertDontSee('ISI-LOG-RAHASIA');
    }
    auth()->forgetGuards();
    $this->get('/admin/audit-log')->assertRedirect(route('login'));
});

it('OPS-05, D-218, D-244 (P4), D-439, D-555, D-581: Superadmin boleh; pemegang audit-log.view eksplisit tanpa role petugas 403; izin Superadmin dicabut 403 tanpa bypass role', function () {
    $this->actingAs($this->admin)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/audit-log'));

    $granted = User::factory()->withCurrentConsent()->create(); // D-244 (3): non-Admin; Admin tanpa cabang ditolak gerbang (P4).
    $granted->givePermissionTo('audit-log.view');
    $this->actingAs($granted)->get('/admin/audit-log')->assertForbidden();

    Role::findByName('superadmin')->revokePermissionTo('audit-log.view');
    $this->actingAs($this->admin->fresh())->get('/admin/audit-log')->assertForbidden();
});

it('OPS-05, D-218: audit log read-only — satu route GET; ubah/hapus 405; detail berparameter tidak ada; GET tidak menulis log', function () {
    auditLogRow('consents', 'publish_consent_text', ['consent_type' => 'privacy_notice', 'version' => 2]);
    $before = Activity::query()->count();

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.audit-log'));
    expect($routes)->toHaveCount(1)->and($routes->first()->getName())->toBe('admin.audit-log.index')
        ->and($routes->first()->methods())->toBe(['GET', 'HEAD'])
        ->and(route('admin.audit-log.index', absolute: false))->toBe('/admin/audit-log');

    $this->actingAs($this->admin);
    $this->get('/admin/audit-log')->assertOk();
    $id = Activity::query()->value('id');
    $this->getJson('/admin/audit-log/'.$id)->assertNotFound();
    foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
        $this->{$method}('/admin/audit-log')->assertStatus(405);
        $this->{$method}('/admin/audit-log/'.$id)->assertStatus(404);
    }
    expect(Activity::query()->count())->toBe($before)->and(Activity::query()->whereNotNull('updated_at')->where('updated_at', '!=', '2026-11-14 02:00:00')->count())->toBe(0);
});

it('OPS-05, D-218, D-286: kontrak props — urut terbaru (created_at lalu id), bentuk baris, filters, pagination, opsi jenis log', function () {
    $actor = User::factory()->create(['name' => 'Dokter Penguji', 'phone' => '6281300000001']);
    $old = auditLogRow('auth', 'login', ['user_id' => 1, 'result' => 'success', 'method' => 'phone_password'], $actor, at: '2026-11-13 05:00:00');
    $sameTimeA = auditLogRow('schedules', 'update_session', ['doctor_id' => 1], at: '2026-11-14 01:00:00');
    $sameTimeB = auditLogRow('consents', 'publish_consent_text', ['consent_type' => 'privacy_notice', 'version' => 3, 'previous_version' => null],
        $actor, 'App\Models\ConsentText', 7, '2026-11-14 01:00:00');

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/audit-log')->has('logs.data', 3)
        ->where('logs.data.0.id', $sameTimeB->id)->where('logs.data.1.id', $sameTimeA->id)->where('logs.data.2.id', $old->id)
        ->where('logs.data.0', [
            'id' => $sameTimeB->id, 'created_at' => '2026-11-14T01:00:00.000000Z', 'log_name' => 'consents', 'log_label' => 'Teks persetujuan',
            'description' => 'publish_consent_text', 'action_label' => 'Aktifkan teks persetujuan',
            'causer' => ['id' => $actor->id, 'name' => 'Dokter Penguji'], 'subject' => ['type_label' => 'Teks persetujuan', 'id' => 7],
            'detail' => [
                'restricted' => false, 'info' => ['consent_type' => 'privacy_notice', 'version' => 3, 'previous_version' => null],
                'before' => null, 'after' => null, 'changed_fields' => null,
            ],
        ])
        ->where('logs.data.1.causer', null)->where('logs.data.1.subject', null)
        ->where('filters', ['log_name' => null, 'causer' => null, 'date_from' => null, 'date_to' => null])
        ->where('logs.meta.current_page', 1)->where('logs.meta.last_page', 1)->where('logs.meta.per_page', 10)->where('logs.meta.total', 3)->where('logs.meta.from', 1)->where('logs.meta.to', 3)
        ->where('options.log_names', collect([
            'auth' => 'Akun & login', 'treatments' => 'Bank tindakan', 'medical-files' => 'Berkas medis', 'branches' => 'Cabang', 'patients' => 'Data pasien', 'access' => 'Hak akses',
            'medical-edit-rights' => 'Hak ubah rekam medis', 'schedules' => 'Jadwal & sesi', 'tooth-conditions' => 'Kondisi gigi', 'reports' => 'Laporan', 'appointments' => 'Pendaftaran',
            'doctor-settings' => 'Pengaturan dokter', 'system-settings' => 'Pengaturan sistem', 'medical-records' => 'Rekam medis',
            'consents' => 'Teks persetujuan', 'whatsapp' => 'WhatsApp',
        ])->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all())
        ->has('property_labels')->where('property_labels.before', 'Sebelum')->where('property_labels.after', 'Sesudah'));
});

it('OPS-05, D-218, D-286: tanpa log, daftar kosong dan pagination total nol', function () {
    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->has('logs.data', 0)
        ->where('logs.meta.current_page', 1)->where('logs.meta.last_page', 1)->where('logs.meta.per_page', 10)->where('logs.meta.total', 0)->where('logs.meta.from', null)->where('logs.meta.to', null));
});

it('OPS-05, D-218: filter jenis log', function () {
    $auth = auditLogRow('auth', 'login', ['result' => 'success']);
    auditLogRow('access', 'assign_role');
    auditLogRow('reports', 'export_operational_report');

    $this->actingAs($this->admin)->get('/admin/audit-log?log_name=auth')->assertInertia(fn (Assert $page) => $page
        ->has('logs.data', 1)->where('logs.data.0.id', $auth->id)->where('filters.log_name', 'auth'));
});

it('OPS-05, D-218: filter pengguna lewat potongan nama (tanpa huruf besar kecil, tanpa nomor HP, % dan _ literal, anonim tidak ikut)', function () {
    $budi = User::factory()->create(['name' => 'Budi Santoso', 'phone' => '6281234567890']);
    $siti = User::factory()->create(['name' => 'Siti Budiarti', 'phone' => '6281999999999']);
    $andi = User::factory()->create(['name' => 'Andi Wijaya', 'phone' => '6281888888888']);
    $rowBudi = auditLogRow('access', 'assign_role', causer: $budi);
    $rowSiti = auditLogRow('auth', 'login', causer: $siti);
    auditLogRow('access', 'assign_role', causer: $andi);
    auditLogRow('auth', 'login');

    $this->actingAs($this->admin);
    $this->get('/admin/audit-log?causer=bUDi')->assertInertia(fn (Assert $page) => $page->has('logs.data', 2)
        ->where('logs.data.0.id', $rowSiti->id)->where('logs.data.1.id', $rowBudi->id)->where('filters.causer', 'bUDi'));
    foreach (['81234567', '6281234567890', '%', '_', 'Tidak Ada'] as $search) {
        $this->get('/admin/audit-log?'.http_build_query(['causer' => $search]))->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
    }
});

it('OPS-05, D-218: filter rentang tanggal memakai kalender zona klinik (awal inklusif, akhir eksklusif hari berikutnya)', function () {
    config(['clinic.timezone' => 'Asia/Jakarta']);
    $outBefore = auditLogRow('auth', 'login', at: '2026-11-12 16:59:59');
    $inStart = auditLogRow('auth', 'login', at: '2026-11-12 17:00:00');
    $inEnd = auditLogRow('auth', 'login', at: '2026-11-13 16:59:59');
    $outAfter = auditLogRow('auth', 'login', at: '2026-11-13 17:00:00');

    $this->actingAs($this->admin)->get('/admin/audit-log?date_from=2026-11-13&date_to=2026-11-13')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 2)->where('logs.data.0.id', $inEnd->id)->where('logs.data.1.id', $inStart->id)
            ->where('filters', ['log_name' => null, 'causer' => null, 'date_from' => '2026-11-13', 'date_to' => '2026-11-13']));
    $this->get('/admin/audit-log?date_from=2026-11-12&date_to=2026-11-14')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 4)->where('logs.data.0.id', $outAfter->id)->where('logs.data.3.id', $outBefore->id));
});

it('OPS-05, D-218: filter jenis log, pengguna, dan rentang digabung (AND)', function () {
    $budi = User::factory()->create(['name' => 'Budi Santoso']);
    $match = auditLogRow('access', 'assign_role', causer: $budi, at: '2026-11-13 05:00:00');
    auditLogRow('auth', 'login', causer: $budi, at: '2026-11-13 05:00:00');
    auditLogRow('access', 'assign_role', at: '2026-11-13 05:00:00');
    auditLogRow('access', 'assign_role', causer: $budi, at: '2026-11-01 05:00:00');

    $this->actingAs($this->admin)->get('/admin/audit-log?log_name=access&causer=budi&date_from=2026-11-13&date_to=2026-11-13')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.id', $match->id));
});

it('OPS-05, D-49, D-218: parameter filter yang tidak valid ditolak 422 per key', function (array $query, string $errorKey) {
    $this->actingAs($this->admin)->getJson('/admin/audit-log?'.http_build_query($query))
        ->assertUnprocessable()->assertJsonValidationErrors($errorKey);
})->with([
    'jenis log tidak dikenal' => [['log_name' => 'rahasia'], 'log_name'],
    'jenis log larik' => [['log_name' => ['auth']], 'log_name'],
    'pengguna terlalu panjang' => [['causer' => str_repeat('a', 101)], 'causer'],
    'pengguna larik' => [['causer' => ['a']], 'causer'],
    'tanggal mulai tanpa akhir' => [['date_from' => '2026-11-01'], 'date_to'],
    'tanggal akhir tanpa mulai' => [['date_to' => '2026-11-01'], 'date_from'],
    'format tanggal salah' => [['date_from' => '01-11-2026', 'date_to' => '2026-11-02'], 'date_from'],
    'tanggal tidak nyata' => [['date_from' => '2026-02-30', 'date_to' => '2026-03-02'], 'date_from'],
    'akhir sebelum mulai' => [['date_from' => '2026-11-10', 'date_to' => '2026-11-09'], 'date_to'],
    'halaman nol' => [['page' => 0], 'page'],
    'halaman bukan angka' => [['page' => 'dua'], 'page'],
]);

it('OPS-05, D-218: rentang tanggal sangat panjang diterima (tanpa batas maksimum)', function () {
    $this->actingAs($this->admin)->get('/admin/audit-log?date_from=2000-01-01&date_to=2026-11-14')->assertOk();
});

it('OPS-05, D-218, D-286: paginasi 10 per halaman dengan filter terbawa ke halaman berikutnya', function () {
    foreach (range(1, 15) as $minute) {
        auditLogRow('auth', 'login', at: CarbonImmutable::parse('2026-11-13 00:00:00', 'UTC')->addMinutes($minute)->toDateTimeString());
    }
    auditLogRow('access', 'assign_role');
    $newest = Activity::query()->where('log_name', 'auth')->orderByDesc('created_at')->pluck('id')->all();

    $this->actingAs($this->admin)->get('/admin/audit-log?log_name=auth')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 10)->where('logs.data.0.id', $newest[0])->where('logs.data.9.id', $newest[9])
            ->where('logs.meta.current_page', 1)->where('logs.meta.last_page', 2)->where('logs.meta.per_page', 10)->where('logs.meta.total', 15)->where('logs.meta.from', 1)->where('logs.meta.to', 10));
    $this->get('/admin/audit-log?log_name=auth&page=2')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 5)->where('logs.data.0.id', $newest[10])->where('logs.data.4.id', $newest[14])
            ->where('logs.meta.current_page', 2)->where('logs.meta.last_page', 2)->where('logs.meta.per_page', 10)->where('logs.meta.total', 15)->where('logs.meta.from', 11)->where('logs.meta.to', 15));
});

it('D-286: per_page pilihan (20) dipakai; di luar pilihan jatuh ke 10 tanpa galat; bukan bilangan bulat ditolak validasi', function () {
    foreach (range(1, 25) as $minute) {
        auditLogRow('auth', 'login', at: CarbonImmutable::parse('2026-11-13 00:00:00', 'UTC')->addMinutes($minute)->toDateTimeString());
    }

    $this->actingAs($this->admin)->get('/admin/audit-log?per_page=20')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 20)->where('logs.meta.per_page', 20)->where('logs.meta.total', 25)->where('logs.meta.last_page', 2));
    foreach ([3, 51, 0, -1, 99999] as $outside) {
        $this->get('/admin/audit-log?per_page='.$outside)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 10)->where('logs.meta.per_page', 10), "per_page={$outside}");
    }
    foreach (['abc', '10.5'] as $invalid) {
        $this->from('/admin/audit-log')->get('/admin/audit-log?per_page='.$invalid)->assertRedirect('/admin/audit-log')->assertSessionHasErrors('per_page');
    }
});

it('D-265, D-267 (c), D-286: logs berbentuk {data, meta, links} dan tidak ada props pagination atau links di level atas', function () {
    foreach (range(1, 11) as $minute) {
        auditLogRow('auth', 'login', at: CarbonImmutable::parse('2026-11-13 00:00:00', 'UTC')->addMinutes($minute)->toDateTimeString());
    }

    $this->actingAs($this->admin)->get('/admin/audit-log?log_name=auth')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('logs.data', 10)->has('logs.meta')->has('logs.links')
        ->where('logs.links.prev', null)->where('logs.links.next', fn (string $url) => str_contains($url, 'page=2') && str_contains($url, 'log_name=auth'))
        ->missing('pagination')->missing('links'));
});

dataset('log klinis atau pribadi yang dibatasi', [
    'ubah catatan medis (nilai lama/baru disembunyikan, nama field tampil)' => [
        'medical-records', 'save_medical_record',
        ['old' => ['diagnosis' => 'RAHASIA-LAMA'], 'new' => ['diagnosis' => 'RAHASIA-BARU', 'treatment' => 'RAHASIA-TINDAKAN'],
            'version' => 3, 'method' => 'delegation', 'delegation_ids' => [5], 'giver_user_id' => 9],
        ['restricted' => true, 'info' => ['version' => 3, 'method' => 'delegation', 'delegation_ids' => [5], 'giver_user_id' => 9],
            'before' => null, 'after' => null, 'changed_fields' => ['diagnosis', 'treatment']],
    ],
    'ubah catatan medis lewat persetujuan' => [
        'medical-records', 'save_medical_record',
        ['old' => ['summary' => 'RAHASIA-LAMA'], 'new' => ['summary' => 'RAHASIA-BARU'], 'version' => 4, 'method' => 'approval', 'change_request_id' => 11],
        ['restricted' => true, 'info' => ['version' => 4, 'method' => 'approval', 'change_request_id' => 11],
            'before' => null, 'after' => null, 'changed_fields' => ['summary']],
    ],
    'ubah tindak lanjut' => [
        'medical-records', 'save_follow_up',
        ['old' => null, 'new' => ['due_on' => '2026-12-01', 'note' => 'RAHASIA-CATATAN-KONTROL', 'status' => 'planned'], 'method' => 'direct'],
        ['restricted' => true, 'info' => ['method' => 'direct'], 'before' => null, 'after' => null, 'changed_fields' => ['due_on', 'note', 'status']],
    ],
    'ubah odontogram (seluruh entri disembunyikan, tanpa nama field)' => [
        'medical-records', 'save_odontogram',
        ['old' => [['tooth' => 11, 'condition' => 'RAHASIA-KARIES-LAMA']], 'new' => [['tooth' => 12, 'condition' => 'RAHASIA-KARIES-BARU']],
            'method' => 'delegation', 'delegation_ids' => [2], 'giver_user_id' => 8],
        ['restricted' => true, 'info' => ['method' => 'delegation', 'delegation_ids' => [2], 'giver_user_id' => 8],
            'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'ubah visibilitas catatan (boolean bukan isi klinis)' => [
        'medical-records', 'update_medical_record_visibility',
        ['field' => 'diagnosis', 'old' => false, 'new' => true, 'method' => 'direct'],
        ['restricted' => true, 'info' => ['field' => 'diagnosis', 'old' => false, 'new' => true, 'method' => 'direct'],
            'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'tolak permintaan perubahan medis (hanya status)' => [
        'medical-records', 'reject_medical_change_request',
        ['old' => ['status' => 'pending'], 'new' => ['status' => 'rejected'], 'version' => 2, 'method' => 'approval', 'change_request_id' => 3],
        ['restricted' => true, 'info' => ['old' => ['status' => 'pending'], 'new' => ['status' => 'rejected'], 'version' => 2, 'method' => 'approval', 'change_request_id' => 3],
            'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'baca riwayat dokter lain (hanya ID)' => [
        'medical-records', 'view_cross_doctor_history',
        ['patient_id' => 21, 'doctor_ids' => [3, 4], 'sources' => ['visit', 'odontogram_latest']],
        ['restricted' => true, 'info' => ['patient_id' => 21, 'doctor_ids' => [3, 4], 'sources' => ['visit', 'odontogram_latest']],
            'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'cetak ringkasan kunjungan' => [
        'medical-records', 'print_visit_summary', ['patient_id' => 21],
        ['restricted' => true, 'info' => ['patient_id' => 21], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'deskripsi baru di log klinis ditolak otomatis (deny by default)' => [
        'medical-records', 'future_clinical_action', ['patient_id' => 21, 'diagnosis' => 'RAHASIA-MASA-DEPAN'],
        ['restricted' => true, 'info' => [], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'unggah berkas (nama berkas asli disembunyikan)' => [
        'medical-files', 'upload_medical_file', ['visit_id' => 5, 'name' => 'RAHASIA-NAMA-BERKAS.pdf', 'size' => 2048, 'mime_type' => 'application/pdf'],
        ['restricted' => true, 'info' => ['visit_id' => 5, 'size' => 2048, 'mime_type' => 'application/pdf'], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'unduh berkas' => [
        'medical-files', 'download_medical_file', ['visit_id' => 5, 'name' => 'RAHASIA-NAMA-BERKAS.pdf', 'size' => 2048, 'mime_type' => 'image/png'],
        ['restricted' => true, 'info' => ['visit_id' => 5, 'size' => 2048, 'mime_type' => 'image/png'], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'ubah visibilitas berkas' => [
        'medical-files', 'update_medical_file_visibility', ['visit_id' => 5, 'name' => 'RAHASIA-NAMA-BERKAS.pdf', 'old' => false, 'new' => true],
        ['restricted' => true, 'info' => ['visit_id' => 5, 'old' => false, 'new' => true], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'ubah identitas pasien (NIK, alamat disembunyikan; nama kolom tampil)' => [
        'patients', 'update_patient_identity',
        ['before' => ['nik' => 'RAHASIA-NIK-LAMA'], 'after' => ['nik' => 'RAHASIA-NIK-BARU', 'address' => 'RAHASIA-ALAMAT', 'birth_date' => '1990-01-01', 'gender' => 'female']],
        ['restricted' => true, 'info' => [], 'before' => null, 'after' => null, 'changed_fields' => ['address', 'birth_date', 'gender', 'nik']],
    ],
    'ubah identitas pasien dengan penanda nomor HP berubah (D-668: nomor tidak disimpan, hanya penanda)' => [
        'patients', 'update_patient_identity',
        ['before' => ['address' => 'RAHASIA-ALAMAT-LAMA'], 'after' => ['address' => 'RAHASIA-ALAMAT'], 'phone_changed' => true],
        ['restricted' => true, 'info' => ['phone_changed' => true], 'before' => null, 'after' => null, 'changed_fields' => ['address']],
    ],
    'ubah jenis gigi pasien (D-601: kelompok medical-records, isi tersembunyi penuh)' => [
        'medical-records', 'update_patient_dentition', ['old' => 'RAHASIA-LAMA', 'new' => 'RAHASIA-BARU', 'visit_id' => 12],
        ['restricted' => true, 'info' => [], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
]);

it('NFR-15, OPS-05, D-218 (K1/K4/K5): log klinis dan data pribadi hanya metadata — nilai tidak pernah ada di props', function (string $logName, string $description, array $properties, array $detail) {
    auditLogRow($logName, $description, $properties, subjectType: 'App\Models\Visit', subjectId: 12);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(function (Assert $page) use ($detail) {
        $page->where('logs.data.0.detail', $detail);
        expect(json_encode(auditLogProps($page)))->not->toContain('RAHASIA')->not->toContain('RAHASIA-');
    });
})->with('log klinis atau pribadi yang dibatasi');

it('NFR-15, D-218 (K1/K6), D-439, D-555, D-581: nilai klinis tetap tersembunyi walau Superadmin juga punya izin klinis; pemegang izin langsung tanpa role petugas 403', function () {
    auditLogRow('medical-records', 'save_medical_record', ['old' => ['diagnosis' => 'RAHASIA-LAMA'], 'new' => ['diagnosis' => 'RAHASIA-BARU'], 'version' => 2, 'method' => 'direct'],
        subjectType: 'App\Models\MedicalRecord', subjectId: 3);
    $this->admin->givePermissionTo(['medical-records.view', 'medical-records.edit']);
    $assistantWithBoth = User::factory()->withCurrentConsent()->create(); // D-244 (3): non-Admin (Admin tanpa cabang ditolak gerbang).
    $assistantWithBoth->givePermissionTo(['audit-log.view', 'medical-records.view']);

    foreach ([$this->admin] as $viewer) {
        $this->actingAs($viewer)->get('/admin/audit-log')->assertOk()->assertInertia(function (Assert $page) {
            $page->where('logs.data.0.detail.changed_fields', ['diagnosis'])->where('logs.data.0.detail.restricted', true);
            expect(json_encode(auditLogProps($page)))->not->toContain('RAHASIA');
        });
    }
    $this->actingAs($assistantWithBoth)->get('/admin/audit-log')->assertForbidden();
});

dataset('log non-klinis dengan detail sebelum dan sesudah', [
    'ubah role dan izin' => [
        'access', 'update_user_access',
        ['giver_user_id' => 1, 'receiver_user_id' => 2, 'scope' => ['assignment_ids' => []],
            'before' => ['roles' => ['assistant'], 'permissions' => []], 'after' => ['roles' => ['admin'], 'permissions' => ['reports.view']]],
        ['restricted' => false, 'info' => ['giver_user_id' => 1, 'receiver_user_id' => 2, 'scope' => ['assignment_ids' => []]],
            'before' => ['roles' => ['assistant'], 'permissions' => []], 'after' => ['roles' => ['admin'], 'permissions' => ['reports.view']], 'changed_fields' => null],
    ],
    'ubah sesi' => [
        'schedules', 'update_session',
        ['doctor_id' => 4, 'branch_id' => 2, 'before' => ['capacity' => 10, 'state' => 'open'], 'after' => ['capacity' => 8, 'state' => 'open'], 'affected_appointment_ids' => [7, 8]],
        ['restricted' => false, 'info' => ['doctor_id' => 4, 'branch_id' => 2, 'affected_appointment_ids' => [7, 8]],
            'before' => ['capacity' => 10, 'state' => 'open'], 'after' => ['capacity' => 8, 'state' => 'open'], 'changed_fields' => null],
    ],
    'ubah pengaturan sistem' => [
        'system-settings', 'update_system_setting',
        ['key' => 'default_capacity', 'before' => ['value' => 10], 'after' => ['value' => 12]],
        ['restricted' => false, 'info' => ['key' => 'default_capacity'], 'before' => ['value' => 10], 'after' => ['value' => 12], 'changed_fields' => null],
    ],
    'ubah Kontak bantuan (D-617: daftar kunci tampil, tanpa nomor)' => [
        'system-settings', 'update_system_setting',
        ['keys' => ['help_contact_phone', 'help_contact_hours']],
        ['restricted' => false, 'info' => ['keys' => ['help_contact_phone', 'help_contact_hours']], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'ubah cabang dengan penanda nomor kontak (D-617)' => [
        'branches', 'update_branch',
        ['branch_id' => 3, 'before' => ['name' => 'Cabang A'], 'after' => ['name' => 'Cabang A'], 'contact_phone_changed' => true],
        ['restricted' => false, 'info' => ['branch_id' => 3, 'contact_phone_changed' => true],
            'before' => ['name' => 'Cabang A'], 'after' => ['name' => 'Cabang A'], 'changed_fields' => null],
    ],
    'ubah kondisi gigi' => [
        'tooth-conditions', 'update_tooth_condition',
        ['code' => 'caries', 'before' => ['label' => 'Karies'], 'after' => ['label' => 'Karies gigi']],
        ['restricted' => false, 'info' => ['code' => 'caries'], 'before' => ['label' => 'Karies'], 'after' => ['label' => 'Karies gigi'], 'changed_fields' => null],
    ],
    'ubah toleransi dokter' => [
        'doctor-settings', 'update_late_tolerance',
        ['doctor_id' => 4, 'before' => ['late_after_minutes' => 10], 'after' => ['late_after_minutes' => 15]],
        ['restricted' => false, 'info' => ['doctor_id' => 4], 'before' => ['late_after_minutes' => 10], 'after' => ['late_after_minutes' => 15], 'changed_fields' => null],
    ],
    'batalkan pendaftaran (alasan tampil, K2)' => [
        'appointments', 'cancel_appointment',
        ['source' => 'online', 'appointment_session_id' => 9, 'before' => ['status' => 'registered'], 'after' => ['status' => 'cancelled'],
            'cancellation_reason' => 'Pasien meminta batal karena sakit', 'method' => 'staff'],
        ['restricted' => false, 'info' => ['source' => 'online', 'appointment_session_id' => 9, 'method' => 'staff', 'cancellation_reason' => 'Pasien meminta batal karena sakit'],
            'before' => ['status' => 'registered'], 'after' => ['status' => 'cancelled'], 'changed_fields' => null],
    ],
    'pindah pasien ke akun lain (alasan tampil, K2)' => [
        'patients', 'move_patient_to_account',
        ['before' => ['account_user_id' => 1, 'relationship_to_account' => 'child'], 'after' => ['account_user_id' => 2, 'relationship_to_account' => 'self'], 'reason' => 'Anak sudah dewasa'],
        ['restricted' => false, 'info' => ['reason' => 'Anak sudah dewasa'],
            'before' => ['account_user_id' => 1, 'relationship_to_account' => 'child'], 'after' => ['account_user_id' => 2, 'relationship_to_account' => 'self'], 'changed_fields' => null],
    ],
    'buat kode reset manual (cara verifikasi dan alasan tampil, K3)' => [
        'auth', 'issue_manual_password_reset',
        ['user_id' => 5, 'result' => 'issued', 'method' => 'manual_code', 'verification_method' => 'KTP dicocokkan di loket', 'reason' => 'Lupa password'],
        ['restricted' => false, 'info' => ['user_id' => 5, 'result' => 'issued', 'method' => 'manual_code', 'verification_method' => 'KTP dicocokkan di loket', 'reason' => 'Lupa password'],
            'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'login gagal' => [
        'auth', 'login', ['user_id' => null, 'result' => 'failed', 'method' => 'phone_password'],
        ['restricted' => false, 'info' => ['user_id' => null, 'result' => 'failed', 'method' => 'phone_password'], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'ekspor laporan' => [
        'reports', 'export_operational_report',
        ['filters' => ['period' => 'week', 'date_from' => '2026-11-09', 'date_to' => '2026-11-15'], 'format' => 'pdf', 'includes_treatments' => false],
        ['restricted' => false, 'info' => ['filters' => ['period' => 'week', 'date_from' => '2026-11-09', 'date_to' => '2026-11-15'], 'format' => 'pdf', 'includes_treatments' => false],
            'before' => null, 'after' => null, 'changed_fields' => null],
    ],
    'pairing ulang WhatsApp' => [
        'whatsapp', 'reset_whatsapp_pairing', ['result' => 'failed', 'device_unlinked' => null, 'error_code' => 'SERVICE_DOWN'],
        ['restricted' => false, 'info' => ['result' => 'failed', 'device_unlinked' => null, 'error_code' => 'SERVICE_DOWN'], 'before' => null, 'after' => null, 'changed_fields' => null],
    ],
]);

it('OPS-05, D-218: log non-klinis menampilkan detail sebelum dan sesudah serta properti whitelist', function (string $logName, string $description, array $properties, array $detail) {
    auditLogRow($logName, $description, $properties);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->where('logs.data.0.detail', $detail));
})->with('log non-klinis dengan detail sebelum dan sesudah');

it('D-612, D-617: nomor kontak tidak pernah tampil; kunci tak terdaftar dibuang; keys hanya lolos di pengaturan sistem selain masa simpan', function () {
    auditLogRow('branches', 'update_branch', ['branch_id' => 3, 'contact_phone' => '6281200000001', 'contact_phone_changed' => true, 'keys' => ['x']], at: '2026-11-14 02:00:00');
    auditLogRow('system-settings', 'update_system_setting', ['keys' => ['help_contact_phone'], 'help_contact_phone' => '6281200000002', 'contact_phone_changed' => true], at: '2026-11-14 02:00:01');
    auditLogRow('system-settings', 'update_audit_retention', ['key' => 'retention', 'log_name' => 'auth', 'keys' => ['x']], at: '2026-11-14 02:00:02');

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(function (Assert $page) {
        expect(json_encode(auditLogProps($page)))->not->toContain('6281200000001')->not->toContain('6281200000002');
        $page->where('logs.data.0.detail.info', ['key' => 'retention', 'log_name' => 'auth'])
            ->where('logs.data.1.detail.info', ['keys' => ['help_contact_phone']])
            ->where('logs.data.2.detail.info', ['branch_id' => 3, 'contact_phone_changed' => true]);
    });
});

it('D-617: label Indonesia untuk penanda audit Kontak bantuan dan nomor kontak cabang', function () {
    auditLogRow('system-settings', 'update_system_setting', ['keys' => ['help_contact_hours']]);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page
        ->where('property_labels.keys', 'Pengaturan yang berubah')->where('property_labels.contact_phone_changed', 'Nomor kontak cabang berubah'));
});

it('D-668: label Indonesia untuk penanda audit nomor HP anggota berubah', function () {
    auditLogRow('patients', 'update_patient_identity', ['before' => [], 'after' => [], 'phone_changed' => true]);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page
        ->where('property_labels.phone_changed', 'Nomor HP berubah')
        ->where('logs.data.0.detail.info', ['phone_changed' => true])->where('logs.data.0.detail.restricted', true));
});

it('NFR-15, D-218: password, OTP, token, kode, dan hash tidak pernah tampil — kunci tak terdaftar, penyapu rekursif, log asing', function () {
    $secrets = ['SECRET-PASSWORD', 'SECRET-OTP', 'SECRET-TOKEN', 'SECRET-KODE', 'SECRET-HASH', 'SECRET-DALAM', 'SECRET-MASA-DEPAN'];
    auditLogRow('auth', 'reset_password', [
        'user_id' => 5, 'result' => 'success', 'method' => 'whatsapp_otp',
        'password' => $secrets[0], 'otp' => $secrets[1], 'reset_token' => $secrets[2], 'code' => $secrets[3], 'code_hash' => $secrets[4],
    ]);
    auditLogRow('access', 'update_user_access', [
        'giver_user_id' => 1, 'receiver_user_id' => 2, 'scope' => ['assignment_ids' => [], 'Reset_Token' => $secrets[2]],
        'before' => ['roles' => [], 'password_hash' => $secrets[4]], 'after' => ['roles' => ['admin'], 'nested' => ['OTP_Code' => $secrets[1], 'secret' => $secrets[5], 'ok' => 'tampil']],
    ]);
    auditLogRow('log-masa-depan', 'aksi_masa_depan', ['password' => $secrets[6], 'user_id' => 1]);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(function (Assert $page) {
        $json = json_encode(auditLogProps($page));
        expect($json)->not->toContain('SECRET-')
            ->and($json)->toContain('tampil');
        $page->where('logs.data.0.detail.info', [])->where('logs.data.0.log_label', 'log-masa-depan')->where('logs.data.0.action_label', 'aksi_masa_depan')
            ->where('logs.data.1.detail.info', ['giver_user_id' => 1, 'receiver_user_id' => 2, 'scope' => ['assignment_ids' => []]])
            ->where('logs.data.1.detail.before', ['roles' => []])
            ->where('logs.data.1.detail.after', ['roles' => ['admin'], 'nested' => ['ok' => 'tampil']])
            ->where('logs.data.2.detail.info', ['user_id' => 5, 'result' => 'success', 'method' => 'whatsapp_otp']);
    });
});

it('OPS-05, D-218: nama pelaku dari akun (tanpa HP/role); pelaku bukan akun atau hilang jadi null; objek hanya tipe berlabel dan ID', function () {
    $actor = User::factory()->create(['name' => 'Asisten Penguji', 'phone' => '6281777777777']);
    auditLogRow('access', 'assign_role', causer: $actor, subjectType: 'App\Models\User', subjectId: $actor->id);
    $orphan = auditLogRow('access', 'assign_role', subjectType: 'Kelas\Asing\Model', subjectId: 99);
    $orphan->update(['causer_type' => 'Kelas\Asing\Pelaku', 'causer_id' => 5]);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(function (Assert $page) use ($actor) {
        $page->where('logs.data.1.causer', ['id' => $actor->id, 'name' => 'Asisten Penguji'])
            ->where('logs.data.1.subject', ['type_label' => 'Akun', 'id' => $actor->id])
            ->where('logs.data.0.causer', null)->where('logs.data.0.subject', ['type_label' => 'Objek lain', 'id' => 99]);
        expect(json_encode(auditLogProps($page)))->not->toContain('6281777777777')->not->toContain('App\\\\Models')->not->toContain('Kelas');
    });
});

it('OPS-05, D-218: label Indonesia untuk jenis objek umum dan cadangan bila tidak dikenal', function (string $class, string $label) {
    auditLogRow('access', 'assign_role', subjectType: $class, subjectId: 1);

    $this->actingAs($this->admin)->get('/admin/audit-log')->assertInertia(fn (Assert $page) => $page->where('logs.data.0.subject.type_label', $label));
})->with([
    ['App\Models\Patient', 'Pasien'], ['App\Models\Doctor', 'Dokter'], ['App\Models\Appointment', 'Pendaftaran'],
    ['App\Models\AppointmentSession', 'Sesi'], ['App\Models\PracticeSchedule', 'Jadwal praktik'], ['App\Models\ScheduleException', 'Pengecualian jadwal'],
    ['App\Models\Visit', 'Kunjungan'], ['App\Models\MedicalRecord', 'Catatan medis'], ['App\Models\FollowUp', 'Tindak lanjut'],
    ['App\Models\MedicalChangeRequest', 'Permintaan perubahan medis'], ['Spatie\MediaLibrary\MediaCollections\Models\Media', 'Berkas medis'],
    ['App\Models\DoctorAssistantInvite', 'Undangan asisten'], ['App\Models\DoctorAssistantAssignment', 'Penugasan asisten'],
    ['App\Models\MedicalEditDelegation', 'Delegasi edit'], ['App\Models\MedicalEditDelegationRequest', 'Permintaan delegasi'],
    ['App\Models\ConsentText', 'Teks persetujuan'], ['App\Models\ToothCondition', 'Kondisi gigi'],
]);

it('OPS-05, D-218: setiap description literal yang ditulis aplikasi punya label aksi Indonesia', function () {
    $descriptions = ['move_patient_to_account', 'link_patient_to_account'];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'))) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        foreach (file($file->getPathname()) ?: [] as $line) {
            if (preg_match('/->log\((.*)\)/', $line, $call) === 1 && preg_match_all("/'([a-z_]+)'/", $call[1], $quoted) > 0) {
                array_push($descriptions, ...$quoted[1]);
            }
        }
    }
    $descriptions = array_unique($descriptions);
    $labels = trans('audit-log.actions');

    expect($descriptions)->toContain('login', 'save_medical_record', 'publish_consent_text', 'update_user_access')
        ->and(array_values(array_diff($descriptions, array_keys($labels))))->toBe([]);
});

it('OPS-05, D-218: setiap log_name yang ditulis aplikasi punya label jenis log', function () {
    $names = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'))) as $file) {
        if ($file->getExtension() === 'php' && preg_match_all("/activity\('([a-z-]+)'\)/", (string) file_get_contents($file->getPathname()), $found) > 0) {
            array_push($names, ...$found[1]);
        }
    }
    $names = array_values(array_unique($names));
    sort($names);

    // D-241 (OQ-31), D-600, D-1001: 16 jenis log (termasuk Hak ubah rekam medis dan Bank tindakan)
    expect($names)->toHaveCount(16)->and(array_values(array_diff($names, array_keys(trans('audit-log.logs')))))->toBe([]);
});

it('OPS-05, D-218: jumlah query tetap saat log bertambah (tanpa N+1; subjek tidak dimuat)', function () {
    $count = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get('/admin/audit-log')->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        return [
            $queries->count(), $queries->filter(fn (string $q) => str_contains($q, 'from `activity_log`'))->count(),
            $queries->filter(fn (string $q) => str_contains($q, 'from `users`'))->count(),
            $queries->filter(fn (string $q) => str_contains($q, 'from `visits`') || str_contains($q, 'from `patients`'))->count(),
        ];
    };
    $actor = User::factory()->create();
    auditLogRow('medical-records', 'print_visit_summary', ['patient_id' => 1], $actor, 'App\Models\Visit', 1);
    $count(); // pemanasan: cache izin/peran Spatie dimuat pada request pertama
    $few = $count();
    foreach (range(2, 20) as $i) {
        auditLogRow('medical-records', 'print_visit_summary', ['patient_id' => $i], User::factory()->create(), 'App\Models\Visit', $i);
    }
    $many = $count();

    expect($many)->toBe($few)->and($many[1])->toBeLessThanOrEqual(2)->and($many[2])->toBeLessThanOrEqual(1)->and($many[3])->toBe(0);
});

it('D-825, PK-44.13 (penjaga, hijau sejak awal): "Pengiriman WhatsApp" bukan kelompok catatan aktivitas, jadi filter Jenis log tetap 16 kelompok dan ?log_name=whatsapp-deliveries ditolak 422 (domains/10-reports-audit/spec.md §4.4, §6.1)', function () {
    $this->actingAs($this->admin)->get('/admin/audit-log')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('options.log_names', 16)
        ->where('options.log_names', fn ($options) => ! collect($options)->pluck('value')->contains('whatsapp-deliveries')
            && ! collect($options)->pluck('label')->contains('Pengiriman WhatsApp')));

    $this->actingAs($this->admin)->getJson('/admin/audit-log?log_name=whatsapp-deliveries')
        ->assertUnprocessable()->assertJsonValidationErrors(['log_name']);
});

it('D-1030, NFR-15: simpan yang hanya mengubah pilihan tindakan menampilkan nama bagiannya, tanpa nama tindakan', function () {
    $doctorUser = User::factory()->doctor()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $doctorUser->doctor()->sole()->id]);
    $visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $treatment = Treatment::factory()->create(['name' => 'RAHASIA-TINDAKAN']);
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'version' => 1]);
    app(SaveMedicalRecord::class)->handle($visit, ['treatment_ids' => [$treatment->id]], $doctorUser, 1);

    $this->actingAs($this->admin)->get('/admin/audit-log?log_name=medical-records')->assertOk()->assertInertia(function (Assert $page) {
        $page->has('logs.data', 1)->where('logs.data.0.description', 'save_medical_record')
            ->where('logs.data.0.detail.changed_fields', ['treatment_choices'])
            ->where('logs.data.0.detail.restricted', true)
            ->where('property_labels.treatment_choices', 'Pilihan tindakan');
        expect(json_encode(auditLogProps($page)))->not->toContain('RAHASIA');
    });
});
