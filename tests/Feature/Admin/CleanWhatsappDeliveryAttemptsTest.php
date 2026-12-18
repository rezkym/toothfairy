<?php

use App\Models\OtpChallenge;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

/*
| Pembersihan harian catatan pengiriman WhatsApp menurut masa simpan "Pengiriman WhatsApp" (PK-44.13, D-825, D-827, D-828).
| Harapan dari domains/10-reports-audit/spec.md §4.4, domains/12-whatsapp-service/backend.md §6, domains/12-whatsapp-service/data.md §1
| dan domains/11-admin-settings/spec.md §4.B.3: perintah `app:clean-whatsapp-delivery-attempts` menghapus baris `whatsapp_delivery_attempts`
| yang `created_at`-nya lebih tua dari N × 365 hari (tepat di batas tetap ada), tanpa menyentuh tabel lain; Selamanya tidak menghapus apa pun.
*/

const DELIVERY_CLEAN_COMMAND = 'app:clean-whatsapp-delivery-attempts';

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 20:00:00', 'UTC'));
});

/** Satu catatan pengiriman berumur `$days` hari (+ `$extraSeconds` detik) pada waktu test yang dibekukan; tanpa tantangan OTP kecuali diberikan. */
function agedDeliveryAttempt(int $days, int $extraSeconds = 0, string $kind = 'otp', ?int $challengeId = null): int
{
    $createdAt = now()->subDays($days)->subSeconds($extraSeconds);

    return DB::table('whatsapp_delivery_attempts')->insertGetId([
        'otp_challenge_id' => $challengeId, 'kind' => $kind, 'sender' => 'main', 'destination_masked' => '0812••••7890',
        'request_id' => (string) Str::uuid(), 'attempt_number' => 1, 'delivery_state' => 'accepted_by_client',
        'created_at' => $createdAt, 'updated_at' => $createdAt,
    ]);
}

/** Peta masa simpan `audit_retention` (D-602): tahun 1|2|3|5|10, null = Selamanya. */
function setDeliveryRetention(array $map): void
{
    DB::table('system_settings')->updateOrInsert(['key' => 'audit_retention'], [
        'value' => json_encode($map), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function deliveryAttemptExists(int $id): bool
{
    return DB::table('whatsapp_delivery_attempts')->where('id', $id)->exists();
}

it('D-827, PK-44.13, kasus 1 dan 3: tanpa baris audit_retention memakai bawaan 365 hari; tepat 365 hari tetap, satu detik lebih tua dihapus, yang lebih baru tetap', function () {
    $atCutoff = agedDeliveryAttempt(365);
    $newer = agedDeliveryAttempt(364);
    $today = agedDeliveryAttempt(0);
    $tooOld = agedDeliveryAttempt(365, 1);
    $muchOlder = agedDeliveryAttempt(2000);

    $this->artisan(DELIVERY_CLEAN_COMMAND)->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 2.')->assertSuccessful();

    expect(deliveryAttemptExists($atCutoff))->toBeTrue()->and(deliveryAttemptExists($newer))->toBeTrue()->and(deliveryAttemptExists($today))->toBeTrue()
        ->and(deliveryAttemptExists($tooOld))->toBeFalse()->and(deliveryAttemptExists($muchOlder))->toBeFalse();
});

it('D-827, PK-44.13, kasus 2: tabel catatan pengiriman kosong → keluaran "Catatan pengiriman WhatsApp yang dihapus: 0." dan sukses', function () {
    $this->artisan(DELIVERY_CLEAN_COMMAND)->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 0.')->assertSuccessful();

    $this->assertDatabaseCount('whatsapp_delivery_attempts', 0);
});

it('D-827, D-825, PK-44.13, kasus 1: masa simpan whatsapp-deliveries 2, 5, dan 10 tahun memakai batas tepat N × 365 hari', function (int $years) {
    setDeliveryRetention(['whatsapp-deliveries' => $years, 'auth' => 1]);
    $atCutoff = agedDeliveryAttempt($years * 365);
    $beforeCutoff = agedDeliveryAttempt($years * 365 - 1);
    $tooOld = agedDeliveryAttempt($years * 365, 1);

    $this->artisan(DELIVERY_CLEAN_COMMAND)->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 1.')->assertSuccessful();

    expect(deliveryAttemptExists($atCutoff))->toBeTrue()->and(deliveryAttemptExists($beforeCutoff))->toBeTrue()->and(deliveryAttemptExists($tooOld))->toBeFalse();
})->with([2, 5, 10]);

it('D-827, PK-44.13, kasus 4: Selamanya (null) tidak menghapus catatan pengiriman setua apa pun (20 × 365 hari)', function () {
    setDeliveryRetention(['whatsapp-deliveries' => null]);
    $veryOld = agedDeliveryAttempt(20 * 365);
    $old = agedDeliveryAttempt(400);

    $this->artisan(DELIVERY_CLEAN_COMMAND)->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 0.')->assertSuccessful();

    expect(deliveryAttemptExists($veryOld))->toBeTrue()->and(deliveryAttemptExists($old))->toBeTrue();
});

it('D-827, D-825, PK-44.13, kasus 5: nilai tersimpan tidak sah (4, "x") dianggap bawaan 1 tahun', function (mixed $stored) {
    setDeliveryRetention(['whatsapp-deliveries' => $stored]);
    $kept = agedDeliveryAttempt(365);
    $deleted = agedDeliveryAttempt(365, 1);

    $this->artisan(DELIVERY_CLEAN_COMMAND)->assertSuccessful();

    expect(deliveryAttemptExists($kept))->toBeTrue()->and(deliveryAttemptExists($deleted))->toBeFalse();
})->with([4, 'x']);

it('D-827, PK-44.13, kasus 6: catatan kind otp dan notification sama-sama dihapus bila lewat batas', function () {
    $otp = agedDeliveryAttempt(400, 0, 'otp');
    $notification = agedDeliveryAttempt(400, 0, 'notification');
    $recentNotification = agedDeliveryAttempt(10, 0, 'notification');

    $this->artisan(DELIVERY_CLEAN_COMMAND)->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 2.')->assertSuccessful();

    expect(deliveryAttemptExists($otp))->toBeFalse()->and(deliveryAttemptExists($notification))->toBeFalse()->and(deliveryAttemptExists($recentNotification))->toBeTrue();
});

it('D-827, D-825, PK-44.13, kasus 7: pembersihan tidak menyentuh activity_log (semua kelompok), otp_challenges (termasuk tantangan yang catatannya dihapus), notifications, dan system_settings', function () {
    setDeliveryRetention(['whatsapp-deliveries' => 1, 'auth' => 1]);
    $challenge = OtpChallenge::factory()->create();
    agedDeliveryAttempt(800, 0, 'otp', $challenge->id);
    foreach (['whatsapp', 'auth', 'medical-records', 'system-settings'] as $logName) {
        DB::table('activity_log')->insert(['log_name' => $logName, 'description' => 'contoh', 'created_at' => now()->subDays(800), 'updated_at' => now()->subDays(800)]);
    }
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'contoh', 'notifiable_type' => 'user', 'notifiable_id' => 1, 'data' => '{}',
        'created_at' => now()->subDays(800), 'updated_at' => now()->subDays(800),
    ]);
    $settingsBefore = DB::table('system_settings')->get()->all();

    $this->artisan(DELIVERY_CLEAN_COMMAND)->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 1.')->assertSuccessful();

    $this->assertDatabaseCount('whatsapp_delivery_attempts', 0);
    expect(DB::table('activity_log')->count())->toBe(4)
        ->and(DB::table('otp_challenges')->where('id', $challenge->id)->exists())->toBeTrue()
        ->and(DB::table('notifications')->count())->toBe(1)
        ->and(DB::table('system_settings')->get()->all())->toEqual($settingsBefore);
});

it('D-827, PK-44.13, kasus 10: batas umur dihitung dalam UTC dari created_at, tidak bergantung zona waktu cabang atau klinik', function () {
    // Sekarang 11 Nov 2036 20:00 UTC = 12 Nov 2036 03:00 WIB. Batas 365 hari = 11 Nov 2035 20:00:00 UTC.
    $cutoff = CarbonImmutable::parse('2036-11-11 20:00:00', 'UTC')->subDays(365);
    $insert = fn (CarbonImmutable $at): int => DB::table('whatsapp_delivery_attempts')->insertGetId([
        'otp_challenge_id' => null, 'request_id' => (string) Str::uuid(), 'attempt_number' => 1, 'delivery_state' => 'accepted_by_client',
        'created_at' => $at, 'updated_at' => $at,
    ]);
    $atCutoff = $insert($cutoff);
    $oneSecondOlder = $insert($cutoff->subSecond());
    $oneSecondNewer = $insert($cutoff->addSecond());

    foreach (['Asia/Jakarta', 'Asia/Jayapura', 'America/New_York'] as $zone) {
        config(['clinic.timezone' => $zone]);
        $this->artisan(DELIVERY_CLEAN_COMMAND)->assertSuccessful();
        expect(deliveryAttemptExists($atCutoff))->toBeTrue("zona {$zone}")->and(deliveryAttemptExists($oneSecondNewer))->toBeTrue("zona {$zone}");
    }
    expect(deliveryAttemptExists($oneSecondOlder))->toBeFalse();
});

it('D-827, PK-44.13, kasus 10: jadwal harian tepat satu event, 0 3 * * *, zona config(clinic.timezone), tanpa mutex tambahan, jatuh tempo 03.00 WIB (= 20.00 UTC) dan tidak pada 02.59 atau 03.01', function () {
    $events = collect(Schedule::events())->filter(fn (ScheduledEvent $event): bool => str_contains($event->command ?? '', DELIVERY_CLEAN_COMMAND));
    expect($events)->toHaveCount(1);
    $event = $events->sole();

    expect($event->expression)->toBe('0 3 * * *')
        ->and($event->timezone)->toBe(config('clinic.timezone'))
        ->and($event->withoutOverlapping)->toBeFalse()->and($event->onOneServer)->toBeFalse();

    // 03:00 WIB = 20:00 UTC hari sebelumnya.
    $this->travelTo(CarbonImmutable::parse('2036-11-11 03:00:00', config('clinic.timezone')));
    expect($event->isDue(app()))->toBeTrue();
    foreach (['02:59:00', '03:01:00'] as $time) {
        $this->travelTo(CarbonImmutable::parse("2036-11-11 {$time}", config('clinic.timezone')));
        expect($event->isDue(app()))->toBeFalse();
    }
});

it('D-827, PK-44.13: jadwal pembersihan audit tetap satu event terpisah dari pembersihan catatan pengiriman', function () {
    $audit = collect(Schedule::events())->filter(fn (ScheduledEvent $event): bool => str_contains($event->command ?? '', 'activitylog:clean'));
    $delivery = collect(Schedule::events())->filter(fn (ScheduledEvent $event): bool => str_contains($event->command ?? '', DELIVERY_CLEAN_COMMAND));

    expect($audit)->toHaveCount(1)->and($delivery)->toHaveCount(1)
        ->and($audit->sole()->command)->not->toContain(DELIVERY_CLEAN_COMMAND);
});
