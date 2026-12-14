<?php

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
| Admin cabang membuat undangan asisten untuk dokter yang berpraktik di cabangnya (PK-06, D-628 butir 1): `POST admin/doctors/{doctor}/assistant-invites`.
| Harapan: undangan terikat satu dokter + satu cabang yang dipegang Admin tempat dokter berpraktik AKTIF (banyak cabang → wajib pilih);
| syarat sama dengan jalur dokter (praktik/dokter/cabang aktif; kode hash saja, tampil sekali, tanpa cache; audit tanpa kode);
| `created_by_user_id` = Admin; dokter di luar cabang Admin 404; Superadmin, dokter, asisten, pasien 403; jalur dokter tidak berubah.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $clinic = Clinic::factory()->create();
    $this->a = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Alpha']);
    $this->b = Branch::factory()->create(['clinic_id' => $clinic->id, 'name' => 'Cabang Beta']);
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor;
    $this->pairA = DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->a->id]);
    $this->outsider = Doctor::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->outsider->id, 'branch_id' => $this->b->id]);
    $this->adminA = User::factory()->withCurrentConsent()->adminOf($this->a)->create();
    $this->adminAB = User::factory()->withCurrentConsent()->adminOf($this->a, $this->b)->create();
    $this->adminNone = User::factory()->withCurrentConsent()->adminOf()->create();
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->url = fn (Doctor $doctor): string => route('admin.doctors.assistant-invites.store', $doctor);
});

it('D-628 butir 1: Admin membuat undangan untuk dokter di cabangnya; kode sekali tanpa cache, hash saja, dibuat oleh Admin, cabang otomatis bila satu', function (?int $days) {
    Log::spy();

    $response = $this->actingAs($this->adminA)->postJson(($this->url)($this->doctor), $days === null ? [] : ['valid_days' => $days])
        ->assertCreated()->assertExactJsonStructure(['code', 'toast' => ['type', 'message']])
        ->assertJsonPath('toast', ['type' => 'success', 'message' => 'Undangan asisten berhasil dibuat.']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $code = $response->json('code');
    $invite = DoctorAssistantInvite::query()->sole();
    expect($code)->toMatch('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/')
        ->and($invite->code_hash)->toBe(hash('sha256', $code))->and($invite->doctor_id)->toBe($this->doctor->id)
        ->and($invite->branch_id)->toBe($this->a->id)->and($invite->created_by_user_id)->toBe($this->adminA->id)
        ->and($invite->expires_at->equalTo(now()->addDays($days ?? 7)))->toBeTrue()->and($invite->max_uses)->toBe(1)->and($invite->used_count)->toBe(0);
    foreach (['doctor_assistant_invites', 'activity_log', 'sessions'] as $table) {
        expect(DB::table($table)->get()->toJson())->not->toContain($code);
    }
    foreach (['log', 'debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('create_assistant_invite')->and($audit->log_name)->toBe('access')->and($audit->causer_id)->toBe($this->adminA->id)
        ->and($audit->properties->all())->toEqual([
            'giver_user_id' => $this->adminA->id, 'receiver_user_id' => null,
            'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->a->id, 'invite_id' => $invite->id, 'assignment_id' => null],
            'before' => ['status' => null], 'after' => ['status' => 'pending'],
        ]);
})->with([null, 1, 30]);

it('D-628 butir 1: undangan Admin tampil di daftar undangan dokter cabangnya dan kode tidak ikut', function () {
    $code = $this->actingAs($this->adminA)->postJson(($this->url)($this->doctor), [])->assertCreated()->json('code');

    $response = $this->getJson(route('admin.doctors.assistant-invites.index', $this->doctor))->assertOk();
    expect($response->json('invites'))->toHaveCount(1)->and($response->getContent())->not->toContain($code);
});

it('D-628 butir 1: Admin dua cabang wajib memilih cabang tempat dokter berpraktik aktif; hasilnya terikat cabang itu', function () {
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->b->id]);

    $this->actingAs($this->adminAB)->postJson(($this->url)($this->doctor), [])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_id' => 'Cabang wajib diisi.']);
    $this->assertDatabaseCount('doctor_assistant_invites', 0);

    $this->postJson(($this->url)($this->doctor), ['branch_id' => $this->b->id])->assertCreated();
    expect(DoctorAssistantInvite::query()->sole()->branch_id)->toBe($this->b->id);
});

it('D-628 butir 3: Admin dua cabang tanpa praktik dokter di salah satu cabangnya — cabang itu 422 tanpa membuka cabang lain', function () {
    $response = $this->actingAs($this->adminAB)->postJson(($this->url)($this->doctor), ['branch_id' => $this->b->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_id' => 'Cabang praktik tidak tersedia. Silakan pilih cabang lain.']);

    expect($response->getContent())->not->toContain('Cabang Beta');
    $this->assertDatabaseCount('doctor_assistant_invites', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-628 butir 3: cabang di luar lingkup Admin atau tidak ada di isian ditolak 422 tanpa undangan atau audit', function (string $case) {
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->b->id]);
    $branchId = $case === 'tidak ada' ? 999999 : $this->b->id;

    $response = $this->actingAs($this->adminA)->postJson(($this->url)($this->doctor), ['branch_id' => $branchId])
        ->assertUnprocessable()->assertJsonValidationErrors(['branch_id' => 'Cabang praktik tidak tersedia. Silakan pilih cabang lain.']);

    expect($response->getContent())->not->toContain('Cabang Beta');
    $this->assertDatabaseCount('doctor_assistant_invites', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['cabang lain', 'tidak ada']);

it('D-628 butir 1: praktik nonaktif atau cabang nonaktif ditolak 422 seperti jalur dokter; dokter nonaktif 403', function (string $case) {
    match ($case) {
        'praktik nonaktif' => $this->pairA->update(['is_active' => false]),
        'cabang nonaktif' => $this->a->update(['is_active' => false]),
        'dokter nonaktif' => $this->doctor->update(['is_active' => false]),
    };

    $request = $this->actingAs($this->adminA)->postJson(($this->url)($this->doctor), ['branch_id' => $this->a->id]);
    $case === 'dokter nonaktif' ? $request->assertForbidden() : $request->assertUnprocessable()->assertJsonValidationErrors('branch_id');

    $this->assertDatabaseCount('doctor_assistant_invites', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['praktik nonaktif', 'cabang nonaktif', 'dokter nonaktif']);

it('D-628 butir 1: masa berlaku di luar 1–30 hari atau bukan angka ditolak 422', function (mixed $days) {
    $this->actingAs($this->adminA)->postJson(($this->url)($this->doctor), ['valid_days' => $days])
        ->assertUnprocessable()->assertJsonValidationErrors('valid_days');

    $this->assertDatabaseCount('doctor_assistant_invites', 0);
})->with([0, 31, 'tujuh', 1.5, [[]]]);

it('D-628, TC-36: dokter yang tidak berpraktik di cabang Admin dan ID yang hilang memberi 404 tanpa undangan atau audit', function () {
    $this->actingAs($this->adminA)->postJson(($this->url)($this->outsider), ['branch_id' => $this->b->id])->assertNotFound();
    $this->postJson(route('admin.doctors.assistant-invites.store', Doctor::query()->max('id') + 100), [])->assertNotFound();

    $this->assertDatabaseCount('doctor_assistant_invites', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-628, D-241 butir 1, TC-36: Superadmin, Admin tanpa cabang, dokter (termasuk pemilik), asisten, dan pasien ditolak 403; tamu 401', function () {
    foreach (['superadmin' => $this->superadmin, 'admin tanpa cabang' => $this->adminNone, 'dokter pemilik' => $this->owner] as $actor) {
        $this->actingAs($actor)->postJson(($this->url)($this->doctor), ['branch_id' => $this->a->id])->assertForbidden();
    }
    foreach (['assistant', 'patient'] as $role) {
        $this->actingAs(User::factory()->withCurrentConsent()->create()->assignRole($role))->postJson(($this->url)($this->doctor), ['branch_id' => $this->a->id])->assertForbidden();
    }
    auth()->forgetGuards();
    $this->postJson(($this->url)($this->doctor), ['branch_id' => $this->a->id])->assertUnauthorized();

    $this->assertDatabaseCount('doctor_assistant_invites', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-628: Admin tidak dapat menyelipkan dokter, pembuat, status, atau kode lewat isian', function () {
    $this->actingAs($this->adminA)->postJson(($this->url)($this->doctor), [
        'branch_id' => $this->a->id, 'doctor_id' => $this->outsider->id, 'created_by_user_id' => $this->owner->id,
        'status' => 'accepted', 'max_uses' => 99, 'code_hash' => hash('sha256', 'ZZZZZZZZ'),
    ])->assertCreated();

    $invite = DoctorAssistantInvite::query()->sole();
    expect($invite->doctor_id)->toBe($this->doctor->id)->and($invite->created_by_user_id)->toBe($this->adminA->id)
        ->and($invite->status->value)->toBe('pending')->and($invite->max_uses)->toBe(1);
});

it('D-628 butir 1: jalur dokter tidak berubah — dokter tetap membuat undangan lewat rute staf dan dibuat oleh dokter', function () {
    $this->actingAs($this->owner)->postJson('/staff/assistant-invites', ['branch_id' => $this->a->id])->assertCreated();

    expect(DoctorAssistantInvite::query()->sole()->created_by_user_id)->toBe($this->owner->id);
});

it('D-628 butir 5: flag can_invite pada halaman Dokter hanya untuk Admin berlingkup; pengaturan masa berlaku dari config', function () {
    $this->actingAs($this->adminA)->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->where('can_invite', true)
        ->where('invite_settings', ['valid_days_default' => 7, 'valid_days_min' => 1, 'valid_days_max' => 30]));
    $this->actingAs($this->superadmin)->get('/admin/doctors')->assertInertia(fn (Assert $page) => $page->where('can_invite', false));
});
