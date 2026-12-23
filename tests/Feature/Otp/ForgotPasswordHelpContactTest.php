<?php

use App\Enums\SystemSettingKey;
use App\Models\OtpChallenge;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Kontak bantuan di halaman Lupa password (PK-17a, AUTH-10, AUTH-11, OPS-08; domains/01-auth-account/spec.md §Pemulihan dengan Kode OTP dan ui.md §4,
| domains/11-admin-settings/spec.md §4.A.2a, D-611, D-612, D-656, D-657): `helpContact` dikirim apa adanya sebagai dua kunci; tidak ada pengaturan lain,
| dan nomor tidak pernah masuk log atau catatan aktivitas pada alur ini.
*/

const HELP_CONTACT_WA_URL = 'http://whatsapp.test:3001';
const HELP_CONTACT_PHONE = '0751-123 456';
const HELP_CONTACT_HOURS = 'Senin–Sabtu, 08.00–16.00 WIB.';
const HELP_CONTACT_REQUESTER_PHONE = '6281234567890';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-13 10:00:00', 'UTC'));
    config(['services.whatsapp.url' => HELP_CONTACT_WA_URL, 'services.whatsapp.secret' => 'rahasia-uji-otp']);
    Http::preventStrayRequests();
    Http::fake([HELP_CONTACT_WA_URL.'/internal/sessions' => whatsappMainSessionResponse(['connection' => 'disconnected'])]);
    Queue::fake();
});

function storeHelpContact(?string $phone, ?string $hours): void
{
    if ($phone !== null) {
        SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactPhone->value, 'value' => $phone]);
    }
    if ($hours !== null) {
        SystemSetting::factory()->create(['key' => SystemSettingKey::HelpContactHours->value, 'value' => $hours]);
    }
}

it('AUTH-10, D-610, H1: GET /forgot-password mengirim helpContact kosong bila pengaturan belum diisi', function () {
    $this->get(route('password.request'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/forgot-password', false)
            ->where('helpContact', ['help_contact_phone' => null, 'help_contact_hours' => null]));
});

it('AUTH-10, D-611, H2: helpContact berisi nomor dan jam layanan persis seperti tersimpan', function () {
    storeHelpContact(HELP_CONTACT_PHONE, HELP_CONTACT_HOURS);

    $this->get(route('password.request'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('helpContact', ['help_contact_phone' => HELP_CONTACT_PHONE, 'help_contact_hours' => HELP_CONTACT_HOURS]));
});

it('D-613, H2: hanya nomor yang diisi mengirim jam layanan null', function () {
    storeHelpContact(HELP_CONTACT_PHONE, null);

    $this->get(route('password.request'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('helpContact', ['help_contact_phone' => HELP_CONTACT_PHONE, 'help_contact_hours' => null]));
});

it('D-657, H3: hanya dua kunci kontak bantuan yang dikirim, tanpa pengaturan lain di props', function () {
    storeHelpContact(HELP_CONTACT_PHONE, HELP_CONTACT_HOURS);
    SystemSetting::factory()->create(['key' => SystemSettingKey::AuditRetention->value, 'value' => ['auth' => 10]]);

    $this->get(route('password.request'))
        ->assertInertia(function (Assert $page): void {
            $props = $page->toArray()['props'];

            expect(array_keys($props['helpContact']))->toBe(['help_contact_phone', 'help_contact_hours'])
                ->and(json_encode($props))->not->toContain('audit_retention')
                ->not->toContain('auditRetention');
        });
});

it('OPS-08, D-199, H4: gagal cek awal kembali ke Lupa password dengan flash deliveryProblem dan helpContact, tanpa toast', function () {
    storeHelpContact(HELP_CONTACT_PHONE, HELP_CONTACT_HOURS);
    User::factory()->create(['phone' => HELP_CONTACT_REQUESTER_PHONE]);

    $response = $this->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => HELP_CONTACT_REQUESTER_PHONE]);

    $response->assertRedirect(route('password.request'));
    $this->get($response->headers->get('Location'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/forgot-password', false)
            ->hasFlash('deliveryProblem', true)
            ->missingFlash('toast')
            ->where('helpContact', ['help_contact_phone' => HELP_CONTACT_PHONE, 'help_contact_hours' => HELP_CONTACT_HOURS]));
    expect(OtpChallenge::query()->count())->toBe(0);
});

it('D-612, H5: nomor dan jam layanan bantuan tidak masuk log aplikasi maupun catatan aktivitas pada alur gagal kirim', function () {
    Log::spy();
    storeHelpContact(HELP_CONTACT_PHONE, HELP_CONTACT_HOURS);

    $response = $this->from(route('password.request'))
        ->post(route('password.otp.request'), ['phone' => HELP_CONTACT_REQUESTER_PHONE]);
    $this->get($response->headers->get('Location'));

    expect(Activity::query()->count())->toBe(0);
    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});
