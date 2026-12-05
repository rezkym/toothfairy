<?php

use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:20:00', 'UTC'));
    $this->user = User::factory()->withCurrentConsent()->create();
    $this->countUrl = '/polling/notifications/unread-count';
});

it('LIVE-03, D-156: unread_count integer nol dan hanya read_at null milik user login tanpa payload notifikasi', function () {
    $this->actingAs($this->user)->getJson($this->countUrl)->assertOk()->assertExactJson(['unread_count' => 0]);
    $other = User::factory()->withCurrentConsent()->create();
    foreach ([$this->user, $this->user, $other, $other, $other] as $recipient) {
        $recipient->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\AppointmentApproved',
            'data' => ['message' => 'Isi notifikasi privat', 'patient_name' => 'Nama privat'], 'read_at' => null,
        ]);
    }
    $this->user->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\AppointmentApproved', 'data' => [], 'read_at' => now(),
    ]);
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\AppointmentApproved',
        'notifiable_type' => Patient::class, 'notifiable_id' => $this->user->id, 'data' => '{}', 'read_at' => null,
    ]);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson($this->countUrl.'?user_id='.$other->id)->assertOk()->assertExactJson(['unread_count' => 2])
        ->assertDontSee('Isi notifikasi privat')->assertDontSee('Nama privat');
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'from `notifications`'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1)->and($queries->first())->toContain('count(*)', '`read_at` is null', '`notifiable_type`');
    $this->assertDatabaseCount('notifications', 7);
    expect($this->user->unreadNotifications()->count())->toBe(2);
    $this->actingAs($other)->getJson($this->countUrl)->assertOk()->assertExactJson(['unread_count' => 3]);
    expect(route('polling.notifications.unread-count', absolute: false))->toBe($this->countUrl);
});

it('D-156: unread count tersedia untuk semua role login tanpa permission tambahan', function () {
    $doctor = Doctor::factory()->create();
    $branch = Branch::factory()->create();
    foreach (['patient', 'doctor', 'assistant', 'admin', 'superadmin'] as $role) {
        $user = $role === 'assistant'
            ? User::factory()->assistantOf($doctor, $branch)->withCurrentConsent()->create()
            : User::factory()->withCurrentConsent()->create()->assignRole($role);
        $this->actingAs($user)->getJson($this->countUrl)->assertOk()->assertExactJson(['unread_count' => 0]);
    }
});

it('D-62/64/155/156: tamu dan gerbang global password consent onboarding tetap berlaku pada hitungan', function () {
    $this->get($this->countUrl)->assertRedirect(route('login'));
    $this->getJson($this->countUrl)->assertUnauthorized();
    $this->user->update(['must_change_password' => true]);
    $this->actingAs($this->user)->getJson($this->countUrl)->assertRedirect(route('temporary-password.edit'));
    $this->user->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->user->id)->delete();
    $this->getJson($this->countUrl)->assertRedirect(route('consent.edit'));
    $assistant = User::factory()->withCurrentConsent()->create()->assignRole('assistant');
    $assignment = DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $assistant->id]);
    $this->actingAs($assistant)->getJson($this->countUrl)->assertRedirect(route('staff.onboarding.show', $assignment));
});

it('DL-33, D-155/156: hitungan membatasi 120 request lalu 429 Retry-After dan pulih detik ke-60', function () {
    $this->actingAs($this->user);
    expect(config('clinic.polling_requests_per_minute'))->toBe(120);
    for ($attempt = 0; $attempt < 120; $attempt++) {
        $this->getJson($this->countUrl)->assertOk();
    }
    $this->getJson($this->countUrl)->assertTooManyRequests()->assertHeader('Retry-After', '60');
    $this->travel(60)->seconds();
    $this->getJson($this->countUrl)->assertOk();
});
