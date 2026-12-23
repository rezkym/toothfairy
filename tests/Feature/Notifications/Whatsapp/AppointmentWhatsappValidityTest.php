<?php

use App\Actions\Queue\RemoveSessionDelay;
use App\Enums\AppointmentWhatsappType;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Models\User;
use App\Support\AppointmentWhatsappValidity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;
use Tests\Support\ResendDelay;

/*
| PK-69, domains/12-whatsapp-service/spec.md §4.19 dan §4.20 (tabel "masih berlaku" per jenis), D-965 sampai D-967 dan D-970: satu aturan
| dipakai pemeriksaan sebelum kirim (`outcomeFollowsSchedule` salah, membawa nomor antrean) dan Kirim ulang serta daftar gagal (benar, tanpa nomor).
| Sesi tetap 2026-12-28 02.00-05.00 UTC = 09.00-12.00 WIB; jam dibekukan pada 02.30 UTC kecuali disebut.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 02:30:00 UTC'));
    $this->scenario = WhatsappScenario::make();
    $this->scenario->branch->update(['timezone' => 'Asia/Jakarta']);
    $this->scenario->session->update(['starts_at' => '2026-12-28 02:00:00', 'ends_at' => '2026-12-28 05:00:00']);
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->scenario->branch)->create(['name' => 'Rina']);
});

/** Jawaban aturan bersama untuk satu kaitan menurut keadaan database saat ini: `null` = masih berlaku. Satu jam (`$now`) untuk seluruh keputusan. */
function avReason(Link $link, bool $outcomeFollowsSchedule, ?string $queuedPhone = null, ?CarbonImmutable $now = null): ?string
{
    $now ??= now('UTC');
    $link = Link::query()->with(['appointment.session', 'appointment.patient.accountUser'])->findOrFail($link->id);
    $validity = app(AppointmentWhatsappValidity::class);

    return $validity->reason(
        $link,
        $validity->isSuperseded($link),
        $validity->isDelayCurrent($link, $link->appointment->session, $now),
        $now,
        outcomeFollowsSchedule: $outcomeFollowsSchedule,
        queuedPhone: $queuedPhone,
    )?->value;
}

/** @param array<string, mixed> $overrides */
function avLink(WhatsappScenario $s, string $type, array $overrides = []): Link
{
    return $s->link(['type' => $type, 'sender' => 'main', ...$overrides]);
}

function avDelayLink(WhatsappScenario $s, User $admin): Link
{
    return avLink($s, 'session_delayed', ['delay_minutes' => 40, 'session_delay_history_id' => ResendDelay::save($s, $admin)]);
}

it('D-965: setiap jenis pesan punya aturan; pesan segar yang tidak diubah masih berlaku untuk kedua pemanggil', function (AppointmentWhatsappType $type) {
    $s = $this->scenario;
    $s->appointment->update(['status' => match ($type) {
        AppointmentWhatsappType::Rejected => 'rejected',
        AppointmentWhatsappType::CancelledByStaff, AppointmentWhatsappType::CancelledBySystem, AppointmentWhatsappType::CancelledWithSession => 'cancelled',
        AppointmentWhatsappType::NoShow => 'no_show',
        default => 'registered',
    }]);
    $link = $type === AppointmentWhatsappType::SessionDelayed ? avDelayLink($s, $this->admin) : avLink($s, $type->value);

    expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull()->and(avReason($link, true))->toBeNull();
})->with(AppointmentWhatsappType::cases());

describe('DISETUJUI dan DIPINDAHKAN', function () {
    it('D-970: Terdaftar dan Terlambat sama, untuk pemeriksaan sebelum kirim dan Kirim ulang', function (string $type, string $snapshot, string $now) {
        $s = $this->scenario;
        $link = avLink($s, $type, ['appointment_status' => $snapshot]);
        $s->appointment->update(['status' => $now]);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull()->and(avReason($link, true))->toBeNull();
    })->with([
        'disetujui Terdaftar lalu Terlambat' => ['approved', 'registered', 'late'],
        'disetujui Terlambat lalu Terdaftar' => ['approved', 'late', 'registered'],
        'dipindahkan Terdaftar lalu Terlambat' => ['rescheduled', 'registered', 'late'],
        'dipindahkan Terlambat tetap Terlambat' => ['rescheduled', 'late', 'late'],
    ]);

    it('D-970: sudah check-in atau lebih jauh membuat kabar tidak berlaku (appointment_changed)', function (string $type, string $status) {
        $s = $this->scenario;
        $link = avLink($s, $type);
        $s->appointment->update(['status' => $status]);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('appointment_changed')->and(avReason($link, true))->toBe('appointment_changed');
    })->with(['approved', 'rescheduled'])->with(['waiting', 'in_service', 'completed', 'cancelled', 'no_show']);

    it('D-966: sesi selesai membuat kabar tidak berlaku; 04.59.59 masih boleh, 05.00 tepat session_passed', function (string $type, string $clock, ?string $expected) {
        $s = $this->scenario;
        $link = avLink($s, $type);
        $this->travelTo(Carbon::parse($clock, 'UTC'));

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe($expected)->and(avReason($link, true))->toBe($expected);
    })->with(['approved', 'rescheduled'])->with([
        'satu detik sebelum selesai' => ['2026-12-28 04:59:59', null],
        'tepat selesai' => ['2026-12-28 05:00:00', 'session_passed'],
        'sesudah selesai' => ['2026-12-28 05:00:01', 'session_passed'],
    ]);

    it('D-965: jadwal digeser membuat kabar tidak berlaku untuk kedua pemanggil', function (string $type, string $column) {
        $s = $this->scenario;
        $link = avLink($s, $type);
        $s->session->update([$column => $s->session->$column->copy()->addMinutes(5)]);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('appointment_changed')->and(avReason($link, true))->toBe('appointment_changed');
    })->with(['approved', 'rescheduled'])->with(['starts_at', 'ends_at']);

    it('D-970: geser jam sesi memberi DIPINDAHKAN untuk pendaftaran dengan status apa pun; masih berlaku selama status potret tidak berubah', function (string $snapshot, string $now, ?string $expected) {
        $s = $this->scenario;
        $link = avLink($s, 'rescheduled', ['appointment_status' => $snapshot]);
        $s->appointment->update(['status' => $now]);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe($expected)->and(avReason($link, true))->toBe($expected);
    })->with([
        'Menunggu Persetujuan tetap' => ['pending_approval', 'pending_approval', null],
        'Terdaftar tetap' => ['registered', 'registered', null],
        'Terlambat tetap' => ['late', 'late', null],
        'Menunggu tetap' => ['waiting', 'waiting', null],
        'Sedang Diperiksa tetap' => ['in_service', 'in_service', null],
        'Selesai tetap' => ['completed', 'completed', null],
        'Menunggu lalu Sedang Diperiksa' => ['waiting', 'in_service', 'appointment_changed'],
        'Menunggu Persetujuan lalu Terdaftar tanpa pesan baru' => ['pending_approval', 'registered', 'appointment_changed'],
        'Terdaftar lalu Terlambat' => ['registered', 'late', null],
    ]);

    it('D-937: pindah lagi dengan pesan baru menjadikan pesan lama superseded; pindah lagi tanpa pesan (asal Dibatalkan) appointment_changed', function () {
        $s = $this->scenario;
        $old = avLink($s, 'rescheduled');
        avLink($s, 'rescheduled');

        expect(avReason($old, true))->toBe('superseded')->and(avReason($old, false, WhatsappScenario::MEMBER_PHONE))->toBe('superseded');

        $s->appointment->update(['status' => 'cancelled']);
        $lonely = avLink($s, 'rescheduled', ['appointment_status' => 'registered']);

        expect(avReason($lonely, true))->toBe('appointment_changed');
    });
});

describe('lima jenis hasil: DITOLAK, tiga pembatalan, TIDAK HADIR', function () {
    $outcomes = [
        'ditolak' => ['rejected', 'rejected'],
        'dibatalkan petugas' => ['cancelled_by_staff', 'cancelled'],
        'dibatalkan otomatis' => ['cancelled_by_system', 'cancelled'],
        'dibatalkan karena sesi dibatalkan' => ['cancelled_with_session', 'cancelled'],
        'tidak hadir' => ['no_show', 'no_show'],
    ];

    it('D-965: jam sesi digeser: pemeriksaan sebelum kirim masih boleh (teks beku tetap benar), Kirim ulang appointment_changed', function (string $type, string $status) {
        $s = $this->scenario;
        $s->appointment->update(['status' => $status]);
        $link = avLink($s, $type);
        $s->session->update(['starts_at' => '2026-12-28 03:00:00', 'ends_at' => '2026-12-28 06:00:00']);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull()->and(avReason($link, true))->toBe('appointment_changed');
    })->with($outcomes);

    it('D-965: status berubah membuat kabar tidak berlaku untuk kedua pemanggil (Tidak Hadir lalu Pulihkan)', function (string $type, string $status) {
        $s = $this->scenario;
        $s->appointment->update(['status' => $status]);
        $link = avLink($s, $type);
        $s->appointment->update(['status' => 'waiting']);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('appointment_changed')->and(avReason($link, true))->toBe('appointment_changed');
    })->with($outcomes);

    it('D-966: sesi sudah selesai tidak menutup kabar hasil (pembatalan otomatis 13.05 WIB untuk sesi 09.00-12.00 masih boleh)', function (string $type, string $status) {
        $s = $this->scenario;
        $s->appointment->update(['status' => $status]);
        $link = avLink($s, $type);
        $this->travelTo(Carbon::parse('2026-12-28 06:05:00', 'UTC'));

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull()->and(avReason($link, true))->toBeNull();
    })->with($outcomes);
});

describe('JADWAL MUNDUR', function () {
    it('D-931: tanda dihapus membuat delay_changed; D-937: pasien check-in (Menunggu) tetap boleh', function () {
        $s = $this->scenario;
        $link = avDelayLink($s, $this->admin);
        $s->appointment->update(['status' => 'waiting']);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull()->and(avReason($link, true))->toBeNull();

        app(RemoveSessionDelay::class)->handle($s->session, $this->admin);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('delay_changed')->and(avReason($link, true))->toBe('delay_changed');
    });

    it('D-931: sesudah sesi lewat tetapi hari belum berganti kabar tetap berlaku (bukan session_passed); status yang tidak dikabari appointment_changed', function () {
        $s = $this->scenario;
        $link = avDelayLink($s, $this->admin);
        $this->travelTo(Carbon::parse('2026-12-28 05:30:00', 'UTC'));

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull();

        $s->appointment->update(['status' => 'completed']);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('appointment_changed')->and(avReason($link, true))->toBe('appointment_changed');
    });

    it('D-965: jam sesi digeser membuat appointment_changed untuk kedua pemanggil', function () {
        $s = $this->scenario;
        $link = avDelayLink($s, $this->admin);
        $s->session->update(['ends_at' => '2026-12-28 05:05:00']);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('appointment_changed')->and(avReason($link, true))->toBe('appointment_changed');
    });
});

describe('satu jam untuk satu keputusan', function () {
    it('D-965: jam yang diberikan ke aturan menentukan delay_changed, bukan jam server', function (string $serverClock, string $givenClock, ?string $expected) {
        $s = $this->scenario;
        $link = avDelayLink($s, $this->admin);
        $this->travelTo(Carbon::parse($serverClock, 'UTC'));

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE, CarbonImmutable::parse($givenClock, 'UTC')))->toBe($expected);
    })->with([
        'jam server di hari sesi, jam yang diberikan hari berikutnya' => ['2026-12-28 02:30:00', '2026-12-29 02:30:00', 'delay_changed'],
        'jam server hari berikutnya, jam yang diberikan di hari sesi' => ['2026-12-29 02:30:00', '2026-12-28 02:30:00', null],
    ]);
});

describe('nomor tujuan', function () {
    it('D-967: nomor peran penerima kosong adalah recipient_missing, untuk pasien tanpa HP dan pasien yang tidak lagi punya akun induk', function (string $role) {
        $s = $this->scenario;
        $link = avLink($s, 'approved', ['recipient_role' => $role]);
        $s->patient->update($role === 'patient' ? ['phone' => null] : ['account_user_id' => null]);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBe('recipient_missing')->and(avReason($link, true))->toBe('recipient_missing');
    })->with(['patient', 'account']);

    it('D-967: nomor yang dibawa pertanyaan berbeda dari nomor sekarang adalah recipient_changed, termasuk akun induk yang diganti', function (string $role, string $queued) {
        $s = $this->scenario;
        $link = avLink($s, 'approved', ['recipient_role' => $role]);
        $role === 'patient' ? $s->patient->update(['phone' => '6281398765432']) : $s->account->update(['phone' => '6281398765432']);

        expect(avReason($link, false, $queued))->toBe('recipient_changed');
    })->with([
        'pasien' => ['patient', WhatsappScenario::MEMBER_PHONE],
        'akun induk' => ['account', WhatsappScenario::ACCOUNT_PHONE],
    ]);

    it('D-967: Kirim ulang selalu memakai nomor sekarang, jadi nomor yang berganti tidak menolaknya', function () {
        $s = $this->scenario;
        $link = avLink($s, 'approved');
        $s->patient->update(['phone' => '6281398765432']);

        expect(avReason($link, true))->toBeNull();
    });

    it('D-967: nomor sama dalam bentuk lain yang dinormalisasi sama tetap boleh', function (string $stored) {
        $s = $this->scenario;
        $link = avLink($s, 'approved');
        $s->patient->update(['phone' => $stored]);

        expect(avReason($link, false, WhatsappScenario::MEMBER_PHONE))->toBeNull();
    })->with(['081234567890', '+62 812-3456-7890', '6281234567890']);
});

describe('urutan alasan', function () {
    it('D-965: pesan yang digantikan dan nomornya kosong adalah superseded (alasan basi lebih dulu)', function () {
        $s = $this->scenario;
        $old = avLink($s, 'approved');
        avLink($s, 'no_show');
        $s->patient->update(['phone' => null]);

        expect(avReason($old, true))->toBe('superseded')->and(avReason($old, false, WhatsappScenario::MEMBER_PHONE))->toBe('superseded');
    });

    it('D-965: pendaftaran berubah dan nomor kosong adalah appointment_changed; sesi lewat dan nomor kosong adalah session_passed', function () {
        $s = $this->scenario;
        $changed = avLink($s, 'approved');
        $s->appointment->update(['status' => 'waiting']);
        $s->patient->update(['phone' => null]);

        expect(avReason($changed, true))->toBe('appointment_changed');

        $s->appointment->update(['status' => 'registered']);
        $this->travelTo(Carbon::parse('2026-12-28 05:00:00', 'UTC'));

        expect(avReason($changed, true))->toBe('session_passed');
    });

    it('D-937: kabar jenis lain atau peran penerima lain tidak menggantikan', function () {
        $s = $this->scenario;
        $link = avLink($s, 'approved');
        avLink($s, 'approved', ['recipient_role' => 'account']);
        $delay = avDelayLink($s, $this->admin);

        expect(avReason($link, true))->toBeNull()->and(avReason($delay, true))->toBeNull();
    });
});
