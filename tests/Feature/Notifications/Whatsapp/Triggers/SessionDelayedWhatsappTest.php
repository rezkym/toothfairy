<?php

use App\Actions\Queue\EndServedSessionDelay;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\SessionState;
use App\Enums\WhatsappRecipientRole;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\AppointmentWhatsappMessage as Link;
use App\Models\User;
use App\Support\AppointmentWhatsappMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

// 09-notifications/spec §4.6 dan §4.11
beforeEach(function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-28 02:10', 'UTC'));
    $s = $this->s = WhatsappScenario::make();
    $s->branch->update(['contact_phone' => '0751 123456', 'timezone' => 'Asia/Jakarta']);
    $s->session->update(['starts_at' => '2026-12-28 02:00', 'ends_at' => '2026-12-28 05:00']);
    $this->actor = User::factory()->adminOf($s->branch)->withCurrentConsent()->create();
    $this->actingAs($this->actor);
    $this->saveNotice = function (int $minutes = 40, string $reason = 'doctor_late', bool $following = false) use ($s) {
        $this->put(route('staff.queue.delay.update', $s->session), ['minutes' => $minutes, 'reason' => $reason, 'note' => 'Catatan pribadi', 'apply_to_following' => $following])->assertSessionHasNoErrors();

        return $s->session->delayHistories()->max('id');
    };
    $this->ticket = ($this->saveNotice)();
    $this->url = '/staff/queue?session_id='.$s->session->id;
    $this->sendNotice = fn (?array $ids = null) => $this->from($this->url)->postJson(route('staff.queue.delay.whatsapp', $s->session), ['history_ids' => $ids ?? [$this->ticket]]);
    $this->toast = function (string $message, string $type = 'success') {
        ($this->sendNotice)()->assertRedirect($this->url);
        $this->get($this->url)->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => $type, 'message' => $message]));
    };
    $this->already = function () {
        ($this->sendNotice)()->assertUnprocessable()->assertJsonPath('errors.status.0', 'Pemberitahuan untuk jadwal mundur ini sudah dikirim.');
    };
});

it('mengantrekan empat pesan sesudah commit untuk tiga pasien Padang tanpa alasan atau catatan', function () {
    $s = $this->s;
    $s->patient->update(['name' => 'Rina']);
    $s->account->update(['name' => 'Andi']);
    $s->appointment->update(['status' => AppointmentStatus::Late]);
    $budi = TriggerData::ani($s);
    $budi->patient->update(['name' => 'Budi Santoso']);
    $siti = TriggerData::ani($s, AppointmentStatus::Waiting);
    $siti->patient->update(['name' => 'Siti Aminah', 'phone' => '6281311110002']);
    TriggerData::ani($s)->patient->update(['name' => 'Joko', 'phone' => null]);
    TriggerData::ani($s, AppointmentStatus::InService)->patient->update(['name' => 'Dewi']);
    DB::beginTransaction();
    ($this->sendNotice)()->assertRedirect();
    Queue::assertNothingPushed();
    DB::commit();
    Queue::assertPushed(SendAppointmentWhatsapp::class, 4);
    $links = Link::query()->orderBy('id')->get();
    expect($links)->toHaveCount(4)->and($links->pluck('appointment_id')->all())->toBe([$s->appointment->id, $s->appointment->id, $budi->id, $siti->id])
        ->and($links->pluck('recipient_role')->all())->toBe([WhatsappRecipientRole::Patient, WhatsappRecipientRole::Account, WhatsappRecipientRole::Patient, WhatsappRecipientRole::Patient]);
    foreach ($links as $link) {
        expect($link->type)->toBe(AppointmentWhatsappType::SessionDelayed)->and($link->delay_minutes)->toBe(40)->and($link->session_delay_history_id)->toBe($this->ticket)->and($link->requested_by_user_id)->toBe($this->actor->id)->and($link->reason)->toBeNull();
    }
    $message = TriggerData::jobs()->sole('phone', TriggerData::ANI_PHONE)->message;
    expect($message)->toBe('['.config('app.name')."]\nPendaftaran atas nama Budi Santoso\nJADWAL MUNDUR\nSenin, 28 Desember 2026\npukul 09.00–12.00, drg. Sari, Cabang Padang.\nPelayanan diperkirakan mundur sekitar 40 menit.\nTerima kasih atas kesabaran Anda.\n\nLihat rinciannya di website klinik\natau hubungi 0751 123456.");
    expect($message)->not->toContain('Dokter terlambat datang');
    expect($message)->not->toContain('Catatan pribadi');
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->hasFlash('toast', ['type' => 'success', 'message' => 'Pemberitahuan jadwal mundur dimasukkan ke antrean untuk 3 pasien. 1 pasien tidak dikirimi karena nomor HP belum ada.']));
});

it('mengirim satu kali per nomor anggota dan induk', function (bool $same) {
    if ($same) {
        $this->s->patient->update(['phone' => WhatsappScenario::ACCOUNT_PHONE]);
    }
    ($this->sendNotice)()->assertRedirect();
    ($this->already)();
    expect(Link::count())->toBe($same ? 1 : 2);
    Queue::assertPushed(SendAppointmentWhatsapp::class, $same ? 1 : 2);
})->with(['sama' => true, 'berbeda' => false]);

it('mengabaikan pasien tanpa nomor saat menentukan semua sudah dikirim', function () {
    TriggerData::ani($this->s);
    TriggerData::ani($this->s)->patient->update(['phone' => null]);
    ($this->toast)('Pemberitahuan jadwal mundur dimasukkan ke antrean untuk 2 pasien. 1 pasien tidak dikirimi karena nomor HP belum ada.');
    ($this->already)();
    expect(Link::count())->toBe(3);
});

it('memperingatkan setiap kali semua tanpa nomor', function () {
    $this->s->appointment->update(['status' => AppointmentStatus::Completed]);
    TriggerData::ani($this->s)->patient->update(['phone' => null]);
    foreach ([1, 2] as $attempt) {
        ($this->toast)('Pemberitahuan jadwal mundur tidak dikirim karena nomor HP 1 pasien belum ada.', 'warning');
    }
    expect(Link::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('dua pasien berbeda dengan nomor sama mendapat dua pesan', function () {
    $this->s->appointment->update(['status' => AppointmentStatus::Completed]);
    TriggerData::ani($this->s);
    TriggerData::ani($this->s);
    ($this->sendNotice)()->assertRedirect();
    expect(TriggerData::phones())->toBe([TriggerData::ANI_PHONE, TriggerData::ANI_PHONE]);
});

it('menolak riwayat basi tanpa pesan', function (string $cause) {
    $s = $this->s;
    $this->actingAs(TriggerData::consent($s->assistant));
    switch ($cause) {
        case 'hapus': $this->delete(route('staff.queue.delay.destroy', $s->session))->assertRedirect();
            break;
        case 'ubah': ($this->saveNotice)(60);
            break;
        case 'batal': $s->session->update(['state' => SessionState::Cancelled]);
            break;
        case 'selesai':
        case 'pasang ulang':
            $s->appointment->update(['status' => AppointmentStatus::Completed]);
            app(EndServedSessionDelay::class)->handle($s->session->refresh());
            if ($cause === 'pasang ulang') {
                TriggerData::ani($s);
                ($this->saveNotice)();
            }
            break;
        default:
            $s->branch->update(['timezone' => $cause]);
            $this->travelTo(CarbonImmutable::parse('2026-12-29 00:00', $cause)->utc());
    }
    $this->actingAs($this->actor);
    ($this->sendNotice)()->assertUnprocessable()->assertJsonPath('errors.status.0', 'Jadwal mundur sudah diubah atau tidak aktif lagi, jadi pemberitahuan ini tidak dikirim.');
    expect(Link::count())->toBe(0);
    Queue::assertNothingPushed();
})->with(['hapus', 'ubah', 'batal', 'selesai', 'pasang ulang', 'Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura']);

it('masih berlaku pukul 23.59.59 dan jam pesan mengikuti cabang', function (string $zone, string $hours) {
    $this->s->branch->update(['timezone' => $zone]);
    $this->travelTo(CarbonImmutable::parse('2026-12-28 23:59:59', $zone)->utc());
    ($this->sendNotice)()->assertRedirect();
    expect(TriggerData::jobs()->first()->message)->toContain($hours);
})->with([['Asia/Makassar', '10.00–13.00'], ['Asia/Jayapura', '11.00–14.00']]);

it('perubahan alasan oleh petugas lain mempertahankan tiket', function () {
    $this->actingAs(TriggerData::consent($this->s->assistant));
    ($this->saveNotice)(40, 'other');
    $this->actingAs($this->actor);
    ($this->sendNotice)()->assertRedirect();
    expect(Link::pluck('delay_minutes')->all())->toBe([40, 40]);
    expect(TriggerData::jobs()->first()->message)->not->toContain('Catatan pribadi');
});

it('menerima sesi berikutnya melalui sesi asal dan melewati sesi basi', function (bool $stale) {
    $later = TriggerData::laterSession($this->s, '2026-12-28 06:00', '2026-12-28 08:00');
    $ani = TriggerData::ani($this->s, session: $later);
    ($this->saveNotice)(following: true);
    $ids = [$later->delayHistories()->sole()->id];
    if ($stale) {
        $ids[] = $this->ticket;
        ($this->saveNotice)(60);
    }
    ($this->sendNotice)($ids)->assertRedirect();
    expect(Link::sole()->appointment_id)->toBe($ani->id);
})->with([true, false]);

it('melewati pasien yang sudah dipanggil', function (bool $all) {
    $this->s->appointment->update(['status' => AppointmentStatus::InService]);
    if ($all) {
        ($this->toast)('Tidak ada lagi pasien Terdaftar, Terlambat, atau Menunggu, jadi pemberitahuan jadwal mundur tidak dikirim.', 'warning');
        expect(Link::count())->toBe(0);
    } else {
        $ani = TriggerData::ani($this->s);
        ($this->sendNotice)()->assertRedirect();
        expect(Link::sole()->appointment_id)->toBe($ani->id);
    }
})->with([true, false]);

it('hanya menambah pasien baru pada Kirim berikutnya', function () {
    TriggerData::ani($this->s);
    ($this->sendNotice)()->assertRedirect();
    $new = TriggerData::ani($this->s);
    ($this->toast)('Pemberitahuan jadwal mundur dimasukkan ke antrean untuk 1 pasien.');
    expect(Link::count())->toBe(4)->and(Link::where('appointment_id', $new->id)->count())->toBe(1);
});

it('jumlah query selain insert tetap untuk dua dan enam pasien', function () {
    ($this->sendNotice)()->assertRedirect();
    $counts = [];
    foreach ([2 => 50, 6 => 60] as $size => $minutes) {
        while ($this->s->session->appointments()->count() < $size) {
            TriggerData::ani($this->s);
        }
        $id = ($this->saveNotice)($minutes);
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->sendNotice)([$id])->assertRedirect();
        DB::disableQueryLog();
        $counts[] = collect(DB::getQueryLog())->reject(fn ($q) => str_starts_with(strtolower($q['query']), 'insert'))->count();
    }
    expect($counts[0])->toBeGreaterThan(0)->toBe($counts[1]);
});

it('membatalkan semua kaitan dan job saat penyusunan pesan kedua gagal', function () {
    TriggerData::ani($this->s);
    $this->mock(AppointmentWhatsappMessage::class)->shouldReceive('compose')->twice()->andReturnUsing(function () {
        static $calls = 0;
        if (++$calls === 2) {
            throw new RuntimeException('pesan kedua gagal');
        }

        return 'pesan pertama';
    });
    $this->withoutExceptionHandling();
    expect(fn () => ($this->sendNotice)())->toThrow(RuntimeException::class, 'pesan kedua gagal');
    expect(Link::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('menambah hanya peran baru saat anggota baru memiliki nomor', function () {
    $this->s->patient->update(['phone' => null]);
    ($this->sendNotice)()->assertRedirect();
    $this->s->patient->update(['phone' => WhatsappScenario::MEMBER_PHONE]);
    ($this->sendNotice)()->assertRedirect();
    expect(Link::orderBy('id')->pluck('recipient_role')->all())->toBe([WhatsappRecipientRole::Account, WhatsappRecipientRole::Patient]);
    Queue::assertPushed(SendAppointmentWhatsapp::class, 2);
});
