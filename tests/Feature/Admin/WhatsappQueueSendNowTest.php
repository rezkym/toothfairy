<?php

use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\WhatsappSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 10:00:00 UTC'));
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['services.whatsapp.url' => 'http://whatsapp.test', 'services.whatsapp.secret' => str_repeat('b', 64)]);
    $this->scenario = WhatsappScenario::make();
    $this->actor = User::factory()->withCurrentConsent()->create(['name' => 'Andi'])->assignRole('superadmin');
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->scenario->branch)->create(['name' => 'Rina']);
});

it('D-905, D-908: Kirim sekarang bertanda tangan, toast dan audit sesuai hasil', function (int $status, ?string $code, string $result, ?string $error, string $type, string $suffix, bool $local = false) {
    $actor = $local ? $this->admin : $this->actor;
    $sender = $local ? 'main' : 'branch:'.$this->scenario->branch->id;
    $link = $this->scenario->link(['sender' => $status === -1 ? null : $sender]);
    $path = '/internal/messages/'.$link->request_id.'/send-now';
    if ($status === -2) {
        config(['services.whatsapp.secret' => '']);
    }
    Http::fake(['*' => $status === 0 ? Http::failedConnection() : Http::response(['request_id' => $link->request_id, 'state' => 'queued', 'error_code' => $code], max(200, $status))]);
    $response = $this->actingAs($actor)->post(route('admin.whatsapp.queue.send-now', $link->request_id));
    $response->assertRedirect(route('admin.whatsapp.queue'))->assertSessionHas(SessionKey::FLASH_DATA.'.toast', ['type' => $type, 'message' => 'Pesan WhatsApp untuk Budi Santoso '.$suffix]);
    if ($status < 0) {
        Http::assertNothingSent();
    } elseif ($status > 0) {
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'http://whatsapp.test'.$path && $r->method() === 'POST' && $r->body() === '' && $r->header('X-Signature') === [WhatsappSignature::compute(str_repeat('b', 64), (string) now()->timestamp, 'POST', $path, '')]);
    }

    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('whatsapp')->and($audit->description)->toBe('send_whatsapp_message_now')
        ->and($audit->causer_id)->toBe($actor->id)->and($audit->subject_type)->toBeNull()->and($audit->subject_id)->toBeNull()
        ->and($audit->properties->all())->toEqual(['session' => $link->sender, 'result' => $result, 'error_code' => $error]);
})->with([
    [200, null, 'success', null, 'success', 'dimajukan ke depan antrean.'],
    [200, null, 'success', null, 'success', 'dimajukan ke depan antrean.', true],
    [409, 'message_not_waiting', 'not_waiting', 'message_not_waiting', 'warning', 'sedang dikirim atau sudah selesai. Muat ulang untuk melihat statusnya.'],
    [404, 'message_not_found', 'not_found', 'message_not_found', 'warning', 'tidak ada di antrean. Muat ulang untuk melihat statusnya.'],
    [-1, null, 'not_found', null, 'warning', 'tidak ada di antrean. Muat ulang untuk melihat statusnya.'],
    [0, 'connection_failed', 'failed', 'connection_failed', 'error', 'gagal dimajukan. Periksa status layanan lalu coba lagi.'],
    [503, 'queue_unavailable', 'failed', 'queue_unavailable', 'error', 'gagal dimajukan. Periksa status layanan lalu coba lagi.'],
    [401, 'invalid_signature', 'failed', 'invalid_signature', 'error', 'gagal dimajukan. Periksa status layanan lalu coba lagi.'],
    [500, 'unexpected_response', 'failed', 'unexpected_response', 'error', 'gagal dimajukan. Periksa status layanan lalu coba lagi.'],
    [-2, 'not_configured', 'failed', 'not_configured', 'error', 'gagal dimajukan. Periksa status layanan lalu coba lagi.'],
]);

it('D-902: tolak akses tanpa efek samping', function (string $role) {
    Queue::fake();
    Http::fake();
    $link = $this->scenario->link();
    $id = $link->request_id;
    if ($role === 'otp') {
        $id = WhatsappDeliveryAttempt::factory()->create(['kind' => 'otp'])->request_id;
    }
    if ($role === 'unknown') {
        $id = (string) Str::uuid();
    }
    if ($role === 'invalid') {
        $id = 'bukan-uuid';
    }
    if ($role === 'foreign') {
        $this->actingAs(User::factory()->withCurrentConsent()->adminOf(Branch::factory()->create(['name' => 'Cabang Solok']))->create());
    } elseif (in_array($role, ['doctor', 'assistant', 'patient', 'admin'], true)) {
        $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
        if ($role === 'assistant') {
            DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => 'active', 'configured_at' => now()]);
        }
        $this->actingAs($user);
    } elseif ($role !== 'guest') {
        $this->actingAs($this->actor);
    }
    $response = $this->post(route('admin.whatsapp.queue.send-now', $id));
    if ($role === 'guest') {
        $response->assertRedirect(route('login'));
    } elseif (in_array($role, ['doctor', 'assistant', 'patient', 'admin'], true)) {
        $response->assertForbidden();
    } else {
        $response->assertNotFound();
    }
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('appointment_whatsapp_messages', 1);
})->with(['guest', 'doctor', 'assistant', 'patient', 'admin', 'foreign', 'unknown', 'invalid', 'otp']);
