<?php

use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordTreatment;
use App\Models\OdontogramEntry;
use App\Models\Patient;
use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// ODONTO-09 [domains/06-clinical-records/spec.md §4.12, D-28, D-36, D-193]: cetak PDF ringkasan kunjungan + odontogram untuk keperluan internal.
// Isi PDF dibuktikan lewat view yang dirender dengan data yang benar-benar dikirim controller (tanpa parser PDF, D-193);
// respons dibuktikan lewat header dan awalan `%PDF`.
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2036-11-10 05:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $this->ownerDoctor = $this->owner->doctor()->sole();
    $this->ownerDoctor->update(['display_name' => 'drg. Rina']);
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama', 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->ownerDoctor->id, 'branch_id' => $this->branch->id]);
    $this->patient = Patient::factory()->create(['name' => 'Siti Aminah', 'medical_record_number' => 'RM-2036-50001']);
    // 17.30 UTC = 00.30 WIB hari berikutnya: tanggal harus mengikuti zona cabang (design/05-ux-writing.md §15.1).
    $this->visit = Visit::factory()->create([
        'patient_id' => $this->patient->id, 'doctor_id' => $this->ownerDoctor->id, 'branch_id' => $this->branch->id,
        'started_at' => '2036-11-09 17:30:00',
    ]);
    $this->record = MedicalRecord::factory()->create([
        'visit_id' => $this->visit->id, 'complaint' => 'Keluhan fiktif', 'findings' => 'Hasil fiktif', 'diagnosis' => 'Diagnosis fiktif',
        'treatment' => 'Tindakan fiktif', 'medication' => 'Resep fiktif', 'summary' => 'Ringkasan fiktif',
        'recommendation' => 'Rekomendasi fiktif', 'internal_note' => 'Catatan privat fiktif',
    ]);
    $this->caries = ToothCondition::factory()->create(['label' => 'Karies (berlubang)']);
    $this->filling = ToothCondition::factory()->create(['label' => 'Tambalan']);
    $this->entry = fn (Visit $visit, int $tooth, ?string $surface, ToothCondition $condition, array $attributes = []): OdontogramEntry => OdontogramEntry::factory()->create([
        'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'tooth_number' => $tooth, 'surface' => $surface,
        'tooth_condition_id' => $condition->id, ...$attributes,
    ]);
    $this->url = '/staff/visits/'.$this->visit->id.'/summary.pdf';
    $this->print = fn (User $user, ?string $url = null) => $this->actingAs($user)->get($url ?? $this->url);
    // Data view yang dikirim controller (key `summary`), ditangkap dari permintaan nyata.
    $this->captured = null;
    View::composer('pdf.visit-summary', function ($view): void {
        $this->captured = $view->getData()['summary'] ?? null;
    });
    $this->logs = fn () => Activity::query()->orderBy('id')->get();
    $this->otherDoctorUser = fn (bool $handledPatient) => tap(User::factory()->doctor()->withCurrentConsent()->create(), function (User $doctor) use ($handledPatient): void {
        $profile = $doctor->doctor()->sole();
        DoctorBranch::factory()->create(['doctor_id' => $profile->id, 'branch_id' => $this->branch->id]);
        if ($handledPatient) {
            Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $profile->id, 'branch_id' => $this->branch->id, 'started_at' => '2036-01-01 03:00:00']);
        }
    });
});

it('ODONTO-09, D-193 (a): dokter pemilik mendapat PDF inline, tanpa cache, nama file memakai No. RM dan tanggal zona cabang', function () {
    $response = ($this->print)($this->owner)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=ringkasan-kunjungan-RM-2036-50001-2036-11-10.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(str_starts_with($response->getContent(), '%PDF'))->toBeTrue()
        ->and($response->headers->get('Content-Disposition'))->not->toContain('Siti');
});

it('ODONTO-09, D-193 (b): data ke view tepat whitelist, delapan field berlabel dari enum, tanggal lengkap zona cabang, tanpa data teknis/pribadi', function () {
    ($this->print)($this->owner)->assertOk();

    expect(array_keys($this->captured))->toBe(['patient_name', 'medical_record_number', 'doctor_name', 'branch_name', 'visit_date', 'printed_by', 'printed_at', 'fields', 'odontogram'])
        ->and($this->captured['patient_name'])->toBe('Siti Aminah')
        ->and($this->captured['medical_record_number'])->toBe('RM-2036-50001')
        ->and($this->captured['doctor_name'])->toBe('drg. Rina')
        ->and($this->captured['branch_name'])->toBe('Cabang Utama')
        ->and($this->captured['visit_date'])->toBe('Senin, 10 November 2036')
        ->and($this->captured['printed_by'])->toBe('Rina Wijaya')
        ->and($this->captured['printed_at'])->toBe('Senin, 10 November 2036 12.00 WIB')
        ->and($this->captured['fields'])->toBe([
            ['label' => 'Keluhan', 'value' => 'Keluhan fiktif'],
            ['label' => 'Hasil pemeriksaan', 'value' => 'Hasil fiktif'],
            ['label' => 'Diagnosis', 'value' => 'Diagnosis fiktif'],
            ['label' => 'Tindakan', 'value' => 'Tindakan fiktif'],
            ['label' => 'Obat/resep', 'value' => 'Resep fiktif'],
            ['label' => 'Ringkasan pemeriksaan', 'value' => 'Ringkasan fiktif'],
            ['label' => 'Rekomendasi perawatan', 'value' => 'Rekomendasi fiktif'],
            ['label' => 'Catatan internal', 'value' => 'Catatan privat fiktif'],
        ]);
});

it('ODONTO-09, D-193 (b): view memuat identitas, semua field, catatan internal bagi pemilik, judul, penanda internal dan kaki cetak', function () {
    ($this->print)($this->owner)->assertOk();

    $this->view('pdf.visit-summary', ['summary' => $this->captured])
        ->assertSeeInOrder(['Ringkasan Kunjungan', 'Dokumen internal klinik'])
        ->assertSeeInOrder(['Siti Aminah', 'RM-2036-50001', 'drg. Rina', 'Cabang Utama', 'Senin, 10 November 2036'])
        ->assertSeeInOrder(['Keluhan', 'Keluhan fiktif', 'Hasil pemeriksaan', 'Hasil fiktif', 'Diagnosis', 'Diagnosis fiktif', 'Tindakan', 'Tindakan fiktif', 'Obat/resep', 'Resep fiktif', 'Ringkasan pemeriksaan', 'Ringkasan fiktif', 'Rekomendasi perawatan', 'Rekomendasi fiktif', 'Catatan internal', 'Catatan privat fiktif'])
        ->assertSee('Dicetak oleh Rina Wijaya pada Senin, 10 November 2036 12.00 WIB');
});

it('ODONTO-09, D-193 (b): field kosong tampil "—" dan tanpa catatan medis semua field kosong', function () {
    $this->record->delete();
    ($this->print)($this->owner)->assertOk();

    expect(collect($this->captured['fields'])->pluck('value')->unique()->all())->toBe([null])
        ->and($this->captured['fields'])->toHaveCount(8);
    $this->view('pdf.visit-summary', ['summary' => $this->captured])->assertSeeInOrder(['Keluhan', '—', 'Hasil pemeriksaan', '—']);
});

it('ODONTO-09, ODONTO-03, D-179, D-193 (b): odontogram hanya entri aktif kunjungan ini, urut gigi lalu permukaan, label lengkap, tanpa kondisi terakhir atau singkatan', function () {
    ($this->entry)($this->visit, 36, 'occlusal', $this->caries, ['note' => 'Dalam']);
    ($this->entry)($this->visit, 36, null, $this->filling);
    ($this->entry)($this->visit, 11, 'mesial', $this->caries);
    ($this->entry)($this->visit, 12, null, $this->caries, ['superseded_at' => '2036-11-10 01:00:00']);
    $earlier = Visit::factory()->create(['patient_id' => $this->patient->id, 'doctor_id' => $this->ownerDoctor->id, 'branch_id' => $this->branch->id, 'started_at' => '2036-01-01 03:00:00']);
    ($this->entry)($earlier, 21, null, $this->caries);
    ($this->entry)(Visit::factory()->create(), 48, null, $this->caries);

    ($this->print)($this->owner)->assertOk();

    expect($this->captured['odontogram'])->toBe([
        ['tooth_number' => 11, 'surface_label' => 'Mesial', 'condition_label' => 'Karies (berlubang)', 'note' => null],
        ['tooth_number' => 36, 'surface_label' => 'Seluruh gigi', 'condition_label' => 'Tambalan', 'note' => null],
        ['tooth_number' => 36, 'surface_label' => 'Oklusal/Insisal', 'condition_label' => 'Karies (berlubang)', 'note' => 'Dalam'],
    ]);
    $this->view('pdf.visit-summary', ['summary' => $this->captured])
        ->assertSeeInOrder(['Odontogram', 'Gigi', 'Permukaan', 'Kondisi', 'Catatan', '11', 'Mesial', 'Karies (berlubang)', '36', 'Seluruh gigi', 'Tambalan', '36', 'Oklusal/Insisal', 'Dalam'])
        ->assertDontSee('CAR');
});

it('ODONTO-09, D-180 (g), D-193 (b): odontogram kosong menampilkan pesan, bukan tabel kosong', function () {
    ($this->print)($this->owner)->assertOk();

    expect($this->captured['odontogram'])->toBe([]);
    $this->view('pdf.visit-summary', ['summary' => $this->captured])->assertSee('Belum ada kondisi gigi yang dicatat.');
});

it('ODONTO-09, D-191 (b4), D-193 (b): dokter yang pernah menangani pasien mencetak tanpa bagian catatan internal sama sekali', function () {
    $reader = ($this->otherDoctorUser)(true);
    ($this->print)($reader)->assertOk();

    expect(collect($this->captured['fields'])->pluck('label')->all())->toBe([
        'Keluhan', 'Hasil pemeriksaan', 'Diagnosis', 'Tindakan', 'Obat/resep', 'Ringkasan pemeriksaan', 'Rekomendasi perawatan',
    ])->and(json_encode($this->captured))->not->toContain('Catatan privat fiktif');
    $this->view('pdf.visit-summary', ['summary' => $this->captured])->assertSee('Diagnosis fiktif')->assertDontSee('Catatan internal')->assertDontSee('Catatan privat fiktif');
});

it('ODONTO-09, D-167, D-193 (b): asisten dalam scope praktik mencetak termasuk catatan internal', function () {
    $assistant = User::factory()->assistantOf($this->ownerDoctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Dewi']);
    ($this->print)($assistant)->assertOk();

    expect(collect($this->captured['fields'])->pluck('label')->last())->toBe('Catatan internal')
        ->and(collect($this->captured['fields'])->pluck('value')->last())->toBe('Catatan privat fiktif')
        ->and($this->captured['printed_by'])->toBe('Asisten Dewi');
});

it('ODONTO-09, TC-36, D-167: di luar scope 404, tanpa hak 403, tanpa PDF, tanpa isi klinis, tanpa log', function () {
    $neverHandled = ($this->otherDoctorUser)(false);
    $elsewhere = DoctorBranch::factory()->create();
    $outsideAssistant = User::factory()->assistantOf($elsewhere->doctor, $elsewhere->branch)->withCurrentConsent()->create();
    $patientOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();

    foreach ([$neverHandled, $outsideAssistant] as $actor) {
        ($this->print)($actor)->assertNotFound()->assertDontSee('Diagnosis fiktif');
    }
    ($this->print)($patientOwner)->assertForbidden()->assertDontSee('Diagnosis fiktif');
    ($this->print)($this->owner, '/staff/visits/'.($this->visit->id + 1000).'/summary.pdf')->assertNotFound();
    expect($this->captured)->toBeNull();
    $this->assertDatabaseCount('activity_log', 0);
});

it('ODONTO-09, D-181: Superadmin mencetak dengan satu catatan print_visit_summary tanpa catatan lintas dokter; tanpa permission 403 tanpa log', function () {
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    ($this->print)($superadmin)->assertOk();
    expect(Activity::query()->pluck('description')->all())->toBe(['print_visit_summary']);

    Role::findByName('superadmin', 'web')->revokePermissionTo('medical-records.view');
    ($this->print)($superadmin->fresh())->assertForbidden()->assertDontSee('Diagnosis fiktif');
    $this->assertDatabaseCount('activity_log', 1);
});

it('ODONTO-09, D-193: tamu diarahkan login tanpa PDF', function () {
    $this->get($this->url)->assertRedirect('/login');
    $this->assertDatabaseCount('activity_log', 0);
});

it('ODONTO-09, 04-security-privacy.md §Audit, D-28, D-193 (d): setiap cetak tercatat satu baris medical-records print_visit_summary (kunjungan, pencetak, patient_id), tanpa dedup dan tanpa isi klinis', function () {
    ($this->print)($this->owner)->assertOk();

    $log = Activity::query()->sole();
    expect($log->log_name)->toBe('medical-records')->and($log->description)->toBe('print_visit_summary')
        ->and($log->causer->is($this->owner))->toBeTrue()->and($log->subject->is($this->visit))->toBeTrue()
        ->and($log->properties->toArray())->toEqual(['patient_id' => $this->patient->id])
        ->and(json_encode($log->properties->toArray()))->not->toContain('Diagnosis fiktif')->not->toContain('Catatan privat fiktif');

    ($this->print)($this->owner)->assertOk();
    ($this->print)($this->owner)->assertOk();
    expect(Activity::query()->where('description', 'print_visit_summary')->count())->toBe(3)
        ->and(Activity::query()->where('description', 'view_cross_doctor_history')->count())->toBe(0);
});

it('ODONTO-09, ACCESS-12, D-193 (c): dokter lain yang mencetak mendapat log cetak dan log baca lintas dokter (sumber visit), asisten hanya log cetak', function () {
    $reader = ($this->otherDoctorUser)(true);
    ($this->print)($reader)->assertOk();

    $logs = ($this->logs)()->load(['causer', 'subject']);
    expect($logs->pluck('description')->all())->toBe(['view_cross_doctor_history', 'print_visit_summary'])
        ->and($logs[0]->properties->toArray())->toEqual(['patient_id' => $this->patient->id, 'doctor_ids' => [$this->ownerDoctor->id], 'sources' => ['visit']])
        ->and($logs[0]->causer->is($reader))->toBeTrue()->and($logs[0]->subject->is($this->visit))->toBeTrue()
        ->and($logs[1]->properties->toArray())->toEqual(['patient_id' => $this->patient->id]);

    $assistant = User::factory()->assistantOf($this->ownerDoctor, $this->branch)->withCurrentConsent()->create();
    ($this->print)($assistant)->assertOk();
    expect(Activity::query()->where('causer_id', $assistant->id)->pluck('description')->all())->toBe(['print_visit_summary']);
});

it('ODONTO-09, D-191 (c), D-193 (d): gagal menulis log menggagalkan permintaan, tidak ada PDF dan tidak ada log tersisa', function () {
    $reader = ($this->otherDoctorUser)(true);
    $this->withoutExceptionHandling();
    Activity::creating(function (Activity $activity): void {
        if ($activity->description === 'print_visit_summary') {
            throw new RuntimeException('log gagal');
        }
    });
    try {
        expect(fn () => ($this->print)($reader))->toThrow(RuntimeException::class, 'log gagal');
    } finally {
        Activity::flushEventListeners();
    }
    $this->assertDatabaseCount('activity_log', 0);
});

it('ODONTO-09, D-193: cetak tidak mengubah catatan medis, odontogram, atau data lain (GET baca-saja)', function () {
    ($this->entry)($this->visit, 11, null, $this->caries);
    $before = [$this->record->refresh()->getRawOriginal(), OdontogramEntry::query()->count(), MedicalRecord::query()->count()];

    ($this->print)($this->owner)->assertOk();

    expect([$this->record->refresh()->getRawOriginal(), OdontogramEntry::query()->count(), MedicalRecord::query()->count()])->toBe($before);
});

it('ODONTO-09, 04-security-privacy.md §Otorisasi berlapis: dokter tanpa permission medical-records.view mendapat 403', function () {
    Role::findByName('doctor')->revokePermissionTo('medical-records.view');
    app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    ($this->print)($this->owner)->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-1026, domains/06-clinical-records/spec.md §4.12: bagian Tindakan mencetak nama pilihan satu per baris lalu catatannya, kosong hanya bila keduanya kosong', function (array $names, ?string $note, ?string $value) {
    $this->record->update(['treatment' => $note]);
    foreach ($names as $name) {
        $treatment = Treatment::factory()->create(['name' => $name]);
        MedicalRecordTreatment::factory()->create(['medical_record_id' => $this->record->id, 'treatment_id' => $treatment->id]);
        $treatment->update(['name' => $name.' versi baru']);
    }
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $this->record->id, 'treatment_id' => Treatment::factory()->create(['name' => 'Cabut gigi'])->id, 'superseded_at' => now()]);

    ($this->print)($this->owner)->assertOk();

    expect($this->captured['fields'][3])->toBe(['label' => 'Tindakan', 'value' => $value]);
    $this->view('pdf.visit-summary', ['summary' => $this->captured])
        ->assertSeeInOrder(['<h3>Tindakan</h3>', '<p>'.($value ?? '—').'</p>', '<h3>Obat/resep</h3>'], false)
        ->assertDontSee('Cabut gigi')->assertDontSee('versi baru');
})->with([
    'pilihan dan catatan' => [['Tambal gigi', 'Scaling'], 'gigi 16, komposit', "Tambal gigi\nScaling\ngigi 16, komposit"],
    'hanya pilihan' => [['Tambal gigi', 'Scaling'], null, "Tambal gigi\nScaling"],
    'hanya catatan' => [[], 'gigi 16, komposit', 'gigi 16, komposit'],
    'keduanya kosong' => [[], null, null],
]);

it('D-193 (b): nama tindakan dan catatan di cetakan di-escape', function () {
    $this->record->update(['treatment' => '<i>catatan</i>']);
    MedicalRecordTreatment::factory()->create(['medical_record_id' => $this->record->id, 'treatment_id' => Treatment::factory()->create(['name' => '<b>Tambal</b>'])->id]);

    ($this->print)($this->owner)->assertOk();

    $this->view('pdf.visit-summary', ['summary' => $this->captured])
        ->assertSee("&lt;b&gt;Tambal&lt;/b&gt;\n&lt;i&gt;catatan&lt;/i&gt;", false)
        ->assertDontSee('<b>Tambal</b>', false)->assertDontSee('<i>catatan</i>', false);
});
