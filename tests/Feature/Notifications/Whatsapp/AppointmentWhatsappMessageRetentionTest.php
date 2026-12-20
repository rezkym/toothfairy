<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.8, D-851 (keputusan user 19 Des 2026): tabel kaitan pesan WhatsApp → pendaftaran disimpan selamanya beserta isinya dan tidak ikut
| pembersihan masa simpan "Pengiriman WhatsApp" (04-security-privacy.md §Kelompok dan masa simpan, 10-reports-audit/spec.md §4.4).
| Pembersihan yang ada: `app:clean-whatsapp-delivery-attempts` (catatan pengiriman) dan `activitylog:clean` (audit); keduanya terjadwal di routes/console.php.
*/

it('D-851: pembersihan masa simpan menghapus catatan pengiriman lama tetapi baris kaitan lama tetap ada, juga bila masa simpan sudah lewat', function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 20:00:00', 'UTC'));
    $scenario = WhatsappScenario::make();
    $oldLink = $scenario->link(['created_at' => now()->subDays(2000), 'updated_at' => now()->subDays(2000), 'reason' => 'Dokter berhalangan']);
    $recentLink = $scenario->link(['created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)]);
    $oldAttempt = DB::table('whatsapp_delivery_attempts')->insertGetId([
        'otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'branch:3', 'destination_masked' => '0812••••7890',
        'request_id' => $oldLink->request_id, 'attempt_number' => 1, 'delivery_state' => 'failed',
        'created_at' => now()->subDays(400), 'updated_at' => now()->subDays(400),
    ]);
    $recentAttempt = DB::table('whatsapp_delivery_attempts')->insertGetId([
        'otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'main', 'destination_masked' => '0812••••0000',
        'request_id' => (string) Str::uuid(), 'attempt_number' => 1, 'delivery_state' => 'failed',
        'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10),
    ]);
    DB::table('system_settings')->updateOrInsert(['key' => 'audit_retention'], [
        'value' => json_encode(['whatsapp-deliveries' => 1, 'appointments' => 1]), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('app:clean-whatsapp-delivery-attempts')->expectsOutput('Catatan pengiriman WhatsApp yang dihapus: 1.')->assertSuccessful();
    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    expect(DB::table('whatsapp_delivery_attempts')->where('id', $oldAttempt)->exists())->toBeFalse()
        ->and(DB::table('whatsapp_delivery_attempts')->where('id', $recentAttempt)->exists())->toBeTrue();
    $this->assertDatabaseCount('appointment_whatsapp_messages', 2);
    expect(DB::table('appointment_whatsapp_messages')->where('id', $oldLink->id)->value('reason'))->toBe('Dokter berhalangan')
        ->and(DB::table('appointment_whatsapp_messages')->where('id', $recentLink->id)->exists())->toBeTrue();
});
