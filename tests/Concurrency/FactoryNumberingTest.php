<?php

use App\Models\Appointment;
use App\Models\ConsentText;
use App\Models\Patient;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;

// D-547 (06-testing.md §Concurrency): suite ini memakai DatabaseTruncation, tanpa transaksi test. ReserveNextNumber menolak
// pemanggilan tanpa transaksi (D-55, 03-data-model §5), jadi factory memesan nomor di transaksinya sendiri bersama insert.

it('D-547: factory pendaftaran, pasien, dan teks persetujuan bernomor lewat transaksinya sendiri tanpa transaksi test', function () {
    expect(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing')
        ->and(DB::transactionLevel())->toBe(0);
    $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;

    $appointment = Appointment::factory()->create();
    $patient = Patient::factory()->create();
    $text = ConsentText::factory()->create();

    // Pendaftaran factory membuat satu pasien sendiri, jadi ada dua pasien bernomor urut 1 dan 2.
    expect($appointment->reference_number)->toMatch('/^BK-\d{8}-0001$/')
        ->and($patient->medical_record_number)->toBe(sprintf('RM-%d-00002', $year))
        ->and(Patient::query()->findOrFail($appointment->patient_id)->medical_record_number)->toBe(sprintf('RM-%d-00001', $year))
        ->and($text->version)->toBe(1);
    $this->assertDatabaseHas('number_sequences', ['key' => 'medical_record:'.$year, 'last_number' => 2]);
    expect(DB::table('number_sequences')->where('key', 'like', 'appointment_reference:%')->value('last_number'))->toBe(1);
});
