<?php

use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Actions\Whatsapp\RecordWhatsappFinalResult;
use App\Enums\AssignmentStatus;
use App\Http\Resources\NotificationResource;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.8, domains/09-notifications/spec.md §4.8 butir 3–4 (D-453, D-480), backend.md §6.4 (D-843), data.md §1.3 dan
| 04-security-privacy.md §Privasi (WhatsApp): lonceng gagal kirim tanpa nomor lengkap, isi pesan, atau data klinis.
*/

const FAILED_TEXT = 'Pesan WhatsApp ke Budi Santoso gagal terkirim. Silakan hubungi pasien.';

it('D-480, D-843: teks lonceng persis "Pesan WhatsApp ke Budi Santoso gagal terkirim. Silakan hubungi pasien."', function () {
    $scenario = WhatsappScenario::make();

    $data = (new AppointmentWhatsappFailed($scenario->appointment))->toArray($scenario->assistant);

    expect($data['message'])->toBe(FAILED_TEXT);
});

it('09-notifications/data.md §2, D-843: data hanya appointment_id, patient_name, dan message, tanpa nomor dan isi pesan', function () {
    $scenario = WhatsappScenario::make();

    $notification = new AppointmentWhatsappFailed($scenario->appointment);

    expect($notification->via($scenario->assistant))->toBe(['database']);
    expect($notification->toArray($scenario->assistant))->toBe([
        'appointment_id' => $scenario->appointment->id, 'patient_name' => 'Budi Santoso', 'message' => FAILED_TEXT,
    ]);
});

it('09-notifications/data.md §2: data dibekukan saat dibuat, nama pasien yang berubah kemudian tidak mengubahnya', function () {
    $scenario = WhatsappScenario::make();
    $notification = new AppointmentWhatsappFailed($scenario->appointment);

    $scenario->patient->forceFill(['name' => 'Nama Lain'])->save();

    expect($notification->toArray($scenario->assistant)['patient_name'])->toBe('Budi Santoso');
});

it('09/spec.md §4.8 butir 4: kiriman petugas → lonceng hanya ke petugas yang menekan Kirim', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();

    app(NotifyAppointmentWhatsappFailed::class)->handle($scenario->link());

    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    Notification::assertNotSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertNotSentTo($scenario->account, AppointmentWhatsappFailed::class);
});

it('09/spec.md §4.8 butir 4, D-843: kiriman otomatis → dokter sesi dan asisten aktif dokter itu di cabang itu saja', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $otherBranch = Branch::factory()->create(['name' => 'Cabang Bukittinggi']);
    $otherBranchAssistant = User::factory()->assistantOf($scenario->doctor, $otherBranch)->create(['name' => 'Asisten Bukittinggi']);
    $revokedAssistant = User::factory()->create(['name' => 'Asisten Dicabut']);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $scenario->doctor->id, 'assistant_user_id' => $revokedAssistant->id, 'branch_id' => $scenario->branch->id,
        'status' => AssignmentStatus::Revoked, 'revoked_at' => now(),
    ]);
    $otherDoctorAssistant = User::factory()->assistantOf(Doctor::factory()->create(), $scenario->branch)->create(['name' => 'Asisten Dokter Lain']);
    $branchAdmin = User::factory()->adminOf($scenario->branch)->create(['name' => 'Admin Padang']);
    $otherBranchAdmin = User::factory()->adminOf($otherBranch)->create(['name' => 'Admin Bukittinggi']);

    app(NotifyAppointmentWhatsappFailed::class)->handle($scenario->link(['requested_by_user_id' => null]));

    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 2);
    foreach ([$otherBranchAssistant, $revokedAssistant, $otherDoctorAssistant, $branchAdmin, $otherBranchAdmin, $scenario->account] as $user) {
        Notification::assertNotSentTo($user, AppointmentWhatsappFailed::class);
    }
});

it('D-843: kiriman otomatis tanpa asisten aktif → hanya dokter, tanpa galat; peminta yang sudah tidak ada (kolom kosong) diperlakukan sebagai otomatis', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()]);
    // `requested_by_user_id` kosong persis seperti sesudah akun peminta dihapus (`nullOnDelete`).
    $link = $scenario->link(['requested_by_user_id' => null]);

    app(NotifyAppointmentWhatsappFailed::class)->handle($link);

    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-843: NotificationResource memberi url detail pendaftaran petugas untuk lonceng gagal kirim', function () {
    $scenario = WhatsappScenario::make();
    $scenario->assistant->notify(new AppointmentWhatsappFailed($scenario->appointment));
    $request = Request::create('/');
    $request->setUserResolver(fn () => $scenario->assistant);

    $item = (new NotificationResource($scenario->assistant->notifications()->sole()))->toArray($request);

    expect($item['url'])->toBe('/staff/appointments/'.$scenario->appointment->id)
        ->and($item['message'])->toBe(FAILED_TEXT)
        ->and($item['patient_name'])->toBe('Budi Santoso');
});

it('D-936: laporan jadwal mundur gagal final membunyikan lonceng yang sama ke peminta', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = AppointmentWhatsappMessage::factory()->sessionDelayed()->create([
        'appointment_id' => $scenario->appointment->id,
        'appointment_session_id' => $scenario->session->id,
        'requested_by_user_id' => $scenario->assistant->id,
    ]);

    app(RecordWhatsappFinalResult::class)->handle([
        'request_id' => $link->request_id,
        'kind' => 'notification',
        'sender' => 'branch:'.$scenario->branch->id,
        'phone' => WhatsappScenario::MEMBER_PHONE,
        'state' => 'failed',
        'attempts' => 3,
        'error_code' => 'send_failed',
        'final_at' => '2036-11-10T02:05:00.000Z',
    ]);

    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    $notification = Notification::sent($scenario->assistant, AppointmentWhatsappFailed::class)->sole();
    expect($notification->via($scenario->assistant))->toBe(['database'])
        ->and($notification->toArray($scenario->assistant))->toBe([
            'appointment_id' => $scenario->appointment->id, 'patient_name' => 'Budi Santoso', 'message' => FAILED_TEXT,
        ]);
});
