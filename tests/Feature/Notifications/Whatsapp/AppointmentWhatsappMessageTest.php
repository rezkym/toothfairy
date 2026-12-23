<?php

use App\Enums\AppointmentWhatsappType;
use App\Enums\SystemSettingKey;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\MedicalRecord;
use App\Models\SystemSetting;
use App\Models\Visit;
use App\Support\AppointmentWhatsappMessage;
use Illuminate\Support\Carbon;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

beforeEach(function () {
    config(['app.name' => 'Klinik Gigi Dr. Edrizal']);
    $this->scenario = WhatsappScenario::make();
    $this->scenario->branch->update(['timezone' => 'Asia/Jakarta', 'contact_phone' => '0751 123456']);
    $this->scenario->session->update(['starts_at' => '2026-12-10 02:00:00', 'ends_at' => '2026-12-10 05:00:00']);
});

// Teks persis dari domains/09-notifications/spec.md §4.6 butir 6.
it('D-480, D-566, D-568, D-852: menyusun pesan persis tanpa emoji', function (AppointmentWhatsappType $type, ?string $reason, string $expected) {
    $message = (new AppointmentWhatsappMessage)->compose($type, $this->scenario->appointment, $reason);

    expect($message)->toBe($expected)
        ->not->toMatch('/\p{So}/u')
        ->toMatch('/\A[\p{L}\p{N} \[\].,:–\n]+\z/u');
})->with([
    'disetujui' => [AppointmentWhatsappType::Approved, 'Diabaikan', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DISETUJUI
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'ditolak' => [AppointmentWhatsappType::Rejected, 'Kuota dokter penuh', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DITOLAK
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.
        Alasan: Kuota dokter penuh.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'alasan dengan spasi dan titik' => [AppointmentWhatsappType::Rejected, '  Kuota penuh.  ', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DITOLAK
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.
        Alasan: Kuota penuh.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'dipindahkan dengan alasan' => [AppointmentWhatsappType::Rescheduled, 'Dokter berhalangan', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DIPINDAHKAN ke Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.
        Alasan: Dokter berhalangan.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'dipindahkan tanpa alasan' => [AppointmentWhatsappType::Rescheduled, null, <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DIPINDAHKAN ke Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'dipindahkan dengan alasan spasi' => [AppointmentWhatsappType::Rescheduled, '   ', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DIPINDAHKAN ke Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'dibatalkan oleh petugas' => [AppointmentWhatsappType::CancelledByStaff, 'Dokter berhalangan', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DIBATALKAN oleh petugas
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.
        Alasan: Dokter berhalangan.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'dibatalkan otomatis' => [AppointmentWhatsappType::CancelledBySystem, 'Diabaikan', <<<'TXT'
        Pendaftaran atas nama Budi Santoso untuk
        Kamis, 10 Desember 2026 pukul 09.00–12.00
        DIBATALKAN karena belum disetujui
        sebelum batas waktu. Silakan pilih jadwal
        lain di website klinik.
        TXT],
    'sesi dibatalkan dengan alasan' => [AppointmentWhatsappType::CancelledWithSession, 'Dokter berhalangan', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DIBATALKAN karena sesi dibatalkan
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.
        Alasan: Dokter berhalangan.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'sesi dibatalkan tanpa alasan' => [AppointmentWhatsappType::CancelledWithSession, null, <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        DIBATALKAN karena sesi dibatalkan
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'tidak hadir' => [AppointmentWhatsappType::NoShow, 'Diabaikan', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Budi Santoso
        TIDAK HADIR
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
]);

it('D-480: memakai sesi pendaftaran baru saat jadwal dipindahkan', function () {
    $scenario = $this->scenario;
    $newSession = AppointmentSession::factory()->create([
        'doctor_id' => $scenario->doctor->id,
        'branch_id' => $scenario->branch->id,
        'starts_at' => '2026-12-11 01:30:00',
        'ends_at' => '2026-12-11 04:45:00',
    ]);
    $replacement = Appointment::factory()->registered()->create([
        'patient_id' => $scenario->patient->id,
        'appointment_session_id' => $newSession->id,
        'rescheduled_from_appointment_id' => $scenario->appointment->id,
    ]);

    expect((new AppointmentWhatsappMessage)->compose(AppointmentWhatsappType::Rescheduled, $replacement, 'Dokter berhalangan'))
        ->toBe(<<<'TXT'
            [Klinik Gigi Dr. Edrizal]
            Pendaftaran atas nama Budi Santoso
            DIPINDAHKAN ke Jumat, 11 Desember 2026
            pukul 08.30–11.45, drg. Sari, Cabang Padang.
            Alasan: Dokter berhalangan.

            Lihat rinciannya di website klinik
            atau hubungi 0751 123456.
            TXT);
});

it('D-479, D-840: mendahulukan kontak cabang lalu bantuan lalu petugas klinik', function (?string $branchPhone, ?string $helpPhone, string $closing) {
    $this->scenario->branch->update(['contact_phone' => $branchPhone]);
    if ($helpPhone !== null) {
        SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => $helpPhone]);
    }

    expect((new AppointmentWhatsappMessage)->compose(AppointmentWhatsappType::Approved, $this->scenario->appointment))
        ->toBe(implode("\n", [
            '[Klinik Gigi Dr. Edrizal]',
            'Pendaftaran atas nama Budi Santoso',
            'DISETUJUI',
            'Kamis, 10 Desember 2026',
            'pukul 09.00–12.00, drg. Sari, Cabang Padang.',
            '',
            'Lihat rinciannya di website klinik',
            $closing,
        ]));
})->with([
    'cabang dan bantuan' => ['  0751-123 456  ', '0811 2222 3333', 'atau hubungi 0751-123 456.'],
    'cabang kosong' => [null, '0811 2222 3333', 'atau hubungi 0811 2222 3333.'],
    'cabang hanya spasi' => ['  ', '0811 2222 3333', 'atau hubungi 0811 2222 3333.'],
    'tanpa kedua nomor' => [null, null, 'atau hubungi petugas klinik.'],
]);

it('D-566: mempertahankan nama dan memakai hari serta jam lokal cabang tanpa singkatan zona', function (string $name, string $start, string $end, string $expected) {
    $this->scenario->patient->update(['name' => $name]);
    $this->scenario->branch->update(['timezone' => 'Asia/Makassar']);
    $this->scenario->session->update(['starts_at' => $start, 'ends_at' => $end]);

    expect((new AppointmentWhatsappMessage)->compose(AppointmentWhatsappType::Approved, $this->scenario->appointment))->toBe($expected);
})->with([
    'WITA' => ["Nur'aini", '2026-12-10 01:00:00', '2026-12-10 04:00:00', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama Nur'aini
        DISETUJUI
        Kamis, 10 Desember 2026
        pukul 09.00–12.00, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
    'tanggal lokal berbeda dari UTC' => ['A. Rahman', '2026-12-09 23:30:00', '2026-12-10 01:45:00', <<<'TXT'
        [Klinik Gigi Dr. Edrizal]
        Pendaftaran atas nama A. Rahman
        DISETUJUI
        Kamis, 10 Desember 2026
        pukul 07.30–09.45, drg. Sari, Cabang Padang.

        Lihat rinciannya di website klinik
        atau hubungi 0751 123456.
        TXT],
]);

it('D-480: menolak pesan tanpa alasan wajib', function (AppointmentWhatsappType $type, ?string $reason) {
    expect(fn () => (new AppointmentWhatsappMessage)->compose($type, $this->scenario->appointment, $reason))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'ditolak' => [AppointmentWhatsappType::Rejected, null],
    'ditolak hanya spasi' => [AppointmentWhatsappType::Rejected, '   '],
    'dibatalkan oleh petugas' => [AppointmentWhatsappType::CancelledByStaff, null],
    'dibatalkan oleh petugas hanya spasi' => [AppointmentWhatsappType::CancelledByStaff, '   '],
]);

it('D-480: merahasiakan keluhan, NIK, alamat dan nomor referensi', function (AppointmentWhatsappType $type) {
    $appointment = $this->scenario->appointment;
    $appointment->update(['reference_number' => 'REF-PENANDA']);
    $this->scenario->patient->update(['nik' => '1371011012900001', 'address' => 'Jalan Penanda 42']);
    $visit = Visit::factory()->create(['appointment_id' => $appointment->id]);
    MedicalRecord::factory()->create(['visit_id' => $visit->id, 'complaint' => 'SAKIT_GIGI_PENANDA']);

    $message = (new AppointmentWhatsappMessage)->compose($type, $appointment, 'Dokter berhalangan');

    expect($message)->not->toContain('SAKIT_GIGI_PENANDA')
        ->not->toContain('1371011012900001')
        ->not->toContain('Jalan Penanda 42')
        ->not->toContain('REF-PENANDA');
})->with([
    AppointmentWhatsappType::Approved,
    AppointmentWhatsappType::Rejected,
    AppointmentWhatsappType::Rescheduled,
    AppointmentWhatsappType::CancelledByStaff,
    AppointmentWhatsappType::CancelledBySystem,
    AppointmentWhatsappType::CancelledWithSession,
    AppointmentWhatsappType::NoShow,
]);

it('D-936: menyusun pesan jadwal mundur lengkap dengan kontak dan jam lokal cabang', function (
    ?string $branchPhone, ?string $helpPhone, string $closing, int $minutes, string $timezone, string $start, string $end,
) {
    $this->travelTo(Carbon::parse('2026-12-28 00:00:00 UTC'));
    $this->scenario->branch->update(['timezone' => $timezone, 'contact_phone' => $branchPhone]);
    $this->scenario->session->update(['starts_at' => $start, 'ends_at' => $end]);
    if ($helpPhone !== null) {
        SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => $helpPhone]);
    }

    $message = (new AppointmentWhatsappMessage)->compose(
        AppointmentWhatsappType::SessionDelayed, $this->scenario->appointment, reason: 'RAHASIA-ALASAN', delayMinutes: $minutes,
    );

    expect($message)->toBe(implode("\n", [
        '['.config('app.name').']',
        'Pendaftaran atas nama Budi Santoso',
        'JADWAL MUNDUR',
        'Senin, 28 Desember 2026',
        'pukul 09.00–12.00, drg. Sari, Cabang Padang.',
        "Pelayanan diperkirakan mundur sekitar {$minutes} menit.",
        'Terima kasih atas kesabaran Anda.',
        '',
        'Lihat rinciannya di website klinik',
        $closing,
    ]))->not->toContain('RAHASIA-ALASAN')->not->toContain('Alasan');
})->with([
    'kontak cabang didahulukan' => ['0751 123456', '0811 2222 3333', 'atau hubungi 0751 123456.', 40, 'Asia/Jakarta', '2026-12-28 02:00:00', '2026-12-28 05:00:00'],
    'nomor bantuan dan satu menit' => [null, '0811 2222 3333', 'atau hubungi 0811 2222 3333.', 1, 'Asia/Jakarta', '2026-12-28 02:00:00', '2026-12-28 05:00:00'],
    'kontak kosong dan 180 menit di WITA' => [null, null, 'atau hubungi petugas klinik.', 180, 'Asia/Makassar', '2026-12-28 01:00:00', '2026-12-28 04:00:00'],
]);

it('D-936: menolak pesan jadwal mundur tanpa menit positif', function (?int $minutes) {
    expect(fn () => (new AppointmentWhatsappMessage)->compose(
        AppointmentWhatsappType::SessionDelayed, $this->scenario->appointment, delayMinutes: $minutes,
    ))->toThrow(InvalidArgumentException::class);
})->with(['kosong' => [null], 'nol' => [0], 'negatif' => [-1]]);

it('D-936: menolak menit jadwal mundur pada jenis pesan lain', function (AppointmentWhatsappType $type) {
    expect(fn () => (new AppointmentWhatsappMessage)->compose($type, $this->scenario->appointment, 'Alasan uji', delayMinutes: 40))
        ->toThrow(InvalidArgumentException::class);
})->with([
    AppointmentWhatsappType::Approved,
    AppointmentWhatsappType::Rejected,
    AppointmentWhatsappType::Rescheduled,
    AppointmentWhatsappType::CancelledByStaff,
    AppointmentWhatsappType::CancelledBySystem,
    AppointmentWhatsappType::CancelledWithSession,
    AppointmentWhatsappType::NoShow,
]);
