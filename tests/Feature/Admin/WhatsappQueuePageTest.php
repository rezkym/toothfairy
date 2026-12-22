<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;
use Tests\Support\ResendDelay;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 10:00:00 UTC'));
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['services.whatsapp.url' => 'http://whatsapp.test', 'services.whatsapp.secret' => str_repeat('b', 64)]);
    $this->scenario = WhatsappScenario::make();
    $this->actor = User::factory()->withCurrentConsent()->create(['name' => 'Andi'])->assignRole('superadmin');
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->scenario->branch)->create(['name' => 'Rina']);
});

const WQP_OTP = 'f1000000-0000-4000-8000-000000000001';
const WQP_UNKNOWN = 'f1000000-0000-4000-8000-000000000002';
const WQP_MAIN = ['key' => 'main', 'connection' => 'connected', 'account' => null, 'last_connected_at' => null];

function wqpRow(string $id, string $sender = 'main', string $state = 'queued'): array
{
    return ['request_id' => $id, 'kind' => $id === WQP_OTP ? 'otp' : 'notification', 'sender' => $sender, 'phone' => '6281****1111', 'state' => $state, 'attempt' => 0, 'scheduled_at' => $sender === 'main' ? '2036-11-10T10:00:12.000Z' : '2036-11-10T09:58:00.000Z', 'message' => 'Isi rahasia pesan'];
}

function wqpFake(array $queues = ['main' => []]): void
{
    $sessions = [];
    $responses = [];
    foreach ($queues as $sender => $rows) {
        $sessions[] = [...WQP_MAIN, 'key' => $sender, 'connection' => $sender === 'main' ? 'connected' : 'disconnected'];
        $responses['http://whatsapp.test/internal/queue?sender='.rawurlencode($sender)] = Http::response(['messages' => $rows]);
    }
    Http::fake(['http://whatsapp.test/internal/sessions' => whatsappSessionsResponse($sessions), ...$responses]);
}

function wqpFailure(string $id, int $attempt = 3, string $state = 'failed', int $seconds = 0): void
{
    WhatsappDeliveryAttempt::factory()->create(['kind' => 'notification', 'otp_challenge_id' => null, 'request_id' => $id, 'attempt_number' => $attempt, 'delivery_state' => $state, 'created_at' => now()->subSeconds($seconds)]);
}

it('D-903, D-906, D-910: Superadmin melihat main lebih dulu, OTP anonim dan pemberitahuan tersamar', function () {
    $s = $this->scenario;
    $s->patient->update(['name' => 'Siti']);
    $sender = 'branch:'.$s->branch->id;
    $padang = $s->link(['sender' => $sender]);
    $solok = AppointmentWhatsappMessage::factory()->create(['type' => 'approved', 'sender' => 'main']);
    $solok->session->branch->update(['name' => 'Cabang Solok']);
    $solok->appointment->patient->update(['name' => 'Budi Santoso']);
    wqpFake([$sender => [wqpRow($padang->request_id, $sender)], 'main' => [wqpRow(WQP_OTP), wqpRow($solok->request_id)]]);
    $otp = ['request_id' => null, 'kind' => 'otp', 'kind_label' => 'Kode OTP', 'patient_name' => null, 'phone_masked' => null, 'branch_name' => null, 'sender_state' => 'connected', 'state' => 'queued', 'state_label' => 'Dalam antrean', 'attempt' => 0, 'scheduled_at' => '2036-11-10T10:00:12.000000Z', 'can_send_now' => false];
    $approved = [...$otp, 'request_id' => $solok->request_id, 'kind' => 'notification', 'kind_label' => 'Disetujui', 'patient_name' => 'Budi Santoso', 'phone_masked' => '0812••••7890', 'branch_name' => 'Cabang Solok', 'can_send_now' => true];
    $rejected = [...$approved, 'request_id' => $padang->request_id, 'kind_label' => 'Ditolak', 'patient_name' => 'Siti', 'branch_name' => 'Cabang Padang', 'sender_state' => 'disconnected', 'scheduled_at' => '2036-11-10T09:58:00.000000Z'];
    $response = $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertOk();
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertInertia(fn (Assert $page) => $page->component('admin/whatsapp-queue')->where('waiting', [$otp, $approved, $rejected])->where('checkedAt', '2036-11-10T10:00:00.000000Z')->where('serviceError', null));
    foreach (['6281234567890', '6281****1111', 'Isi rahasia pesan', WQP_OTP] as $secret) {
        $response->assertDontSee($secret, false);
    }
});

it('D-903: Admin hanya membaca main dan sesi sendiri, membuang OTP, pesan asing dan tanpa kaitan', function (bool $configured) {
    $s = $this->scenario;
    $sender = 'branch:'.$s->branch->id;
    $own = $s->link(['sender' => 'main']);
    $foreign = AppointmentWhatsappMessage::factory()->create();
    $foreign->session->branch->update(['name' => 'Cabang Solok']);
    $other = 'branch:'.$foreign->session->branch_id;
    $queues = ['main' => [wqpRow(WQP_OTP), wqpRow(WQP_UNKNOWN), wqpRow($foreign->request_id), wqpRow($own->request_id)], $other => []];
    if ($configured) {
        $queues[$sender] = [wqpRow($s->link(['sender' => $sender])->request_id, $sender)];
    }
    wqpFake($queues);
    wqpFailure($foreign->request_id);
    wqpFailure($own->request_id);
    $this->actingAs($this->admin)->get(route('admin.whatsapp.queue'))->assertOk()->assertDontSee('Cabang Solok')->assertDontSee($foreign->request_id)
        ->assertInertia(fn (Assert $p) => $p->has('waiting', $configured ? 2 : 1)->where('waiting.0.request_id', $own->request_id)->has('failed.data', 1)->where('failed.data.0.request_id', $own->request_id));
    $urls = ['http://whatsapp.test/internal/sessions', 'http://whatsapp.test/internal/queue?sender=main'];
    if ($configured) {
        $urls[] = 'http://whatsapp.test/internal/queue?sender='.rawurlencode($sender);
    }
    Http::assertSentCount(count($urls));
    foreach ($urls as $url) {
        Http::assertSent(fn ($r) => $r->url() === $url);
    }
    Http::assertNotSent(fn ($r) => str_contains($r->url(), rawurlencode($other)));
})->with([true, false]);

it('D-908: pesan tanpa kaitan dan pesan sedang dikirim tidak dapat dimajukan', function () {
    $link = $this->scenario->link(['sender' => 'main']);
    wqpFake(['main' => [wqpRow(WQP_UNKNOWN), wqpRow($link->request_id, 'main', 'attempted')]]);
    $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertInertia(fn (Assert $p) => $p->has('waiting', 2)
        ->where('waiting.0.kind_label', 'Pemberitahuan')->where('waiting.0.request_id', null)->where('waiting.0.phone_masked', null)->where('waiting.0.patient_name', null)->where('waiting.0.branch_name', null)->where('waiting.0.can_send_now', false)->where('waiting.1.can_send_now', false));
});

it('D-903: galat layanan tetap menampilkan gagal final', function (bool $sessions) {
    $link = $this->scenario->link();
    wqpFailure($link->request_id);
    Http::fake(['*/internal/sessions' => $sessions ? Http::response([], 401) : whatsappSessionsResponse([WQP_MAIN]), '*/internal/queue*' => Http::response(['error_code' => 'queue_unavailable'], 503)]);
    $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertInertia(fn (Assert $p) => $p->where('waiting', null)->where('serviceError.code', $sessions ? 'invalid_signature' : 'queue_unavailable')->where('serviceError.message', $sessions ? 'Layanan WhatsApp menolak tanda tangan permintaan.' : 'Antrean layanan WhatsApp tidak tersedia.')->where('failed.data.0.request_id', $link->request_id));
})->with([true, false]);

it('D-903: gagal terbaru per pesan berhalaman tanpa OTP, pesan diterima atau tanpa kaitan', function () {
    wqpFake();
    $s = $this->scenario;
    $ids = [];
    foreach (range(1, 11) as $i) {
        $ids[] = $id = $s->link()->request_id;
        wqpFailure($id, 3, 'failed', $i);
    }
    wqpFailure($ids[0], 2, 'connection_disconnected', 20);
    wqpFailure(WQP_UNKNOWN);
    WhatsappDeliveryAttempt::factory()->create(['kind' => 'otp', 'delivery_state' => 'failed', 'request_id' => WQP_OTP]);
    $accepted = $s->link()->request_id;
    wqpFailure($accepted);
    wqpFailure($accepted, 4, 'accepted_by_client');
    $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertInertia(fn (Assert $p) => $p->has('failed.data', 10)->where('failed.meta.total', 11)->where('failed.data.0.request_id', $ids[0])->where('failed.data.0.attempt', 3)->where('failed.data.0.state', 'failed')->where('failed.data.0.failed_at', '2036-11-10T09:59:59.000000Z')->where('failed.data.9.request_id', $ids[9]));
    $this->get(route('admin.whatsapp.queue', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('failed.data', 1)->where('failed.data.0.request_id', $ids[10]));
});

it('D-906: jumlah baris gagal dapat dipilih dan nilai di luar pilihan memakai bawaan', function () {
    wqpFake();
    foreach (range(1, 21) as $seconds) {
        wqpFailure($this->scenario->link()->request_id, seconds: $seconds);
    }

    $this->actingAs($this->actor);
    foreach ([[[], 10], [['per_page' => 7], 10], [['per_page' => 20], 20]] as [$query, $perPage]) {
        $this->get(route('admin.whatsapp.queue', $query))->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->has('failed.data', $perPage)->where('failed.meta.per_page', $perPage)->where('failed.meta.total', 21));
    }
});

it('D-901: hak Kirim ulang dan keterangan sesuai potret', function (string $case, ?string $reason) {
    wqpFake();
    $s = $this->scenario;
    $link = $s->link();
    wqpFailure($link->request_id, 3, 'connection_disconnected');

    match ($case) {
        'status' => $s->appointment->update(['status' => 'cancelled']),
        'session' => $s->appointment->update(['appointment_session_id' => AppointmentSession::factory()->create()->id]),
        'start' => $s->session->update(['starts_at' => '2036-11-10 02:05:00']),
        'end' => $s->session->update(['ends_at' => '2036-11-10 02:35:00']),
        'missing' => $s->patient->update(['phone' => null]),
        'newer' => $s->link(),
        default => null,
    };
    $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertInertia(fn (Assert $p) => $p->where('failed.data.0', [
        'request_id' => $link->request_id, 'kind_label' => 'Ditolak', 'patient_name' => 'Budi Santoso', 'phone_masked' => '0812••••7890', 'branch_name' => 'Cabang Padang', 'state' => 'connection_disconnected', 'state_label' => 'WhatsApp terputus', 'attempt' => 3, 'failed_at' => '2036-11-10T10:00:00.000000Z', 'can_resend' => $reason === null, 'resend_blocked_reason' => $reason]));
})->with([['normal', null], ['newer', 'Sudah ada pesan yang lebih baru'], ['missing', 'Nomor tujuan sudah tidak ada'], ['status', 'Pendaftaran sudah berubah'], ['session', 'Pendaftaran sudah berubah'], ['start', 'Pendaftaran sudah berubah'], ['end', 'Pendaftaran sudah berubah']]);

it('D-902: halaman ditolak tanpa memanggil layanan', function (string $role) {
    Http::fake();
    if ($role === 'guest') {
        $this->get(route('admin.whatsapp.queue'))->assertRedirect(route('login'));
    } else {
        $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
        if ($role === 'assistant') {
            DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => 'active', 'configured_at' => now()]);
        }
        $this->actingAs($user)->get(route('admin.whatsapp.queue'))->assertForbidden();
    }
    Http::assertNothingSent();
})->with(['guest', 'admin', 'doctor', 'assistant', 'patient']);

it('D-936: menampilkan label Jadwal mundur pada baris menunggu dan gagal', function () {
    $waiting = AppointmentWhatsappMessage::factory()->sessionDelayed()->create(['sender' => 'main']);
    $failed = AppointmentWhatsappMessage::factory()->sessionDelayed()->create(['sender' => 'main']);
    wqpFake(['main' => [wqpRow($waiting->request_id)]]);
    wqpFailure($failed->request_id);

    $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/whatsapp-queue')
            ->has('waiting', 1)
            ->where('waiting.0.request_id', $waiting->request_id)
            ->where('waiting.0.kind_label', 'Jadwal mundur')
            ->has('failed.data', 1)
            ->where('failed.data.0.request_id', $failed->request_id)
            ->where('failed.data.0.kind_label', 'Jadwal mundur'));
});

it('menilai pesan gagal per kelompok dan riwayat', function (string $type, ?string $next, ?string $blocked) {
    wqpFake();
    $s = $this->scenario;
    $s->session->update(['ends_at' => '2036-11-10 05:00']);
    $history = ResendDelay::save($s, $this->admin);
    $link = ResendDelay::failed($s, $history, $type);
    if ($next === 'change' || $next === 'new') {
        $history = ResendDelay::save($s, $this->admin, 60);
        if ($next === 'new') {
            ResendDelay::failed($s, $history, 'session_delayed', 60);
        }
    } elseif ($next !== null) {
        ResendDelay::failed($s, $history, $next);
    }
    $row = $next === null || $next === 'change' ? 'failed.data.0' : 'failed.data.1';
    $this->actingAs($this->actor)->get(route('admin.whatsapp.queue'))->assertInertia(fn (Assert $page) => $page
        ->where($row.'.request_id', $link->request_id)->where($row.'.kind_label', $type === 'approved' ? 'Disetujui' : 'Jadwal mundur')
        ->where($row.'.can_resend', $blocked === null)->where($row.'.resend_blocked_reason', $blocked));
})->with([
    ['session_delayed', null, null], ['session_delayed', 'change', 'Jadwal mundur sudah berubah'],
    ['session_delayed', 'approved', null], ['approved', 'session_delayed', null],
    ['session_delayed', 'new', 'Sudah ada pesan yang lebih baru'], ['approved', 'no_show', 'Sudah ada pesan yang lebih baru'],
    ['session_delayed', 'session_delayed', 'Sudah ada pesan yang lebih baru'],
]);

it('menutup hanya tombol kelompok yang sudah dikirim ulang', function (bool $delayFirst) {
    wqpFake();
    Queue::fake();
    $s = $this->scenario;
    $s->session->update(['ends_at' => '2036-11-10 05:00']);
    $history = ResendDelay::save($s, $this->admin);
    $approved = ResendDelay::failed($s, $history, 'approved');
    $delay = ResendDelay::failed($s, $history);
    $this->actingAs($this->admin);
    $rows = $delayFirst ? [0 => $delay, 1 => $approved] : [1 => $approved, 0 => $delay];
    $sent = [];
    foreach ($rows as $index => $link) {
        $this->post(route('admin.whatsapp.queue.resend', $link->request_id))->assertRedirect();
        $sent[] = $index;
        $this->get(route('admin.whatsapp.queue'))->assertInertia(function (Assert $page) use ($rows, $sent) {
            foreach ($rows as $row => $failed) {
                $blocked = in_array($row, $sent, true);
                $page->where("failed.data.$row.request_id", $failed->request_id)
                    ->where("failed.data.$row.can_resend", ! $blocked)
                    ->where("failed.data.$row.resend_blocked_reason", $blocked ? 'Sudah ada pesan yang lebih baru' : null);
            }
        });
    }
})->with([true, false]);

it('menjaga jumlah query daftar gagal untuk satu dan sepuluh sesi mundur', function () {
    wqpFake();
    $this->actingAs($this->actor);
    $s = $this->scenario;
    $add = function (int $index) use ($s) {
        $session = AppointmentSession::factory()->create(['branch_id' => $s->branch->id, 'doctor_id' => $s->doctor->id, 'starts_at' => Carbon::parse('2036-11-10 00:00 UTC')->addHours($index), 'ends_at' => Carbon::parse('2036-11-10 01:00 UTC')->addHours($index)]);
        $appointment = Appointment::factory()->registered()->create(['patient_id' => $s->patient->id, 'appointment_session_id' => $session->id]);
        $row = new WhatsappScenario($s->branch, $s->doctor, $s->assistant, $session, $s->account, $s->patient, $appointment);
        ResendDelay::failed($row, ResendDelay::save($row, $this->admin));
    };
    $measure = function (int $count) {
        $url = route('admin.whatsapp.queue');
        $this->get($url)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get($url)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertInertia(fn (Assert $page) => $page->has('failed.data', $count)->where('failed.data.0.can_resend', true));

        return $queries;
    };
    $add(3);
    $one = $measure(1);
    foreach (range(4, 12) as $i) {
        $add($i);
    }
    expect($measure(10))->toBe($one);
});
