<?php

use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

dataset('route cabang admin berparameter', [
    'ubah cabang' => ['admin.branches.update', 'patch', ['name' => 'Sisipan']],
]);

it('TC-36, ACCESS-08, D-76: mengganti ID cabang tidak membuka akses akun tanpa izin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('patient');
    $branches = Branch::factory()->count(2)->create();
    foreach ($branches as $branch) {
        $before = $branch->refresh()->getRawOriginal();
        $this->actingAs($user)->{$method}(route($routeName, $branch), $payload)->assertForbidden();
        expect($branch->refresh()->getRawOriginal())->toBe($before);
    }
})->with('route cabang admin berparameter');

it('TC-36, ACCESS-08, D-76: cabang tidak ditemukan memberi 404 pada admin berizin', function (string $routeName, string $method, array $payload) {
    $user = User::factory()->withCurrentConsent()->create();
    $user->assignRole('superadmin');
    $missingId = (Branch::query()->max('id') ?? 0) + 1;
    $this->actingAs($user)->{$method}(route($routeName, $missingId), $payload)->assertNotFound();
})->with('route cabang admin berparameter');

dataset('route keluarga berparameter', [
    'lengkapi identitas' => ['patient.family-members.update', 'patch', ['address' => 'Sisipan']],
]);

it('TC-36, AUTH-16, D-70: pasien akun lain dan offline memberi 404 tanpa perubahan', function (string $routeName, string $method, array $payload) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    foreach ([User::factory()->create()->id, null] as $accountUserId) {
        $patient = Patient::factory()->create(['account_user_id' => $accountUserId]);
        $before = $patient->refresh()->getRawOriginal();
        $this->actingAs($owner)->{$method}(route($routeName, $patient), $payload)->assertNotFound();
        expect($patient->refresh()->getRawOriginal())->toBe($before);
    }
})->with('route keluarga berparameter');

it('TC-36, D-70: identitas pasien tidak ditemukan tetap 404', function (string $routeName, string $method, array $payload) {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $missingId = Patient::query()->max('id') + 1;
    $this->actingAs($owner)->{$method}(route($routeName, $missingId), $payload)->assertNotFound();
})->with('route keluarga berparameter');

it('TC-36, PRD Q62: akun asal kehilangan daftar dan akses ubah segera setelah pasien pindah', function () {
    $owner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $newOwner = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $patient = Patient::factory()->create(['account_user_id' => $owner->id]);
    $patient->update(['account_user_id' => $newOwner->id]);

    $this->actingAs($owner)->get(route('patient.family-members.index'))->assertInertia(fn (Assert $page) => $page
        ->component('patient/family-members/index')->has('familyMembers', 1));
    $this->patch(route('patient.family-members.update', $patient), ['address' => 'Ditolak'])->assertNotFound();
    $this->actingAs($newOwner)->patch(route('patient.family-members.update', $patient), ['address' => 'Pemilik baru'])
        ->assertSessionHasNoErrors()->assertRedirect(route('patient.family-members.index'));
    expect($patient->refresh()->address)->toBe('Pemilik baru');
});
