<?php

use App\Actions\Reports\BuildOperationalReport;
use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayAction;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\Patient;
use App\Models\SessionDelayHistory;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

// REPORT-06/10, TC-35 (bagian ekspor), DL-19, DL-32, D-208, D-209, D-211: ekspor PDF/XLSX/CSV sinkron dengan angka dan filter yang sama
// dengan halaman; harapan diambil dari dokumen dan fixture, bukan dari kode. Isi PDF dibuktikan lewat view (pola D-193), CSV/XLSX diparse.
beforeEach(function () {
    // 2036-11-10 Senin 08.00 zona klinik (Asia/Jakarta).
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:00:00', 'UTC'));
    $this->withoutVite();
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $this->doctor = $this->staff->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang B']);
    $this->practice = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->foreign = DoctorBranch::factory()->create();
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create()->assignRole('assistant');
    $this->superadmin = User::factory()->withCurrentConsent()->create(['name' => 'Super Admin'])->assignRole('superadmin');
    $this->appointment = function (string $startsAt, array $attributes = [], ?DoctorBranch $practice = null): Appointment {
        $practice ??= $this->practice;
        $session = AppointmentSession::query()->where('doctor_id', $practice->doctor_id)->where('starts_at', $startsAt)->first()
            ?? AppointmentSession::factory()->create(['doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
                'starts_at' => $startsAt, 'ends_at' => CarbonImmutable::parse($startsAt, 'UTC')->addHour()]);

        return Appointment::factory()->registered()->for($session, 'session')->create([
            'status' => AppointmentStatus::Completed, 'queue_number' => $session->appointments()->count() + 1, ...$attributes,
        ]);
    };
    // D-1031: `$choice` = nama tindakan bank yang dipilih (null = tanpa pilihan); `$note` = tulisan bebas pada kolom tindakan.
    $this->completedVisit = function (string $startsAt, ?string $choice, array $appointment = [], ?DoctorBranch $practice = null, string $note = 'Tulisan Tindakan Rahasia'): Visit {
        $visit = Visit::factory()->for(($this->appointment)($startsAt, $appointment, $practice))->create(['started_at' => now()->subHour(), 'finished_at' => now()]);
        $record = MedicalRecord::factory()->for($visit)->create(['treatment' => $note, 'complaint' => 'Keluhan Rahasia', 'findings' => 'Hasil Rahasia',
            'diagnosis' => 'Diagnosis Rahasia', 'medication' => 'Resep Rahasia', 'summary' => 'Ringkasan Rahasia',
            'recommendation' => 'Rekomendasi Rahasia', 'internal_note' => 'Catatan Internal Rahasia']);
        if ($choice !== null) {
            $treatment = Treatment::query()->where('name', $choice)->first() ?? Treatment::factory()->create(['name' => $choice]);
            MedicalRecordTreatment::factory()->create(['medical_record_id' => $record->id, 'treatment_id' => $treatment->id]);
        }

        return $visit;
    };
    // Fixture dokumen: Terdaftar 6 (3 selesai + 1 tidak hadir + 1 terdaftar + 1 terlambat), Selesai 3, Dibatalkan 1, Terlambat 1, Tidak Hadir 1.
    $this->secretPatient = Patient::factory()->create(['name' => 'Pasien Rahasia Satu']);
    ($this->completedVisit)('2036-11-10 02:00:00', 'Tambal', ['patient_id' => $this->secretPatient->id]);
    ($this->completedVisit)('2036-11-10 03:00:00', 'Tambal');
    ($this->completedVisit)('2036-11-10 04:00:00', 'Cabut gigi');
    ($this->appointment)('2036-11-10 05:00:00', ['status' => AppointmentStatus::Cancelled, 'source' => 'offline']);
    ($this->appointment)('2036-11-10 05:00:00', ['status' => AppointmentStatus::NoShow]);
    ($this->appointment)('2036-11-10 05:00:00', ['status' => AppointmentStatus::Registered]);
    AppointmentEvent::factory()->for(($this->appointment)('2036-11-10 05:00:00', ['status' => AppointmentStatus::Late]))->create(['to_status' => AppointmentStatus::Late]);
    // Query halaman yang sama dengan filter bawaan (minggu ini).
    $this->query = ['date_from' => '2036-11-10', 'date_to' => '2036-11-16'];
    $this->export = fn (User $actor, string $format = 'csv', array $query = []) => $this->actingAs($actor)
        ->get(route('staff.reports.export', ['format' => $format, ...$query]));
    $this->rowsOf = fn (array $rows): array => array_map(fn (array $row): array => array_map(fn (mixed $cell): string => (string) ($cell ?? ''), $row), $rows);
    $this->csvRows = function (string $content): array {
        expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue();
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, substr($content, 3));
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, null, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return ($this->rowsOf)($rows);
    };
    $this->xlsxSheet = function (string $content) {
        $path = storage_path('framework/testing/'.fake()->uuid().'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $content);
        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            File::delete($path);
        }
    };
    $this->xlsxRows = fn (string $content): array => ($this->rowsOf)(($this->xlsxSheet)($content)->toArray(null, false, false));
    $this->captured = null;
    View::composer('pdf.operational-report', function ($view): void {
        $this->captured = $view->getData();
    });
    // Harapan fixture dokumen (REPORT-04/05, DL-44, D-208) untuk dokter pemilik tanpa filter lain.
    $this->expected = fn (string $createdBy = 'Rina Wijaya', bool $treatments = true): array => ($this->rowsOf)([
        ['Bagian', 'Keterangan', 'Nilai'],
        ['Filter', 'Tanggal mulai', 'Senin, 10 November 2036'],
        ['Filter', 'Tanggal akhir', 'Minggu, 16 November 2036'],
        ['Filter', 'Cabang', 'Semua cabang'],
        ['Filter', 'Dokter', 'Semua dokter'],
        ['Filter', 'Status', 'Semua status'],
        ['Filter', 'Sumber', 'Semua sumber'],
        ['Filter', 'Zona waktu', 'Asia/Jakarta'],
        ['Filter', 'Dibuat oleh', $createdBy],
        ['Filter', 'Dibuat pada', 'Senin, 10 November 2036 08.00 WIB'],
        ['Ringkasan', 'Terdaftar', 6], ['Ringkasan', 'Selesai', 3], ['Ringkasan', 'Dibatalkan', 1], ['Ringkasan', 'Terlambat', 1],
        ['Ringkasan', 'Tidak Hadir', 1], ['Ringkasan', 'Pasien baru', 3], ['Ringkasan', 'Kunjungan ulang', 0],
        // D-763, D-764: kunjungan fixture berjalan 00.00–01.00 UTC (60 menit), dimulai sebelum `ends_at` semua sesi.
        ['Ringkasan', 'Rata-rata lama pemeriksaan', '60 menit'], ['Ringkasan', 'Diperiksa setelah jam praktik', 0],
        // D-770: fixture tanpa tanda jadwal mundur → hitungan "0" dan rata-rata "—".
        ['Ringkasan', 'Sesi jadwal mundur', 0], ['Ringkasan', 'Rata-rata jadwal mundur', '—'],
        ['Kunjungan per dokter', 'drg. Rina', 3],
        ['Kunjungan per cabang', 'Cabang B', 3],
        ...($treatments ? [['Tindakan terbanyak', 'Tambal', 2], ['Tindakan terbanyak', 'Cabut gigi', 1]] : []),
    ]);
    $this->logs = fn () => Activity::query()->where('log_name', 'reports')->orderBy('id')->get();
    $this->treatmentRows = fn (array $rows): array => array_values(array_filter($rows, fn (array $row): bool => $row[0] === 'Tindakan terbanyak'));
});

it('REPORT-06, D-211 (e): tiga format mengunduh berkas bernama rentang, tipe isi tepat, attachment tanpa cache', function (string $format, string $contentType, string $magic) {
    $response = ($this->export)($this->staff, $format, $this->query)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe($contentType)
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=laporan-operasional-2036-11-10-2036-11-16.'.$format)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(str_starts_with($response->getContent(), $magic))->toBeTrue()
        ->and($response->headers->get('Content-Disposition'))->not->toContain('Rina')->not->toContain('Cabang');
})->with([
    'pdf' => ['pdf', 'application/pdf', '%PDF'],
    'xlsx' => ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'PK'],
    'csv' => ['csv', 'text/csv; charset=UTF-8', "\xEF\xBB\xBF"],
]);

it('REPORT-06, TC-35, D-211 (b)(e): CSV bertitik koma dan BOM berisi tabel datar Bagian/Keterangan/Nilai persis fixture, sama dengan Action', function () {
    $rows = ($this->csvRows)(($this->export)($this->staff, 'csv', $this->query)->assertOk()->getContent());

    expect($rows)->toBe(($this->expected)());
    // Angka ekspor = angka layar: sama dengan hasil Action untuk filter yang sama (REPORT-06, domains/10-reports-audit/ui.md §2.1).
    $report = app(BuildOperationalReport::class)->handle([...$this->query, 'period' => 'week', 'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null], $this->staff);
    $counts = $report['counts'];
    expect(array_slice($rows, 10, 7))->toBe(($this->rowsOf)([
        ['Ringkasan', 'Terdaftar', $counts['registered']], ['Ringkasan', 'Selesai', $counts['completed']], ['Ringkasan', 'Dibatalkan', $counts['cancelled']],
        ['Ringkasan', 'Terlambat', $counts['ever_late']], ['Ringkasan', 'Tidak Hadir', $counts['no_show']],
        ['Ringkasan', 'Pasien baru', $counts['new_patients']], ['Ringkasan', 'Kunjungan ulang', $counts['returning_patients']],
    ]));
});

it('REPORT-06, TC-35, D-211 (b): XLSX berisi tabel yang sama dengan CSV, angka sebagai bilangan, tanpa status_counts', function () {
    $content = ($this->export)($this->staff, 'xlsx', $this->query)->assertOk()->getContent();
    $sheet = ($this->xlsxSheet)($content);
    $rows = ($this->rowsOf)($sheet->toArray(null, false, false));

    expect($rows)->toBe(($this->expected)())->and($sheet->getCell('C11')->getValue())->toBeInt()->toBe(6)
        ->and(collect($rows)->flatten()->contains('Menunggu Persetujuan'))->toBeFalse();
});

it('REPORT-06, D-211 (f): PDF memakai view dengan bagian yang sama, judul, penanda internal, angka, catatan kunjungan selesai dan kaki', function () {
    $response = ($this->export)($this->staff, 'pdf', $this->query)->assertOk();

    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
    $sections = collect($this->captured['sections']);
    expect($sections->pluck('title')->all())->toBe(['Filter', 'Ringkasan', 'Kunjungan per dokter', 'Kunjungan per cabang', 'Tindakan terbanyak'])
        ->and($sections->firstWhere('title', 'Ringkasan')['rows'][0])->toBe(['Terdaftar', 6]);
    $this->view('pdf.operational-report', $this->captured)
        ->assertSeeInOrder(['Laporan Operasional', 'Dokumen internal klinik', 'Filter', 'Tanggal mulai', 'Senin, 10 November 2036', 'Tanggal akhir', 'Minggu, 16 November 2036',
            'Cabang', 'Semua cabang', 'Zona waktu', 'Asia/Jakarta', 'Ringkasan', 'Terdaftar', '6', 'Selesai', '3', 'Dibatalkan', '1', 'Terlambat', '1', 'Tidak Hadir', '1',
            'Pasien baru', '3', 'Kunjungan ulang', '0', 'Kunjungan per dokter', 'drg. Rina', '3', 'Kunjungan per cabang', 'Cabang B', '3', 'Tindakan terbanyak', 'Tambal', '2', 'Cabut gigi', '1'])
        ->assertSee('Dihitung dari kunjungan yang selesai.')
        ->assertSee('Dibuat oleh Rina Wijaya pada Senin, 10 November 2036 08.00 WIB');
});

it('REPORT-06, design/05-ux-writing.md §15.3, D-211 (f): PDF memberi pemisah ribuan titik, angka rata kanan dan baris kosong bertuliskan alasannya', function () {
    $this->view('pdf.operational-report', ['sections' => [
        ['title' => 'Ringkasan', 'rows' => [['Terdaftar', 1250]]],
        ['title' => 'Kunjungan per dokter', 'rows' => [['Belum ada kunjungan selesai pada rentang ini.', null]]],
    ], 'created_by' => 'Rina Wijaya', 'created_at' => 'Senin, 10 November 2036 08.00 WIB'])
        ->assertSee('1.250')->assertSee('text-align: right', false)->assertSee('Belum ada kunjungan selesai pada rentang ini.');
});

it('REPORT-03/06, D-211: filter query diteruskan ke Action, nama filter tertulis dan hanya angka terfilter yang diekspor', function () {
    $query = [...$this->query, 'branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'status' => 'cancelled', 'source' => 'offline'];
    $rows = ($this->csvRows)(($this->export)($this->staff, 'csv', $query)->assertOk()->getContent());

    expect(array_slice($rows, 3, 4))->toBe(($this->rowsOf)([['Filter', 'Cabang', 'Cabang B'], ['Filter', 'Dokter', 'drg. Rina'], ['Filter', 'Status', 'Dibatalkan'], ['Filter', 'Sumber', 'Langsung (petugas)']]))
        ->and(array_slice($rows, 10, 7))->toBe(($this->rowsOf)([['Ringkasan', 'Terdaftar', 0], ['Ringkasan', 'Selesai', 0], ['Ringkasan', 'Dibatalkan', 1], ['Ringkasan', 'Terlambat', 0],
            ['Ringkasan', 'Tidak Hadir', 0], ['Ringkasan', 'Pasien baru', 0], ['Ringkasan', 'Kunjungan ulang', 0]]))
        ->and(array_slice($rows, 17, 2))->toBe(($this->rowsOf)([['Ringkasan', 'Rata-rata lama pemeriksaan', '—'], ['Ringkasan', 'Diperiksa setelah jam praktik', 0]]))
        ->and(array_slice($rows, 19, 2))->toBe(($this->rowsOf)([['Ringkasan', 'Sesi jadwal mundur', 0], ['Ringkasan', 'Rata-rata jadwal mundur', '—']]))
        ->and(array_slice($rows, 21))->toBe(($this->rowsOf)([['Kunjungan per dokter', 'Belum ada kunjungan selesai pada rentang ini.', null],
            ['Kunjungan per cabang', 'Belum ada kunjungan selesai pada rentang ini.', null], ['Tindakan terbanyak', 'Tidak ada data', null]]));
});

it('REPORT-03/07, D-211: tanpa tanggal memakai Minggu ini zona klinik dan period day/month memilih rentang bawaan seperti halaman', function () {
    $week = ($this->csvRows)(($this->export)($this->staff, 'csv')->assertOk()->getContent());
    $day = ($this->csvRows)(($this->export)($this->staff, 'csv', ['period' => 'day'])->assertOk()->getContent());
    $month = ($this->csvRows)(($this->export)($this->staff, 'csv', ['period' => 'month'])->assertOk()->getContent());

    expect(array_slice($week, 1, 2))->toBe(array_slice(($this->expected)(), 1, 2))
        ->and(array_slice($day, 1, 2))->toBe(($this->rowsOf)([['Filter', 'Tanggal mulai', 'Senin, 10 November 2036'], ['Filter', 'Tanggal akhir', 'Senin, 10 November 2036']]))
        ->and(array_slice($month, 1, 2))->toBe(($this->rowsOf)([['Filter', 'Tanggal mulai', 'Sabtu, 1 November 2036'], ['Filter', 'Tanggal akhir', 'Minggu, 30 November 2036']]));
});

it('REPORT-10, D-208, D-211 USER: Tindakan terbanyak hanya bagi yang melihatnya di layar; Superadmin melihatnya selama berizin medical-records.view', function () {
    $superadmin = ($this->csvRows)(($this->export)($this->superadmin, 'csv', $this->query)->assertOk()->getContent());
    $superadminXlsx = ($this->xlsxRows)(($this->export)($this->superadmin, 'xlsx', $this->query)->getContent());

    // Superadmin berizin semua cabang: angka operasional dan Tindakan terbanyak sama dengan fixture.
    $expected = ($this->expected)('Super Admin');
    expect($superadmin)->toBe($expected)->and($superadminXlsx)->toBe($expected);
    ($this->export)($this->superadmin, 'pdf', $this->query)->assertOk();
    expect(collect($this->captured['sections'])->pluck('title')->contains('Tindakan terbanyak'))->toBeTrue();

    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    $withoutPermission = ($this->csvRows)(($this->export)($this->superadmin->fresh(), 'csv', $this->query)->getContent());
    expect($withoutPermission)->toBe(($this->expected)('Super Admin', false));

    // Asisten mengikuti can_view_treatments dari Action yang sama dengan layar.
    $report = app(BuildOperationalReport::class)->handle([...$this->query, 'period' => 'week', 'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null], $this->assistant);
    $assistant = ($this->csvRows)(($this->export)($this->assistant, 'csv', $this->query)->assertOk()->getContent());
    expect(collect($assistant)->pluck(0)->contains('Tindakan terbanyak'))->toBe($report['can_view_treatments']);
});

it('REPORT-10, DL-32, D-211: berkas dan log tidak pernah memuat kolom klinis selain nama tindakan agregat, nama pasien atau identitas', function (string $format) {
    $content = ($this->export)($this->staff, $format, $this->query)->assertOk()->getContent();
    $text = match ($format) {
        'csv' => $content,
        'xlsx' => json_encode(($this->xlsxRows)($content)),
        'pdf' => json_encode($this->captured),
    };

    foreach (['Pasien Rahasia Satu', $this->secretPatient->phone, $this->secretPatient->medical_record_number, 'Keluhan Rahasia', 'Hasil Rahasia', 'Diagnosis Rahasia',
        'Resep Rahasia', 'Ringkasan Rahasia', 'Rekomendasi Rahasia', 'Catatan Internal Rahasia', 'internal_note', 'Tulisan Tindakan Rahasia'] as $secret) {
        expect($text)->not->toContain($secret);
    }
    $properties = json_encode(($this->logs)()->map->properties);
    expect($properties)->not->toContain('Tambal');
    expect($properties)->not->toContain('Rahasia');
})->with(['csv', 'xlsx', 'pdf']);

it('REPORT-06/07, D-1031: tiga format memuat baris tindakan hasil Action dengan baris teks bebas paling akhir tanpa isi tulisan', function () {
    ($this->completedVisit)('2036-11-10 06:00:00', null, [], null, 'cabut gigi susu rahasia');
    $label = 'Ditulis bebas (dari teks bebas, belum sah)';
    $report = app(BuildOperationalReport::class)->handle([...$this->query, 'period' => 'week', 'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null], $this->staff);
    $expected = [...array_map(fn (array $row): array => [$row['treatment'], $row['visit_count']], $report['top_treatments']),
        [$label, $report['free_text_treatment_visits']]];
    expect($expected)->toBe([['Tambal', 2], ['Cabut gigi', 1], [$label, 1]]);
    $rows = ($this->rowsOf)(array_map(fn (array $row): array => ['Tindakan terbanyak', ...$row], $expected));

    $csvContent = ($this->export)($this->staff, 'csv', $this->query)->assertOk()->getContent();
    $sheet = ($this->xlsxSheet)(($this->export)($this->staff, 'xlsx', $this->query)->assertOk()->getContent());
    $xlsx = ($this->rowsOf)($sheet->toArray(null, false, false));
    expect(($this->treatmentRows)(($this->csvRows)($csvContent)))->toBe($rows)
        ->and(($this->treatmentRows)($xlsx))->toBe($rows)
        ->and($sheet->getCell('C'.count($xlsx))->getValue())->toBeInt()->toBe(1);
    ($this->export)($this->staff, 'pdf', $this->query)->assertOk();
    expect(collect($this->captured['sections'])->firstWhere('title', 'Tindakan terbanyak')['rows'])->toBe($expected);
    $this->view('pdf.operational-report', $this->captured)->assertSeeInOrder(['Tindakan terbanyak', 'Tambal', '2', 'Cabut gigi', '1', $label, '1']);

    foreach ([$csvContent, json_encode($xlsx), json_encode($this->captured['sections']), json_encode(($this->logs)()->map->properties)] as $content) {
        expect($content)->not->toContain('cabut gigi susu rahasia');
    }
});

it('REPORT-06/07, D-1031: rentang yang hanya berisi teks bebas memuat satu baris itu saja, dan tanpa izin klinis tidak ada bagian tindakan', function () {
    ($this->completedVisit)('2036-11-12 02:00:00', null, [], null, 'cabut gigi susu rahasia');
    $query = ['date_from' => '2036-11-12', 'date_to' => '2036-11-12'];
    $rows = [['Tindakan terbanyak', 'Ditulis bebas (dari teks bebas, belum sah)', '1']];

    expect(($this->treatmentRows)(($this->csvRows)(($this->export)($this->staff, 'csv', $query)->assertOk()->getContent())))->toBe($rows)
        ->and(($this->treatmentRows)(($this->xlsxRows)(($this->export)($this->staff, 'xlsx', $query)->assertOk()->getContent())))->toBe($rows);
    ($this->export)($this->staff, 'pdf', $query)->assertOk();
    expect(collect($this->captured['sections'])->firstWhere('title', 'Tindakan terbanyak')['rows'])->toBe([['Ditulis bebas (dari teks bebas, belum sah)', 1]]);

    Role::findByName('doctor', 'web')->revokePermissionTo('medical-records.view');
    $content = ($this->export)($this->staff->fresh(), 'csv', $query)->assertOk()->getContent();
    expect(($this->treatmentRows)(($this->csvRows)($content)))->toBe([]);
    expect($content)->not->toContain('Ditulis bebas');
    expect($content)->not->toContain('cabut gigi susu rahasia');
});

it('REPORT-10, D-211 (d): setiap unduhan menulis satu baris log reports tanpa subjek, isi laporan atau data pasien', function () {
    $query = [...$this->query, 'branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'status' => 'completed', 'source' => 'online', 'period' => 'month'];
    ($this->export)($this->staff, 'csv', $query)->assertOk();
    ($this->export)($this->staff, 'pdf', $this->query)->assertOk();
    ($this->export)($this->superadmin, 'xlsx')->assertOk();

    $logs = ($this->logs)();
    expect($logs)->toHaveCount(3)->and(Activity::query()->count())->toBe(3);
    expect($logs[0]->description)->toBe('export_operational_report')->and($logs[0]->causer_id)->toBe($this->staff->id)
        ->and($logs[0]->subject_type)->toBeNull()->and($logs[0]->subject_id)->toBeNull()
        ->and($logs[0]->properties->toArray())->toEqual(['filters' => ['period' => 'month', 'date_from' => '2036-11-10', 'date_to' => '2036-11-16',
            'branch_id' => $this->branch->id, 'doctor_id' => $this->doctor->id, 'status' => 'completed', 'source' => 'online'], 'format' => 'csv', 'includes_treatments' => true])
        ->and($logs[1]->properties->toArray())->toEqual(['filters' => ['period' => 'week', 'date_from' => '2036-11-10', 'date_to' => '2036-11-16',
            'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null], 'format' => 'pdf', 'includes_treatments' => true])
        ->and($logs[2]->causer_id)->toBe($this->superadmin->id)
        ->and($logs[2]->properties->toArray())->toEqual(['filters' => ['period' => 'week', 'date_from' => '2036-11-10', 'date_to' => '2036-11-16',
            'branch_id' => null, 'doctor_id' => null, 'status' => null, 'source' => null], 'format' => 'xlsx', 'includes_treatments' => true]);
});

it('REPORT-10, D-211: gagal menulis log menggagalkan permintaan tanpa berkas dan tanpa log tersisa', function () {
    $this->withoutExceptionHandling();
    Activity::creating(function (Activity $activity): void {
        if ($activity->description === 'export_operational_report') {
            throw new RuntimeException('log gagal');
        }
    });
    try {
        expect(fn () => ($this->export)($this->staff, 'csv', $this->query))->toThrow(RuntimeException::class, 'log gagal');
    } finally {
        Activity::flushEventListeners();
    }
    $this->assertDatabaseCount('activity_log', 0);
});

it('REPORT-06, DL-19: ekspor GET baca-saja, hanya menambah log dan tidak mengubah data operasional', function () {
    $before = [Appointment::query()->count(), Visit::query()->count(), MedicalRecord::query()->count(), AppointmentEvent::query()->count(), Patient::query()->count()];
    ($this->export)($this->staff, 'xlsx', $this->query)->assertOk();

    expect([Appointment::query()->count(), Visit::query()->count(), MedicalRecord::query()->count(), AppointmentEvent::query()->count(), Patient::query()->count()])->toBe($before)
        ->and(DB::table('jobs')->count())->toBe(0);
});

it('REPORT-10, TC-36, D-211: tamu ke login, pasien 403, petugas berizin reports.export 200 di ketiga format', function () {
    $this->get(route('staff.reports.export', ['format' => 'csv']))->assertRedirect(route('login'));
    $patient = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    ($this->export)($patient)->assertForbidden();
    foreach (['pdf', 'xlsx', 'csv'] as $format) {
        foreach ([$this->staff, $this->assistant, $this->superadmin] as $actor) {
            ($this->export)($actor, $format)->assertOk();
        }
    }
    expect(($this->logs)())->toHaveCount(9);
});

it('REPORT-10, D-211: tanpa reports.export ditolak 403 walau punya reports.view, sebelum validasi, tanpa berkas dan tanpa log', function (string $role) {
    $actor = ['doctor' => $this->staff, 'assistant' => $this->assistant, 'superadmin' => $this->superadmin][$role];
    Role::findByName($role)->revokePermissionTo('reports.export');
    $this->actingAs($actor)->get(route('staff.reports.index'))->assertOk();
    ($this->export)($actor, 'csv', $this->query)->assertForbidden();
    $this->getJson(route('staff.reports.export', ['format' => 'bukan-format', 'status' => 'bukan-status', 'doctor_id' => 999999]))->assertForbidden();
    expect(Activity::query()->count())->toBe(0);
})->with(['doctor', 'assistant', 'superadmin']);

it('REPORT-08, D-209, D-211: reports.view dicabut juga 403 walau reports.export masih ada', function (string $role) {
    $actor = ['doctor' => $this->staff, 'assistant' => $this->assistant, 'superadmin' => $this->superadmin][$role];
    Role::findByName($role)->revokePermissionTo('reports.view');
    ($this->export)($actor, 'csv')->assertForbidden();
    expect(Activity::query()->count())->toBe(0);
})->with(['doctor', 'assistant', 'superadmin']);

it('REPORT-03, D-211: format kosong atau tak dikenal dan filter tak sah memberi 422 pada key tepat tanpa berkas dan tanpa log', function (array $query, string $key) {
    $this->actingAs($this->staff)->getJson(route('staff.reports.export', $query))->assertUnprocessable()->assertJsonValidationErrors($key);
    expect(Activity::query()->count())->toBe(0);
})->with([
    'tanpa format' => [[], 'format'],
    'format asing' => [['format' => 'docx'], 'format'],
    'format huruf besar' => [['format' => 'PDF'], 'format'],
    'tanggal tanpa pasangan' => [['format' => 'csv', 'date_from' => '2036-11-01'], 'date_to'],
    'akhir sebelum mulai' => [['format' => 'csv', 'date_from' => '2036-11-10', 'date_to' => '2036-11-09'], 'date_to'],
    '367 hari' => [['format' => 'csv', 'date_from' => '2036-01-01', 'date_to' => '2037-01-01'], 'date_to'],
    'status asing' => [['format' => 'csv', 'status' => 'bukan-status'], 'status'],
    'source asing' => [['format' => 'csv', 'source' => 'telepon'], 'source'],
    'period asing' => [['format' => 'csv', 'period' => 'year'], 'period'],
    'dokter bukan angka' => [['format' => 'csv', 'doctor_id' => 'abc'], 'doctor_id'],
]);

it('REPORT-03, D-208: rentang 366 hari kalender inklusif diekspor', function () {
    ($this->export)($this->staff, 'csv', ['date_from' => '2036-01-01', 'date_to' => '2036-12-31'])->assertOk();
});

it('REPORT-08, D-209, D-211: dokter atau cabang di luar scope, silang atau hilang memberi 404 tanpa berkas dan tanpa log; 422 lebih dulu', function (string $actorKey) {
    $actor = ['doctor' => $this->staff, 'assistant' => $this->assistant][$actorKey];
    foreach ([['doctor_id' => $this->foreign->doctor_id], ['branch_id' => $this->foreign->branch_id], ['doctor_id' => 999999], ['branch_id' => 999999],
        ['doctor_id' => $this->doctor->id, 'branch_id' => $this->foreign->branch_id]] as $query) {
        $this->actingAs($actor)->getJson(route('staff.reports.export', ['format' => 'csv', ...$query]))->assertNotFound();
    }
    $this->getJson(route('staff.reports.export', ['format' => 'bukan-format', 'doctor_id' => $this->foreign->doctor_id]))->assertUnprocessable();
    ($this->export)($actor, 'csv', ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id])->assertOk();
    expect(Activity::query()->count())->toBe(1);
})->with(['doctor', 'assistant']);

it('REPORT-08, D-208: Superadmin hanya 404 untuk ID hilang dan angkanya seluruh klinik; scope dokter tidak memuat praktik lain', function () {
    ($this->completedVisit)('2036-11-10 02:00:00', 'Tambal', [], $this->foreign);
    $this->actingAs($this->superadmin)->getJson(route('staff.reports.export', ['format' => 'csv', 'doctor_id' => 999999]))->assertNotFound();
    $all = ($this->csvRows)(($this->export)($this->superadmin, 'csv', $this->query)->getContent());
    $own = ($this->csvRows)(($this->export)($this->staff, 'csv', $this->query)->getContent());

    expect($all[11][2])->toBe('4')->and($own[11][2])->toBe('3')
        ->and(collect($own)->flatten()->contains($this->foreign->doctor->display_name))->toBeFalse()
        ->and(collect($all)->flatten()->contains($this->foreign->doctor->display_name))->toBeTrue();
});

it('REPORT-10, D-211 (e): sel teks dari data diawali = + - atau @ diberi awalan kutip agar tidak dibaca Excel sebagai rumus', function () {
    $this->doctor->update(['display_name' => '=HYPERLINK("http://contoh.test","klik")']);
    ($this->completedVisit)('2036-11-10 06:00:00', '+62 tambal');
    ($this->completedVisit)('2036-11-10 07:00:00', '@cabut');
    ($this->completedVisit)('2036-11-10 08:00:00', '-kontrol');
    $csv = ($this->csvRows)(($this->export)($this->staff, 'csv', $this->query)->assertOk()->getContent());
    $sheet = ($this->xlsxSheet)(($this->export)($this->staff, 'xlsx', $this->query)->assertOk()->getContent());
    $cells = collect($csv)->pluck(1);

    expect($cells->contains('\'=HYPERLINK("http://contoh.test","klik")'))->toBeTrue()
        ->and($cells->contains('\'+62 tambal'))->toBeTrue()->and($cells->contains('\'@cabut'))->toBeTrue()->and($cells->contains('\'-kontrol'))->toBeTrue()
        ->and($cells->contains('=HYPERLINK("http://contoh.test","klik")'))->toBeFalse();
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            expect($cell->isFormula())->toBeFalse();
        }
    }
    // Teks biasa dan angka tidak diubah.
    expect($cells->contains('Cabang B'))->toBeTrue()->and($csv[10][2])->toBe('9');
});

it('D-764, REPORT-06: XLSX menulis jumlah setelah jam praktik sebagai bilangan dan rata-rata sebagai teks "N menit", sama dengan CSV', function () {
    $csv = ($this->csvRows)(($this->export)($this->staff, 'csv', $this->query)->assertOk()->getContent());
    $sheet = ($this->xlsxSheet)(($this->export)($this->staff, 'xlsx', $this->query)->assertOk()->getContent());

    expect(array_slice($csv, 17, 2))->toBe(($this->rowsOf)([['Ringkasan', 'Rata-rata lama pemeriksaan', '60 menit'], ['Ringkasan', 'Diperiksa setelah jam praktik', 0]]))
        ->and(array_slice(($this->rowsOf)($sheet->toArray(null, false, false)), 17, 2))->toBe(array_slice($csv, 17, 2))
        ->and($sheet->getCell('C18')->getValue())->toBeString()->toBe('60 menit')
        ->and($sheet->getCell('C19')->getValue())->toBeInt()->toBe(0);
});

it('D-764: rata-rata 1000 menit atau lebih ditulis dengan pemisah ribuan titik ("1.234 menit") di CSV, XLSX, dan PDF', function () {
    $appointment = ($this->appointment)('2036-11-10 02:00:00', [], $this->foreign);
    Visit::factory()->for($appointment)->create(['started_at' => '2036-11-09 03:00:00', 'finished_at' => CarbonImmutable::parse('2036-11-09 03:00:00', 'UTC')->addMinutes(1234)]);
    $query = [...$this->query, 'doctor_id' => $this->foreign->doctor_id];
    $expected = ($this->rowsOf)([['Ringkasan', 'Rata-rata lama pemeriksaan', '1.234 menit'], ['Ringkasan', 'Diperiksa setelah jam praktik', 0]]);

    $csv = ($this->csvRows)(($this->export)($this->superadmin, 'csv', $query)->assertOk()->getContent());
    $xlsx = ($this->xlsxRows)(($this->export)($this->superadmin, 'xlsx', $query)->assertOk()->getContent());
    expect(array_slice($csv, 17, 2))->toBe($expected)->and(array_slice($xlsx, 17, 2))->toBe($expected);

    ($this->export)($this->superadmin, 'pdf', $query)->assertOk();
    $this->view('pdf.operational-report', $this->captured)->assertSeeInOrder(['Rata-rata lama pemeriksaan', '1.234 menit', 'Diperiksa setelah jam praktik', '0']);
});

it('D-764, design/05-ux-writing.md §15.3: PDF memuat kedua angka waktu praktik berurutan dan menaruh "60 menit" serta "—" di sel angka rata kanan', function () {
    ($this->export)($this->staff, 'pdf', $this->query)->assertOk();
    $withData = (string) $this->view('pdf.operational-report', $this->captured);
    expect($withData)->toMatch('/<td[^>]*class="number"[^>]*>\s*60 menit\s*<\/td>/')->toMatch('/<td[^>]*class="number"[^>]*>\s*0\s*<\/td>/');
    $this->view('pdf.operational-report', $this->captured)
        ->assertSeeInOrder(['Kunjungan ulang', '0', 'Rata-rata lama pemeriksaan', '60 menit', 'Diperiksa setelah jam praktik', '0', 'Kunjungan per dokter']);

    ($this->export)($this->staff, 'pdf', [...$this->query, 'status' => 'cancelled'])->assertOk();
    expect((string) $this->view('pdf.operational-report', $this->captured))
        ->toMatch('/<td>\s*Rata-rata lama pemeriksaan\s*<\/td>\s*<td[^>]*class="number"[^>]*>\s*—\s*<\/td>/');
});

it('D-527, D-770, REPORT-06: CSV, XLSX, dan PDF memuat sesi jadwal mundur sebagai bilangan dan rata-rata sebagai "N menit" tepat sesudah Diperiksa setelah jam praktik', function () {
    // Dua sesi fixture (02.00 dan 03.00 UTC) ditandai 40 dan 15 menit: 2 sesi, (40+15)/2 = 27,5 → "28 menit".
    foreach (['2036-11-10 02:00:00' => 40, '2036-11-10 03:00:00' => 15] as $startsAt => $minutes) {
        SessionDelayHistory::factory()->create(['appointment_session_id' => AppointmentSession::query()->where('doctor_id', $this->doctor->id)->where('starts_at', $startsAt)->sole()->id,
            'action' => SessionDelayAction::Set, 'new_minutes' => $minutes, 'note' => 'Catatan Tanda Rahasia']);
    }
    $expected = ($this->rowsOf)([['Ringkasan', 'Diperiksa setelah jam praktik', 0], ['Ringkasan', 'Sesi jadwal mundur', 2], ['Ringkasan', 'Rata-rata jadwal mundur', '28 menit'], ['Kunjungan per dokter', 'drg. Rina', 3]]);
    $csvContent = ($this->export)($this->staff, 'csv', $this->query)->assertOk()->getContent();
    $xlsxContent = ($this->export)($this->staff, 'xlsx', $this->query)->assertOk()->getContent();
    $csv = ($this->csvRows)($csvContent);
    $sheet = ($this->xlsxSheet)($xlsxContent);
    $xlsx = ($this->rowsOf)($sheet->toArray(null, false, false));
    expect(array_slice($csv, 18, 4))->toBe($expected)->and(array_slice($xlsx, 18, 4))->toBe($expected)
        ->and($sheet->getCell('C20')->getValue())->toBeInt()->toBe(2)
        ->and($sheet->getCell('C21')->getValue())->toBeString()->toBe('28 menit');

    ($this->export)($this->staff, 'pdf', $this->query)->assertOk();
    $this->view('pdf.operational-report', $this->captured)
        ->assertSeeInOrder(['Diperiksa setelah jam praktik', '0', 'Sesi jadwal mundur', '2', 'Rata-rata jadwal mundur', '28 menit', 'Kunjungan per dokter']);
    expect((string) $this->view('pdf.operational-report', $this->captured))
        ->toMatch('/<td>\s*Sesi jadwal mundur\s*<\/td>\s*<td[^>]*class="number"[^>]*>\s*2\s*<\/td>/')
        ->toMatch('/<td[^>]*class="number"[^>]*>\s*28 menit\s*<\/td>/');
    // Catatan, alasan, dan pelaku tanda tidak pernah masuk berkas (D-770; domains/03-schedule-sessions/data.md §session_delay_histories).
    foreach ([$csvContent, json_encode($this->captured['sections']), json_encode($xlsx)] as $content) {
        expect($content)->not->toContain('Catatan Tanda Rahasia');
    }
});

it('D-770: rata-rata jadwal mundur 1000 menit atau lebih ditulis "1.234 menit" di CSV, XLSX, dan PDF', function () {
    $session = ($this->appointment)('2036-11-10 02:00:00', [], $this->foreign)->session;
    SessionDelayHistory::factory()->create(['appointment_session_id' => $session->id, 'action' => SessionDelayAction::Set, 'new_minutes' => 1234]);
    $query = [...$this->query, 'doctor_id' => $this->foreign->doctor_id];
    $expected = ($this->rowsOf)([['Ringkasan', 'Sesi jadwal mundur', 1], ['Ringkasan', 'Rata-rata jadwal mundur', '1.234 menit']]);

    $csv = ($this->csvRows)(($this->export)($this->superadmin, 'csv', $query)->assertOk()->getContent());
    $xlsx = ($this->xlsxRows)(($this->export)($this->superadmin, 'xlsx', $query)->assertOk()->getContent());
    expect(array_slice($csv, 19, 2))->toBe($expected)->and(array_slice($xlsx, 19, 2))->toBe($expected);

    ($this->export)($this->superadmin, 'pdf', $query)->assertOk();
    $this->view('pdf.operational-report', $this->captured)->assertSeeInOrder(['Sesi jadwal mundur', '1', 'Rata-rata jadwal mundur', '1.234 menit']);
});

it('D-770, design/05-ux-writing.md §15.3: PDF menaruh "0" dan "—" jadwal mundur tanpa data di sel angka rata kanan', function () {
    ($this->export)($this->staff, 'pdf', $this->query)->assertOk();
    expect((string) $this->view('pdf.operational-report', $this->captured))
        ->toMatch('/<td>\s*Sesi jadwal mundur\s*<\/td>\s*<td[^>]*class="number"[^>]*>\s*0\s*<\/td>/')
        ->toMatch('/<td>\s*Rata-rata jadwal mundur\s*<\/td>\s*<td[^>]*class="number"[^>]*>\s*—\s*<\/td>/');
});
