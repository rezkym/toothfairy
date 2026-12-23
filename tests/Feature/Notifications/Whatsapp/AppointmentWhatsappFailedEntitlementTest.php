<?php

use App\Actions\Admin\ListFailedWhatsappMessages;
use App\Actions\Whatsapp\NotifyAppointmentWhatsappFailed;
use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Notifications\AppointmentWhatsappFailed;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| D-946, domains/09-notifications/spec.md §4.8 butir 4 dan backend.md §6.4: lonceng gagal kirim memuat nama pasien, jadi hanya sampai
| ke peminta yang saat lonceng dibuat masih ada, aktif, dan berhak (viewForStaff atas pendaftaran, atau manage-whatsapp-branch atas
| cabang sesi potret). Selain itu ke dokter dan asisten aktif praktik itu. Tetap satu lonceng per request_id.
|
| Data tetap: Budi Santoso di Cabang Padang, dokter drg. Sari, asisten Rina (WhatsappScenario). Tiga jalur menulis requested_by_user_id:
| pop-up petugas dan Kirim jadwal mundur (QueueAppointmentWhatsapp, jenis pesan berbeda) dan Kirim ulang (ResendAppointmentWhatsapp);
| ketiganya menulis kolom yang sama pada baris kaitan, jadi test membuat baris itu dengan bentuk yang sama.
*/

/** @param array<string, mixed> $overrides */
function entitlementLink(WhatsappScenario $scenario, string $path, User $requester, array $overrides = []): AppointmentWhatsappMessage
{
    $attributes = [
        'appointment_id' => $scenario->appointment->id,
        'appointment_session_id' => $scenario->session->id,
        'requested_by_user_id' => $requester->id,
        'appointment_status' => $scenario->appointment->status,
        'session_starts_at' => $scenario->session->starts_at,
        'session_ends_at' => $scenario->session->ends_at,
        ...$overrides,
    ];

    return $path === 'jadwal mundur'
        ? AppointmentWhatsappMessage::factory()->sessionDelayed()->create($attributes)
        : AppointmentWhatsappMessage::factory()->create($attributes);
}

function entitlementRequester(string $role, WhatsappScenario $scenario): User
{
    return match ($role) {
        'asisten' => $scenario->assistant,
        'dokter' => $scenario->doctor->user,
        'Admin cabang' => User::factory()->adminOf($scenario->branch)->create(['name' => 'Admin Padang']),
        'Superadmin' => User::factory()->create(['name' => 'Superadmin Klinik'])->assignRole('superadmin'),
    };
}

function entitlementRevokeAssistant(User $assistant): void
{
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)
        ->update(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()]);
}

function entitlementSecondAssistant(WhatsappScenario $scenario): User
{
    return User::factory()->assistantOf($scenario->doctor, $scenario->branch)->create(['name' => 'Dewi']);
}

function entitlementNotify(AppointmentWhatsappMessage $link): void
{
    app(NotifyAppointmentWhatsappFailed::class)->handle($link);
}

dataset('peminta sah per jalur', [
    'pop-up asisten' => ['pop-up', 'asisten'],
    'pop-up dokter' => ['pop-up', 'dokter'],
    'pop-up Admin cabang' => ['pop-up', 'Admin cabang'],
    'pop-up Superadmin' => ['pop-up', 'Superadmin'],
    'jadwal mundur asisten' => ['jadwal mundur', 'asisten'],
    'jadwal mundur dokter' => ['jadwal mundur', 'dokter'],
    'jadwal mundur Admin cabang' => ['jadwal mundur', 'Admin cabang'],
    'jadwal mundur Superadmin' => ['jadwal mundur', 'Superadmin'],
    'Kirim ulang Admin cabang' => ['Kirim ulang', 'Admin cabang'],
    'Kirim ulang Superadmin' => ['Kirim ulang', 'Superadmin'],
]);

it('D-946: peminta yang masih berhak tetap satu-satunya penerima, untuk tiap jalur dan peran', function (string $path, string $role) {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $requester = entitlementRequester($role, $scenario);
    entitlementSecondAssistant($scenario);

    entitlementNotify(entitlementLink($scenario, $path, $requester));

    Notification::assertSentTo($requester, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
})->with('peminta sah per jalur');

it('D-946: asisten yang penugasannya dicabut sebelum pesan gagal final tidak menerima; dokter dan asisten aktif menerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $dewi = entitlementSecondAssistant($scenario);
    $link = entitlementLink($scenario, 'pop-up', $scenario->assistant);
    entitlementRevokeAssistant($scenario->assistant);

    entitlementNotify($link);

    Notification::assertNotSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($dewi, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 2);
});

it('D-946: asisten yang dipindah ke cabang lain (penugasan di sini dicabut, di cabang lain aktif) tidak menerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = entitlementLink($scenario, 'pop-up', $scenario->assistant);
    entitlementRevokeAssistant($scenario->assistant);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $scenario->doctor->id, 'assistant_user_id' => $scenario->assistant->id,
        'branch_id' => Branch::factory()->create(['name' => 'Cabang Bukittinggi'])->id, 'status' => AssignmentStatus::Active,
    ]);

    entitlementNotify($link);

    Notification::assertNotSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-946: dokter yang pasangan praktiknya di cabang itu nonaktif tidak lagi berhak sebagai peminta; ia menerima sekali sebagai dokter sesi bersama asisten aktif', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = entitlementLink($scenario, 'pop-up', $scenario->doctor->user);
    DoctorBranch::query()->where('doctor_id', $scenario->doctor->id)->where('branch_id', $scenario->branch->id)->update(['is_active' => false]);

    entitlementNotify($link);

    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 2);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
});

it('D-946: Admin cabang yang tidak lagi memegang cabang itu tidak menerima; dokter dan asisten aktif menerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $admin = entitlementRequester('Admin cabang', $scenario);
    $link = entitlementLink($scenario, 'Kirim ulang', $admin);
    $admin->adminBranches()->detach($scenario->branch->id);

    entitlementNotify($link);

    Notification::assertNotSentTo($admin, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 2);
});

it('D-946: Admin cabang cabang lain yang menekan Kirim tidak menerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $stranger = User::factory()->adminOf(Branch::factory()->create(['name' => 'Cabang Bukittinggi']))->create(['name' => 'Admin Bukittinggi']);

    entitlementNotify(entitlementLink($scenario, 'Kirim ulang', $stranger));

    Notification::assertNotSentTo($stranger, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
});

it('D-946: Admin cabang atau Superadmin yang akunnya dinonaktifkan tidak menerima, walau cabangnya masih dipegang', function (string $role) {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $requester = entitlementRequester($role, $scenario);
    $link = entitlementLink($scenario, 'Kirim ulang', $requester);
    $requester->forceFill(['account_status' => AccountStatus::Inactive])->save();

    entitlementNotify($link);

    Notification::assertNotSentTo($requester, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
})->with(['Admin cabang', 'Superadmin']);

it('D-946: Admin cabang yang menekan Kirim ulang untuk dokter nonaktif tetap berhak lewat hak cabang dan menjadi satu-satunya penerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $admin = entitlementRequester('Admin cabang', $scenario);
    $link = entitlementLink($scenario, 'Kirim ulang', $admin);
    $scenario->doctor->forceFill(['is_active' => false])->save();

    entitlementNotify($link);

    Notification::assertSentTo($admin, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-946: satu lonceng per request_id: panggilan kedua tidak mengirim lagi, juga bila peminta dialihkan', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = entitlementLink($scenario, 'pop-up', $scenario->assistant);
    entitlementRevokeAssistant($scenario->assistant);

    entitlementNotify($link);
    entitlementNotify($link);

    Notification::assertNotSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
    expect($link->refresh()->failure_notified_at)->not->toBeNull();
});

it('D-946: kiriman otomatis (peminta kosong) tetap ke dokter dan asisten aktif praktik itu', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();

    entitlementNotify($scenario->link(['requested_by_user_id' => null]));

    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 2);
});

function entitlementDeactivate(User $user): void
{
    $user->forceFill(['account_status' => AccountStatus::Inactive])->save();
}

it('D-946, backend.md §6.4: asisten bernonaktif yang penugasannya masih aktif tidak menerima lonceng pengalihan; dokter dan asisten aktif lain menerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $dewi = entitlementSecondAssistant($scenario);
    $link = entitlementLink($scenario, 'pop-up', $scenario->assistant);
    entitlementDeactivate($scenario->assistant);

    entitlementNotify($link);

    Notification::assertNotSentTo($scenario->assistant, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($dewi, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 2);
});

it('D-946, backend.md §6.4: dokter sesi yang akunnya nonaktif tidak menerima lonceng pengalihan; asisten aktif menerima', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = entitlementLink($scenario, 'pop-up', $scenario->assistant);
    entitlementRevokeAssistant($scenario->assistant);
    $dewi = entitlementSecondAssistant($scenario);
    entitlementDeactivate($scenario->doctor->user);

    entitlementNotify($link);

    Notification::assertNotSentTo($scenario->doctor->user, AppointmentWhatsappFailed::class);
    Notification::assertSentTo($dewi, AppointmentWhatsappFailed::class);
    Notification::assertSentTimes(AppointmentWhatsappFailed::class, 1);
});

it('D-946, spec.md §4.8 butir 4: peminta tidak berhak dan semua penerima pengalihan nonaktif → tanpa lonceng dan tanpa galat, failure_notified_at terisi, pesan tetap di daftar Gagal terkirim', function () {
    Notification::fake();
    $scenario = WhatsappScenario::make();
    $link = entitlementLink($scenario, 'pop-up', $scenario->assistant);
    WhatsappDeliveryAttempt::factory()->create([
        'otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'main', 'destination_masked' => '0812••••7890',
        'request_id' => $link->request_id, 'attempt_number' => 1, 'delivery_state' => 'failed', 'error_code' => 'send_failed',
    ]);
    entitlementDeactivate($scenario->assistant);
    entitlementDeactivate($scenario->doctor->user);

    entitlementNotify($link);

    Notification::assertNothingSent();
    expect($link->refresh()->failure_notified_at)->not->toBeNull();
    $superadmin = entitlementRequester('Superadmin', $scenario);
    $listed = app(ListFailedWhatsappMessages::class)->handle($superadmin, true);
    expect(collect($listed->items())->pluck('request_id')->all())->toBe([$link->request_id]);
});
