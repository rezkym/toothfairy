<?php

use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientChoice;
use App\Enums\WhatsappRecipientRole;
use App\Jobs\SendAppointmentWhatsapp;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Patient;
use App\Models\SessionDelayHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.8, domains/09-notifications/backend.md §6.3 (jalur kirim, D-842), domains/09-notifications/data.md §1.2 (tabel kaitan, D-841),
| domains/09-notifications/tests.md §3.2 dan 06-testing-konvensi.md "Notifikasi setelah commit". Teks pesan bebas ("pesan uji"):
| teks per jenis dikerjakan tukang lain.
*/

const QUEUE_MESSAGE = 'pesan uji';

function queueMessages(WhatsappScenario $scenario, ?WhatsappRecipientChoice $choice = WhatsappRecipientChoice::MemberAndAccount, bool $automatic = false, ?string $reason = null): int
{
    return app(QueueAppointmentWhatsapp::class)->handle(
        $scenario->appointment, AppointmentWhatsappType::Rejected, QUEUE_MESSAGE, $automatic ? null : $scenario->assistant, $choice, $reason,
    );
}

it('D-841, D-842: satu job dan satu baris kaitan per penerima, dengan request_id unik dan potret jadwal', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    $count = queueMessages($scenario, reason: 'Dokter berhalangan');

    expect($count)->toBe(2);
    Queue::assertPushed(SendAppointmentWhatsapp::class, 2);
    $rows = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->request_id)->not->toBe($rows[1]->request_id)
        ->and($rows[0]->request_id)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and($rows->pluck('appointment_id')->all())->toBe([$scenario->appointment->id, $scenario->appointment->id])
        ->and($rows->pluck('type')->all())->toBe([AppointmentWhatsappType::Rejected, AppointmentWhatsappType::Rejected])
        ->and($rows->pluck('recipient_role')->all())->toBe([WhatsappRecipientRole::Patient, WhatsappRecipientRole::Account])
        ->and($rows->pluck('destination_masked')->all())->toBe(['0812••••7890', '0812••••0000'])
        ->and($rows->pluck('requested_by_user_id')->all())->toBe([$scenario->assistant->id, $scenario->assistant->id])
        ->and($rows->pluck('reason')->all())->toBe(['Dokter berhalangan', 'Dokter berhalangan'])
        ->and($rows->pluck('sender')->all())->toBe([null, null])
        ->and($rows->pluck('failure_notified_at')->all())->toBe([null, null])
        ->and($rows->pluck('appointment_status')->all())->toBe([AppointmentStatus::Registered, AppointmentStatus::Registered])
        ->and($rows->pluck('appointment_session_id')->all())->toBe([$scenario->session->id, $scenario->session->id])
        ->and($rows[0]->session_starts_at->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:00:00')
        ->and($rows[0]->session_ends_at->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:30:00');
    foreach ($rows as $row) {
        $phone = $row->recipient_role === WhatsappRecipientRole::Patient ? WhatsappScenario::MEMBER_PHONE : WhatsappScenario::ACCOUNT_PHONE;
        Queue::assertPushed(SendAppointmentWhatsapp::class, fn (SendAppointmentWhatsapp $job): bool => $job->linkId === $row->id
            && $job->phone === $phone && $job->message === QUEUE_MESSAGE);
    }
});

it('06-testing-konvensi.md §Notifikasi setelah commit, D-842: job belum terdaftar sebelum commit dan terdaftar sesudahnya', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    $connection = DB::connection();
    $connection->beginTransaction();
    queueMessages($scenario);
    Queue::assertNothingPushed();
    $connection->commit();

    Queue::assertPushed(SendAppointmentWhatsapp::class, 2);
});

it('D-842: rollback transaksi luar membuang job dan baris kaitan', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    $connection = DB::connection();
    $connection->beginTransaction();
    queueMessages($scenario);
    $connection->rollBack();

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('01-auth-account/spec.md §HP anggota dan penerima: pasien tanpa nomor sama sekali tidak menghasilkan pesan dan tanpa galat', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();
    $scenario->patient->forceFill(['account_user_id' => null, 'phone' => null])->save();

    $count = queueMessages($scenario, null);

    expect($count)->toBe(0);
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 0);
});

it('09-notifications/data.md §2, 04-security-privacy.md §Privasi (WhatsApp): tabel kaitan tidak memuat nomor lengkap maupun teks pesan', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    queueMessages($scenario, reason: 'Dokter berhalangan');

    $dump = json_encode(DB::table('appointment_whatsapp_messages')->get(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    expect($dump)->not->toContain(WhatsappScenario::MEMBER_PHONE);
    expect($dump)->not->toContain(WhatsappScenario::ACCOUNT_PHONE);
    expect($dump)->not->toContain('081234567890');
    expect($dump)->not->toContain(QUEUE_MESSAGE);
});

it('09-notifications/spec.md §4.4 butir 6: kiriman otomatis tanpa petugas mengikuti aturan otomatis dan requested_by_user_id kosong', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    $count = queueMessages($scenario, choice: null, automatic: true);

    expect($count)->toBe(2);
    $rows = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($rows->pluck('requested_by_user_id')->all())->toBe([null, null])
        ->and($rows->pluck('recipient_role')->all())->toBe([WhatsappRecipientRole::Patient, WhatsappRecipientRole::Account]);
});

it('D-841: potret jadwal tidak berubah ketika pendaftaran, sesi, atau keluarga pasien berubah sesudahnya', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();
    queueMessages($scenario, WhatsappRecipientChoice::Member);

    $scenario->appointment->forceFill(['status' => AppointmentStatus::Cancelled])->save();
    $scenario->session->forceFill(['starts_at' => '2036-11-11 03:00:00', 'ends_at' => '2036-11-11 03:30:00'])->save();
    Patient::query()->whereKey($scenario->patient->id)->update(['account_user_id' => null]);

    $row = AppointmentWhatsappMessage::query()->sole();
    expect($row->appointment_status)->toBe(AppointmentStatus::Registered)
        ->and($row->session_starts_at->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:00:00')
        ->and($row->session_ends_at->format('Y-m-d H:i:s'))->toBe('2036-11-10 02:30:00');
});

it('D-841: dua aksi pada pendaftaran yang sama menghasilkan request_id sendiri-sendiri tanpa tabrakan', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    queueMessages($scenario, WhatsappRecipientChoice::Member);
    queueMessages($scenario, WhatsappRecipientChoice::Member);

    $this->assertDatabaseCount('appointment_whatsapp_messages', 2);
    expect(AppointmentWhatsappMessage::query()->pluck('request_id')->unique())->toHaveCount(2);
});

it('D-936: menyimpan menit dan riwayat jadwal mundur pada kaitan kedua penerima', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();
    $history = SessionDelayHistory::factory()->create([
        'appointment_session_id' => $scenario->session->id,
        'actor_user_id' => $scenario->assistant->id,
        'new_minutes' => 40,
    ]);

    $count = app(QueueAppointmentWhatsapp::class)->handle(
        $scenario->appointment,
        AppointmentWhatsappType::SessionDelayed,
        QUEUE_MESSAGE,
        $scenario->assistant,
        WhatsappRecipientChoice::MemberAndAccount,
        delayMinutes: 40,
        sessionDelayHistoryId: $history->id,
    );

    $rows = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($count)->toBe(2)
        ->and($rows)->toHaveCount(2)
        ->and($rows->pluck('recipient_role')->all())->toBe([WhatsappRecipientRole::Patient, WhatsappRecipientRole::Account])
        ->and($rows->pluck('type')->all())->toBe([AppointmentWhatsappType::SessionDelayed, AppointmentWhatsappType::SessionDelayed])
        ->and($rows->pluck('delay_minutes')->all())->toBe([40, 40])
        ->and($rows->pluck('session_delay_history_id')->all())->toBe([$history->id, $history->id])
        ->and($rows->pluck('reason')->all())->toBe([null, null]);
    Queue::assertPushed(SendAppointmentWhatsapp::class, 2);
});

it('D-936: jenis pesan lain menyimpan kaitan tanpa menit dan riwayat jadwal mundur', function () {
    Queue::fake();
    $scenario = WhatsappScenario::make();

    queueMessages($scenario, WhatsappRecipientChoice::Member);

    $this->assertDatabaseHas('appointment_whatsapp_messages', [
        'appointment_id' => $scenario->appointment->id,
        'delay_minutes' => null,
        'session_delay_history_id' => null,
    ]);
});

it('melewati peran yang sudah dikirimi dan menghitung hanya peran baru', function () {
    Queue::fake();
    $s = WhatsappScenario::make();
    $history = SessionDelayHistory::factory()->create(['appointment_session_id' => $s->session->id, 'new_minutes' => 40]);
    $count = app(QueueAppointmentWhatsapp::class)->handle($s->appointment, AppointmentWhatsappType::SessionDelayed, QUEUE_MESSAGE, $s->assistant, WhatsappRecipientChoice::MemberAndAccount, null, 40, $history->id, skipRoles: [WhatsappRecipientRole::Patient]);
    expect($count)->toBe(1)->and(AppointmentWhatsappMessage::query()->sole()->recipient_role)->toBe(WhatsappRecipientRole::Account);
    Queue::assertPushed(SendAppointmentWhatsapp::class, 1);
});
