<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\AppointmentApproved;
use App\Notifications\AppointmentCancelledByStaff;
use App\Notifications\AppointmentCancelledBySystem;
use App\Notifications\AppointmentCancelledWithSession;
use App\Notifications\AppointmentRejected;
use App\Notifications\AppointmentRescheduled;
use App\Notifications\DelegationRequestReviewed;
use App\Notifications\DelegationRequestSubmitted;
use App\Notifications\MedicalChangeRequestReviewed;
use App\Notifications\MedicalChangeRequestSubmitted;
use App\Notifications\SessionChanged;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/** @param array<string, mixed> $attributes */
function panelNotification(User $user, array $attributes = []): DatabaseNotification
{
    return $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => AppointmentApproved::class,
        'data' => ['patient_name' => 'Siti Aminah', 'message' => 'Pendaftaran Siti Aminah disetujui.', 'appointment_id' => 123],
        'read_at' => null,
        ...$attributes,
    ]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 08:00:00', 'UTC'));
    $this->user = User::factory()->withCurrentConsent()->create();
    $this->partialHeaders = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/settings/profile')),
        'X-Inertia-Partial-Component' => 'settings/profile',
        'X-Inertia-Partial-Data' => 'notifications',
    ];
});

it('LIVE-01/04, D-159: tandai satu dibaca redirect kembali dengan flash jumlah seluruh unread tanpa toast dan klik ulang idempoten', function () {
    $first = panelNotification($this->user);
    foreach (range(1, 23) as $index) {
        panelNotification($this->user);
    }
    $other = panelNotification(User::factory()->create());
    expect(route('notifications.read', $first, absolute: false))->toBe('/notifications/'.$first->id.'/read');
    $this->actingAs($this->user)->from(route('profile.edit'))->post(route('notifications.read', $first))
        ->assertRedirect(route('profile.edit'));
    expect($first->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z')
        ->and($other->refresh()->read_at)->toBeNull();
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->hasFlash('unread_count', 23)->missingFlash('toast')->missing('notifications')->missing('unread_count'));
    $this->travel(1)->minutes();
    $this->from(route('profile.edit'))->post(route('notifications.read', $first))->assertRedirect(route('profile.edit'));
    expect($first->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z');
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->hasFlash('unread_count', 23)->missingFlash('toast'));
});

it('LIVE-01/04, D-159: semua dibaca dengan satu UPDATE scoped tanpa mengubah waktu yang sudah dibaca atau morph lain', function () {
    $first = panelNotification($this->user);
    $second = panelNotification($this->user);
    $read = panelNotification($this->user, ['read_at' => now()->subDay()]);
    $before = $read->refresh()->getRawOriginal();
    $other = panelNotification(User::factory()->create());
    $morphId = (string) Str::uuid();
    DB::table('notifications')->insert([
        'id' => $morphId, 'type' => AppointmentApproved::class,
        'notifiable_type' => Patient::class, 'notifiable_id' => $this->user->id, 'data' => '{}',
    ]);
    expect(route('notifications.read-all', absolute: false))->toBe('/notifications/read-all');
    $this->actingAs($this->user);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->from(route('profile.edit'))->post(route('notifications.read-all'))->assertRedirect(route('profile.edit'));
    $updates = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_starts_with($query, 'update `notifications`'));
    DB::disableQueryLog();
    expect($updates)->toHaveCount(1)->and($updates->first())->toContain('`read_at` is null', '`notifiable_type`', '`notifiable_id`')
        ->and($first->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z')
        ->and($second->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z')
        ->and($read->refresh()->getRawOriginal())->toBe($before)->and($other->refresh()->read_at)->toBeNull();
    $this->assertDatabaseHas('notifications', ['id' => $morphId, 'read_at' => null]);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->hasFlash('unread_count', 0)->missingFlash('toast'));
    $this->travel(1)->minutes();
    $this->post(route('notifications.read-all'))->assertRedirect();
    expect($first->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z');
});

it('TC-36, D-159: notifikasi asing tetap 404 dengan read_at utuh dan tanpa flash sukses', function () {
    $foreign = panelNotification(User::factory()->create());
    $before = $foreign->refresh()->getRawOriginal();
    $this->actingAs($this->user)->post(route('notifications.read', $foreign))->assertNotFound();
    expect($foreign->refresh()->getRawOriginal())->toBe($before);
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->missingFlash('unread_count')->missingFlash('toast'));
});

it('D-62/64/92/159: tamu dan gerbang global tetap berlaku untuk kedua POST tanpa menulis notifikasi', function () {
    $notification = panelNotification($this->user);
    $urls = ['/notifications/'.$notification->id.'/read', '/notifications/read-all'];
    foreach ($urls as $url) {
        $this->post($url)->assertRedirect(route('login'));
        $this->postJson($url)->assertUnauthorized();
    }
    $this->user->update(['must_change_password' => true]);
    $this->actingAs($this->user);
    foreach ($urls as $url) {
        $this->post($url)->assertRedirect(route('temporary-password.edit'));
    }
    $this->user->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->user->id)->delete();
    foreach ($urls as $url) {
        $this->post($url)->assertRedirect(route('consent.edit'));
    }
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id]);
    $own = panelNotification($assistant);
    $this->actingAs($assistant);
    foreach (['/notifications/'.$own->id.'/read', '/notifications/read-all'] as $url) {
        $this->post($url)->assertForbidden();
    }
    expect($own->refresh()->read_at)->toBeNull()->and($notification->refresh()->read_at)->toBeNull();
});

it('LIVE-03, DL-53, D-159: request biasa dan partial lain tidak memuat prop atau membaca tabel notifikasi', function () {
    panelNotification($this->user);
    $this->actingAs($this->user);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page->missing('notifications'));
    $this->get(route('profile.edit'), [...$this->partialHeaders, 'X-Inertia-Partial-Data' => 'clinicTimezone'])
        ->assertOk()->assertJsonMissingPath('props.notifications');
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, '`notifications`'));
    DB::disableQueryLog();
    expect($queries)->toBeEmpty();
});

it('LIVE-01, DL-32/53, D-159: partial hanya 20 terbaru milik user dengan whitelist persis dan urutan tie UUID', function () {
    $this->user->assignRole('patient');
    expect(config('clinic.notification_panel_limit'))->toBe(20);
    $other = User::factory()->create();
    panelNotification($other, ['data' => ['message' => 'Notifikasi akun lain']]);
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => AppointmentApproved::class,
        'notifiable_type' => Patient::class, 'notifiable_id' => $this->user->id, 'data' => '{"message":"Morph lain"}',
    ]);
    $expected = [];
    foreach (range(1, 22) as $index) {
        $id = sprintf('00000000-0000-4000-8000-%012d', $index);
        panelNotification($this->user, ['id' => $id, 'read_at' => $index === 22 ? now()->subMinute() : null]);
        $expected[] = [
            'id' => $id, 'patient_name' => 'Siti Aminah', 'message' => 'Pendaftaran Siti Aminah disetujui.',
            'created_at' => '2036-11-11T08:00:00.000000Z', 'read_at' => $index === 22 ? '2036-11-11T07:59:00.000000Z' : null,
            'url' => '/appointments/123',
        ];
    }
    panelNotification($this->user, ['created_at' => now()->subDay()]);
    $expected = array_slice(array_reverse($expected), 0, 20);
    $this->actingAs($this->user)->get(route('profile.edit'), $this->partialHeaders)->assertOk()
        ->assertJsonPath('props.notifications', $expected)->assertDontSee('Notifikasi akun lain')->assertDontSee('Morph lain');
    config(['clinic.notification_panel_limit' => 2]);
    $this->get(route('profile.edit'), $this->partialHeaders)->assertOk()->assertJsonPath('props.notifications', array_slice($expected, 0, 2));
    expect($this->user->unreadNotifications()->count())->toBe(22);
});

it('DL-32, D-159, PK-28a: tujuh class memakai URL server sesuai role dan whitelist membuang seluruh data sisipan', function () {
    $classes = [AppointmentApproved::class, AppointmentRejected::class, AppointmentCancelledBySystem::class,
        AppointmentCancelledByStaff::class, AppointmentCancelledWithSession::class, AppointmentRescheduled::class, SessionChanged::class];
    $patient = User::factory()->withCurrentConsent()->create()->assignRole('patient');
    $staff = User::factory()->doctor()->withCurrentConsent()->create();
    foreach ([$patient, $staff, $this->user] as $recipient) {
        foreach ($classes as $index => $class) {
            panelNotification($recipient, ['type' => $class, 'created_at' => now()->subSeconds($index), 'data' => [
                'appointment_id' => 123, 'patient_name' => 'Siti Aminah', 'message' => 'Pendaftaran Siti Aminah berubah.',
                'url' => 'https://example.invalid', 'phone' => 'RAHASIA_HP', 'account_user_id' => 987,
                'diagnosis' => 'RAHASIA_KLINIS', 'before' => ['state' => 'open'], 'patient_id' => 987,
            ]]);
        }
        $response = $this->actingAs($recipient)->get(route('profile.edit'), $this->partialHeaders)->assertOk()
            ->assertJsonCount(7, 'props.notifications')->assertDontSee('RAHASIA_HP')->assertDontSee('RAHASIA_KLINIS')->assertDontSee('example.invalid');
        $url = $recipient === $patient ? '/appointments/123' : ($recipient === $staff ? '/staff/appointments/123' : null);
        foreach ($response->json('props.notifications') as $item) {
            expect(array_keys($item))->toBe(['id', 'patient_name', 'message', 'created_at', 'read_at', 'url'])
                ->and($item['url'])->toBe($url);
        }
    }
    $patient->givePermissionTo('appointments.manage');
    $this->actingAs($patient)->get(route('profile.edit'), $this->partialHeaders)->assertJsonPath('props.notifications.0.url', '/appointments/123');
    $patient->syncRoles([]);
    $this->get(route('profile.edit'), $this->partialHeaders)->assertJsonPath('props.notifications.0.url', '/staff/appointments/123');
});

it('D-159: tanpa objek atau class dikenal URL null dan prop tamu maupun user tanpa notifikasi berupa array kosong', function () {
    $this->user->assignRole('patient');
    $this->actingAs($this->user)->get(route('profile.edit'), $this->partialHeaders)->assertOk()->assertJsonPath('props.notifications', []);
    foreach ([['type' => 'FutureNotification', 'data' => ['message' => 'Pesan tanpa tujuan', 'appointment_id' => 123]],
        ['data' => ['message' => 'Pesan tanpa tujuan']],
        ['data' => ['message' => 'Pesan tanpa tujuan', 'appointment_id' => 0]],
        ['data' => ['message' => 'Pesan tanpa tujuan', 'appointment_id' => 'https://example.invalid']]] as $attributes) {
        panelNotification($this->user, $attributes);
    }
    $response = $this->get(route('profile.edit'), $this->partialHeaders)->assertOk()->assertJsonCount(4, 'props.notifications');
    foreach ($response->json('props.notifications') as $item) {
        expect($item['url'])->toBeNull()->and($item['patient_name'])->toBeNull();
    }
    auth()->forgetGuards();
    $this->get(route('login'), [...$this->partialHeaders, 'X-Inertia-Partial-Component' => 'auth/login'])
        ->assertOk()->assertJsonPath('props.notifications', []);
});

it('D-159, D-172, D-173: URL delegasi dihitung server untuk kedua class hanya bila viewAny diizinkan', function () {
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $assistant = User::factory()->assistantOf($doctor->doctor()->sole(), Branch::factory()->create())->withCurrentConsent()->create();
    foreach ([$doctor, $assistant, $this->user] as $recipient) {
        foreach ([DelegationRequestSubmitted::class, DelegationRequestReviewed::class] as $class) {
            panelNotification($recipient, ['type' => $class, 'data' => [
                'delegation_request_id' => 123, 'assistant_name' => 'Asisten Contoh', 'status' => 'pending',
                'message' => 'Asisten Contoh mengajukan permintaan delegasi edit.', 'url' => 'https://example.invalid',
            ]]);
        }
        $response = $this->actingAs($recipient)->get(route('profile.edit'), $this->partialHeaders)->assertOk()->assertJsonCount(2, 'props.notifications')
            ->assertDontSee('example.invalid');
        foreach ($response->json('props.notifications') as $item) {
            expect(array_keys($item))->toBe(['id', 'patient_name', 'message', 'created_at', 'read_at', 'url'])
                ->and($item['patient_name'])->toBeNull()->and($item['url'])->toBe($recipient === $this->user ? null : '/staff/delegations?tab=permintaan');
        }
    }
    Role::findByName('doctor')->revokePermissionTo('assistants.manage');
    $this->actingAs($doctor)->get(route('profile.edit'), $this->partialHeaders)->assertJsonPath('props.notifications.0.url', null);
    Role::findByName('assistant')->revokePermissionTo('medical-records.request-change');
    $this->actingAs($assistant)->get(route('profile.edit'), $this->partialHeaders)->assertJsonPath('props.notifications.0.url', null);
});

it('D-173: URL delegasi pada panel tidak menambah query otorisasi untuk setiap notifikasi', function () {
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    panelNotification($doctor, ['type' => DelegationRequestSubmitted::class]);
    $count = function () use ($doctor): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($doctor)->get(route('profile.edit'), $this->partialHeaders)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $count();
    $one = $count();
    foreach (range(1, 4) as $index) {
        panelNotification($doctor, ['type' => DelegationRequestReviewed::class]);
    }
    expect($count())->toBe($one);
});

it('D-159/176: kedua notifikasi perubahan medis hanya memakai URL server jika viewAny lolos tanpa query per item', function () {
    $doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $assistant = User::factory()->assistantOf($doctor->doctor()->sole(), Branch::factory()->create())->withCurrentConsent()->create();
    foreach ([$doctor, $assistant, $this->user] as $actor) {
        foreach ([MedicalChangeRequestSubmitted::class, MedicalChangeRequestReviewed::class] as $class) {
            panelNotification($actor, ['type' => $class, 'data' => ['change_request_id' => 123, 'patient_name' => 'Pasien Fiktif',
                'message' => 'Permintaan Pasien Fiktif berubah.', 'url' => 'https://example.invalid', 'before_values' => ['diagnosis' => 'RAHASIA_KLINIS']]]);
        }
        $response = $this->actingAs($actor)->get(route('profile.edit'), $this->partialHeaders)->assertOk()->assertJsonCount(2, 'props.notifications')
            ->assertDontSee('RAHASIA_KLINIS')->assertDontSee('example.invalid');
        foreach ($response->json('props.notifications') as $item) {
            expect(array_keys($item))->toBe(['id', 'patient_name', 'message', 'created_at', 'read_at', 'url'])
                ->and($item['url'])->toBe($actor === $this->user ? null : '/staff/change-requests');
        }
    }
    $count = function () use ($doctor): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->actingAs($doctor)->get(route('profile.edit'), $this->partialHeaders)->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    };
    $count();
    $one = $count();
    foreach (range(1, 4) as $index) {
        panelNotification($doctor, ['type' => MedicalChangeRequestSubmitted::class]);
    }
    expect($count())->toBe($one);
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    $this->actingAs($doctor)->get(route('profile.edit'), $this->partialHeaders)->assertJsonPath('props.notifications.0.url', null);
    Role::findByName('assistant')->revokePermissionTo('medical-records.request-change');
    $this->actingAs($assistant)->get(route('profile.edit'), $this->partialHeaders)->assertJsonPath('props.notifications.0.url', null);
});
