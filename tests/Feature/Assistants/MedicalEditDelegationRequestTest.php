<?php

use App\Actions\Assistants\ApproveMedicalEditDelegationRequest;
use App\Actions\Assistants\RejectMedicalEditDelegationRequest;
use App\Actions\Assistants\RequestMedicalEditDelegation;
use App\Enums\AssignmentStatus;
use App\Enums\DelegationRequestStatus;
use App\Enums\DelegationStatus;
use App\Http\Resources\NotificationResource;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use App\Notifications\DelegationRequestReviewed;
use App\Notifications\DelegationRequestSubmitted;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Contoh']);
    $this->validUntil = now()->addDays(3);
    $this->payload = fn (array $overrides = []): array => [
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id,
        'requested_fields' => ['diagnosis', 'odontogram'], 'can_manage_visibility' => true,
        'requested_valid_until' => $this->validUntil->toISOString(), 'reason' => 'Alasan permintaan fiktif', ...$overrides,
    ];
    $this->pending = fn (array $overrides = []): MedicalEditDelegationRequest => MedicalEditDelegationRequest::factory()->create([
        ...($this->payload)(), 'assistant_user_id' => $this->assistant->id, ...$overrides,
    ]);
    $this->submit = fn (array $overrides = []) => $this->actingAs($this->assistant)->postJson('/staff/delegation-requests', ($this->payload)($overrides));
    $this->auditProperties = fn (MedicalEditDelegationRequest $request, ?string $before): array => [
        'giver_user_id' => $this->owner->id, 'receiver_user_id' => $this->assistant->id,
        'scope' => ['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'delegation_request_id' => $request->id],
        'before' => ['status' => $before],
        'after' => [
            'status' => $request->status->value, 'requested_fields' => ['diagnosis', 'odontogram'],
            'requested_valid_until' => $this->validUntil->toISOString(), 'can_manage_visibility' => true,
            'reviewed_by_user_id' => $request->reviewed_by_user_id, 'reviewed_at' => $request->reviewed_at?->toISOString(),
            'medical_edit_delegation_id' => $request->medical_edit_delegation_id,
        ],
    ];
});

it('ACCESS-10, D-32/D-172: asisten mengajukan pending ke dokter assignment aktif, notifikasi database, audit access dan toast', function () {
    $this->actingAs($this->assistant)->from('/staff/dashboard')->post('/staff/delegation-requests', ($this->payload)([
        'assistant_user_id' => $this->owner->id, 'status' => 'approved', 'reviewed_by_user_id' => $this->owner->id,
        'medical_edit_delegation_id' => 99999, 'review_note' => 'Sisipan',
    ]))->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $request = MedicalEditDelegationRequest::query()->sole();
    expect($request->status)->toBe(DelegationRequestStatus::Pending)->and($request->assistant_user_id)->toBe($this->assistant->id)
        ->and($request->doctor_id)->toBe($this->doctor->id)->and($request->branch_id)->toBe($this->branch->id)
        ->and($request->reason)->toBe('Alasan permintaan fiktif')->and($request->review_note)->toBeNull()
        ->and($request->reviewed_by_user_id)->toBeNull()->and($request->reviewed_at)->toBeNull()->and($request->medical_edit_delegation_id)->toBeNull();
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-edit-rights')->and($audit->description)->toBe('request_medical_edit_delegation')
        ->and($audit->causer_id)->toBe($this->assistant->id)->and($audit->subject_type)->toBe(MedicalEditDelegationRequest::class)
        ->and($audit->subject_id)->toBe($request->id)->and($audit->properties->all())->toEqual(($this->auditProperties)($request, null));
    $notification = $this->owner->notifications()->sole();
    expect($notification->type)->toBe(DelegationRequestSubmitted::class)->and($notification->read_at)->toBeNull()
        ->and($notification->data)->toBe([
            'delegation_request_id' => $request->id, 'assistant_name' => 'Asisten Contoh', 'status' => 'pending',
            'message' => 'Asisten Contoh mengajukan permintaan delegasi edit.',
        ]);
    $httpRequest = Request::create('/staff/dashboard');
    $httpRequest->setUserResolver(fn () => $this->owner);
    expect((new NotificationResource($notification))->resolve($httpRequest))->toBe([
        'id' => $notification->id, 'patient_name' => null, 'message' => $notification->data['message'],
        'created_at' => $notification->created_at->toISOString(), 'read_at' => null, 'url' => '/staff/delegations?tab=permintaan',
    ]);
    $this->assertDatabaseCount('notifications', 1);
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Permintaan delegasi edit berhasil diajukan.',
    ]));
});

it('D-36/D-172: field kosong hanya sah dengan izin tampilan', function () {
    ($this->submit)(['requested_fields' => [], 'can_manage_visibility' => false])->assertUnprocessable()->assertJsonValidationErrors('requested_fields')
        ->assertJsonPath('errors.requested_fields.0', 'Pilih minimal satu field, atau izinkan mengatur apa yang dilihat pasien.');
    ($this->submit)(['requested_fields' => []])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalEditDelegationRequest::query()->sole()->requested_fields)->toBe([]);
});

it('D-36/D-172: izin tampilan bernilai false bila tidak dikirim', function () {
    $payload = ($this->payload)();
    unset($payload['can_manage_visibility']);
    $this->actingAs($this->assistant)->postJson('/staff/delegation-requests', $payload)->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalEditDelegationRequest::query()->orderByDesc('id')->firstOrFail()->can_manage_visibility)->toBeFalse();
});

it('D-36/D-172: internal_note enum ganda dan field tidak hadir ditolak sebelum tulis', function (array $overrides, string $key, string $message) {
    $payload = ($this->payload)($overrides);
    if ($overrides === []) {
        unset($payload['requested_fields']);
    }
    $response = $this->actingAs($this->assistant)->postJson('/staff/delegation-requests', $payload)->assertUnprocessable()->assertJsonValidationErrors($key);
    expect($response->json('errors')[$key][0])->toBe($message);
    $this->assertDatabaseCount('medical_edit_delegation_requests', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([
    [['requested_fields' => ['internal_note']], 'requested_fields', 'Catatan internal tidak dapat didelegasikan.'],
    [['requested_fields' => ['bukan_field']], 'requested_fields.0', 'Field delegasi yang dipilih tidak valid.'],
    [['requested_fields' => ['diagnosis', 'diagnosis']], 'requested_fields.0', 'Field delegasi memiliki nilai ganda.'],
    [[], 'requested_fields', 'Field delegasi wajib ada.'],
    [['requested_fields' => 'diagnosis'], 'requested_fields', 'Field delegasi harus berupa daftar.'],
]);

it('D-38/D-172: alasan tanggal dokter cabang dan boolean wajib valid', function () {
    foreach (['doctor_id', 'branch_id', 'reason', 'requested_valid_until'] as $key) {
        $payload = ($this->payload)();
        unset($payload[$key]);
        $this->actingAs($this->assistant)->postJson('/staff/delegation-requests', $payload)->assertUnprocessable()->assertJsonValidationErrors($key);
    }
    foreach ([null, '', 'bukan-tanggal', now()->subSecond()->toISOString(), now()->toISOString()] as $date) {
        ($this->submit)(['requested_valid_until' => $date])->assertUnprocessable()->assertJsonValidationErrors('requested_valid_until');
    }
    foreach (['doctor_id' => 'abc', 'branch_id' => 'abc', 'reason' => ' ', 'can_manage_visibility' => 'abc'] as $key => $value) {
        ($this->submit)([$key => $value])->assertUnprocessable()->assertJsonValidationErrors($key);
    }
    ($this->submit)(['requested_valid_until' => now()->toISOString()])->assertJsonPath('errors.requested_valid_until.0', 'Berlaku sampai harus di masa depan.');
    $this->assertDatabaseCount('medical_edit_delegation_requests', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-502/D-597 §4.8: permintaan tepat 30 hari diterima', function () {
    ($this->submit)(['requested_valid_until' => now()->addDays(30)->setTimezone('Asia/Makassar')->format('Y-m-d\TH:i:sP')])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalEditDelegationRequest::query()->sole()->requested_valid_until->equalTo(now()->addDays(30)))->toBeTrue();
});

it('D-502/D-597 §4.8: permintaan lebih dari 30 hari satu menit ditolak tanpa efek samping', function () {
    ($this->submit)(['requested_valid_until' => now()->addDays(30)->addMinute()->toISOString()])
        ->assertUnprocessable()->assertJsonPath('errors.requested_valid_until.0', 'Berlaku sampai paling lama 30 hari dari sekarang.');
    $this->assertDatabaseCount('medical_edit_delegation_requests', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-597 §4.8: halaman permintaan menerima batas 30 hari dari server', function () {
    $this->actingAs($this->assistant)->get('/staff/delegations')
        ->assertInertia(fn (Assert $page) => $page->where('maxDelegationValidUntil', now()->addDays(30)->toISOString()));
});

it('ACCESS-10, D-172: hanya assignment aktif pada dokter dan cabang yang diminta boleh mengajukan', function (string $case) {
    $overrides = [];
    match ($case) {
        'dokter lain' => $overrides['doctor_id'] = Doctor::factory()->create()->id,
        'dokter hilang' => $overrides['doctor_id'] = Doctor::query()->max('id') + 1000,
        'cabang lain' => $overrides['branch_id'] = Branch::factory()->create()->id,
        'cabang hilang' => $overrides['branch_id'] = Branch::query()->max('id') + 1000,
        'pending' => DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::PendingConfiguration]),
        'revoked' => DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]),
        'praktik nonaktif' => DoctorBranch::query()->update(['is_active' => false]),
        'cabang nonaktif' => $this->branch->update(['is_active' => false]),
    };
    if ($case === 'revoked') {
        DoctorAssistantAssignment::factory()->create([
            'assistant_user_id' => $this->assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    if ($case === 'pending') {
        // Onboarding menolak HTTP sebelum handler bila ada assignment PendingConfiguration (D-92).
        // Aturan bisnis yang sama tetap harus 422 saat Action dipanggil langsung.
        try {
            app(RequestMedicalEditDelegation::class)->handle(($this->payload)($overrides), $this->assistant);
            $this->fail('Assignment pending tidak boleh mengajukan permintaan delegasi.');
        } catch (ValidationException $exception) {
            expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
                'doctor_id' => ['Anda tidak memiliki penugasan aktif dengan dokter di cabang tersebut.'],
            ]);
        }
    } else {
        ($this->submit)($overrides)->assertUnprocessable()->assertJsonValidationErrors('doctor_id')
            ->assertJsonPath('errors.doctor_id.0', 'Anda tidak memiliki penugasan aktif dengan dokter di cabang tersebut.');
    }
    $this->assertDatabaseCount('medical_edit_delegation_requests', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(['dokter lain', 'dokter hilang', 'cabang lain', 'cabang hilang', 'pending', 'revoked', 'praktik nonaktif', 'cabang nonaktif']);

it('ACCESS-10, D-172: pengajuan wajib assistant dan permission, tanpa bypass permission manual role lain', function () {
    foreach (['doctor', 'patient', 'admin', 'superadmin'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $actor->givePermissionTo('medical-records.request-change');
        $this->actingAs($actor)->postJson('/staff/delegation-requests', ($this->payload)())->assertForbidden();
    }
    Role::findByName('assistant')->revokePermissionTo('medical-records.request-change');
    ($this->submit)()->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-505/D-598 §4.8: pending menghalangi permintaan ganda tanpa audit atau notifikasi baru', function (bool $expired) {
    ($this->submit)()->assertRedirect()->assertSessionHasNoErrors();
    if ($expired) {
        $this->travelTo($this->validUntil->addMinute());
    }

    ($this->submit)(['requested_valid_until' => now()->addDay()->toISOString()])
        ->assertUnprocessable()->assertJsonPath('errors.doctor_id.0', 'Permintaan Anda masih menunggu jawaban dokter.');
    $this->assertDatabaseCount('medical_edit_delegation_requests', 1);
    $this->assertDatabaseCount('notifications', 1);
    $this->assertDatabaseCount('activity_log', 1);
})->with(['belum lewat' => false, 'sudah lewat' => true]);

it('D-505/D-598 §4.8: permintaan lain atau yang sudah diputuskan tidak menghalangi pengajuan', function (string $case) {
    ($this->pending)(match ($case) {
        'cabang lain' => ['branch_id' => Branch::factory()->create()->id],
        'dokter lain' => ['doctor_id' => Doctor::factory()->create()->id],
        'asisten lain' => ['assistant_user_id' => User::factory()->create()->id],
        'approved' => ['status' => DelegationRequestStatus::Approved],
        'rejected' => ['status' => DelegationRequestStatus::Rejected],
    });

    ($this->submit)()->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('medical_edit_delegation_requests', 2);
})->with(['cabang lain', 'dokter lain', 'asisten lain', 'approved', 'rejected']);

it('D-32/D-38/D-172: setujui persis permintaan dengan Grant, FK reviewer audit ganda notifikasi dan toast', function (bool $visibilityOnly) {
    $request = ($this->pending)($visibilityOnly ? ['requested_fields' => []] : []);
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/delegation-requests/'.$request->id.'/approve', [
        'requested_fields' => ['internal_note'], 'requested_valid_until' => '2099-01-01', 'branch_id' => 99999,
        'can_manage_visibility' => false, 'review_note' => 'Sisipan',
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $request->refresh();
    $delegation = MedicalEditDelegation::query()->sole();
    expect($request->status)->toBe(DelegationRequestStatus::Approved)->and($request->medical_edit_delegation_id)->toBe($delegation->id)
        ->and($request->reviewed_by_user_id)->toBe($this->owner->id)->and($request->reviewed_at->equalTo(now()))->toBeTrue()
        ->and($request->review_note)->toBeNull()->and($delegation->only(['doctor_id', 'assistant_user_id', 'branch_id', 'allowed_fields', 'can_manage_visibility']))->toBe([
            'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
            'allowed_fields' => $visibilityOnly ? [] : ['diagnosis', 'odontogram'], 'can_manage_visibility' => true,
        ])->and($delegation->status)->toBe(DelegationStatus::Active)->and($delegation->valid_until->equalTo($this->validUntil))->toBeTrue();
    $audit = Activity::query()->where('description', 'approve_medical_edit_delegation_request')->sole();
    $properties = ($this->auditProperties)($request, 'pending');
    $properties['after']['requested_fields'] = $visibilityOnly ? [] : ['diagnosis', 'odontogram'];
    expect($audit->log_name)->toBe('medical-edit-rights')->and($audit->causer_id)->toBe($this->owner->id)
        ->and($audit->subject_type)->toBe(MedicalEditDelegationRequest::class)->and($audit->subject_id)->toBe($request->id)
        ->and($audit->properties->all())->toEqual($properties)
        ->and(Activity::query()->where('description', 'grant_medical_edit_delegation')->sole()->subject_id)->toBe($delegation->id);
    $this->assertDatabaseCount('activity_log', 2);
    $notification = $this->assistant->notifications()->sole();
    expect($notification->type)->toBe(DelegationRequestReviewed::class)->and($notification->data)->toBe([
        'delegation_request_id' => $request->id, 'assistant_name' => 'Asisten Contoh', 'status' => 'approved',
        'message' => 'Permintaan delegasi edit untuk Asisten Contoh disetujui.',
    ]);
    $this->assertDatabaseCount('notifications', 1);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Permintaan delegasi edit untuk Asisten Contoh berhasil disetujui.',
    ]));
})->with([false, true]);

it('D-32/D-172: tolak wajib catatan, tanpa delegasi, audit access, notifikasi dan toast', function () {
    $request = ($this->pending)();
    foreach ([[], ['review_note' => null], ['review_note' => ' '], ['review_note' => ['catatan']]] as $body) {
        $this->actingAs($this->owner)->postJson('/staff/delegation-requests/'.$request->id.'/reject', $body)
            ->assertUnprocessable()->assertJsonValidationErrors('review_note');
    }
    $this->assertDatabaseCount('activity_log', 0);
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/delegation-requests/'.$request->id.'/reject', [
        'review_note' => 'Catatan penolakan fiktif', 'status' => 'approved', 'medical_edit_delegation_id' => 99999,
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $request->refresh();
    expect($request->status)->toBe(DelegationRequestStatus::Rejected)->and($request->review_note)->toBe('Catatan penolakan fiktif')
        ->and($request->reviewed_by_user_id)->toBe($this->owner->id)->and($request->reviewed_at->equalTo(now()))->toBeTrue()
        ->and($request->medical_edit_delegation_id)->toBeNull();
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-edit-rights')->and($audit->description)->toBe('reject_medical_edit_delegation_request')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_id)->toBe($request->id)
        ->and($audit->properties->all())->toEqual(($this->auditProperties)($request, 'pending'));
    $notification = $this->assistant->notifications()->sole();
    expect($notification->type)->toBe(DelegationRequestReviewed::class)->and($notification->data)->toBe([
        'delegation_request_id' => $request->id, 'assistant_name' => 'Asisten Contoh', 'status' => 'rejected',
        'message' => 'Permintaan delegasi edit untuk Asisten Contoh ditolak.',
    ]);
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->assertDatabaseCount('notifications', 1);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Permintaan delegasi edit untuk Asisten Contoh berhasil ditolak.',
    ]));
});

it('D-38/D-172: approval menolak tanggal tepat sekarang dan lewat serta assignment tidak aktif tanpa efek samping', function (string $case) {
    $request = ($this->pending)();
    match ($case) {
        'tepat waktu' => $this->travelTo($this->validUntil),
        'lewat waktu' => $this->travelTo($this->validUntil->addSecond()),
        'assignment revoked' => DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]),
        'assignment pending' => DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::PendingConfiguration]),
        'praktik nonaktif' => DoctorBranch::query()->update(['is_active' => false]),
        'cabang nonaktif' => $this->branch->update(['is_active' => false]),
    };
    $key = str_contains($case, 'waktu') ? 'requested_valid_until' : 'delegation_request';
    $message = $key === 'requested_valid_until' ? 'Berlaku sampai harus di masa depan.' : 'Penugasan asisten di cabang ini sudah tidak aktif.';
    $before = $request->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->postJson('/staff/delegation-requests/'.$request->id.'/approve')->assertUnprocessable()->assertJsonValidationErrors($key)
        ->assertJsonPath('errors.'.$key.'.0', $message);
    expect($request->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(['tepat waktu', 'lewat waktu', 'assignment revoked', 'assignment pending', 'praktik nonaktif', 'cabang nonaktif']);

it('D-172: dokter tetap dapat menolak permintaan setelah assignment dicabut dan masa berlaku lewat', function () {
    $request = ($this->pending)();
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]);
    $this->travelTo($this->validUntil->addDay());
    $this->actingAs($this->owner)->post('/staff/delegation-requests/'.$request->id.'/reject', ['review_note' => 'Sudah tidak diperlukan'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe(DelegationRequestStatus::Rejected);
});

it('D-38/D-172: tanggal yang habis ketika menunggu kunci assignment menolak pengajuan dan persetujuan secara atomik', function (string $action) {
    $request = $action === 'approve' ? ($this->pending)() : null;
    DB::listen(function (QueryExecuted $query): void {
        if (str_contains($query->sql, 'doctor_assistant_assignments') && str_contains($query->sql, 'for update')) {
            // Menirukan waktu yang berlalu saat query menunggu kunci; bukan pengujian konkurensi antarproses.
            $this->travelTo($this->validUntil);
        }
    });
    $response = $action === 'approve'
        ? $this->actingAs($this->owner)->postJson('/staff/delegation-requests/'.$request->id.'/approve')
        : ($this->submit)();
    $response->assertUnprocessable()->assertJsonPath('errors.requested_valid_until.0', 'Berlaku sampai harus di masa depan.');
    $this->assertDatabaseCount('medical_edit_delegation_requests', $request === null ? 0 : 1);
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
    if ($request !== null) {
        expect($request->refresh()->status)->toBe(DelegationRequestStatus::Pending);
    }
})->with(['submit', 'approve']);

it('D-32/D-172: keputusan ulang atau silang atas approved dan rejected ditolak tanpa perubahan', function (string $first) {
    $request = ($this->pending)();
    $this->actingAs($this->owner)->post('/staff/delegation-requests/'.$request->id.'/'.$first, ['review_note' => 'Catatan pertama'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $before = $request->refresh()->getRawOriginal();
    $audits = Activity::query()->count();
    foreach (['approve', 'reject'] as $second) {
        $this->postJson('/staff/delegation-requests/'.$request->id.'/'.$second, ['review_note' => 'Catatan kedua'])->assertUnprocessable()
            ->assertJsonPath('errors.delegation_request.0', 'Permintaan delegasi ini sudah diputuskan.');
    }
    expect($request->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', $audits);
    $this->assertDatabaseCount('notifications', 1);
    $this->assertDatabaseCount('medical_edit_delegations', $first === 'approve' ? 1 : 0);
})->with(['approve', 'reject']);

it('D-172: tiga endpoint menjaga login password consent dan onboarding global', function () {
    $request = ($this->pending)();
    foreach (['/staff/delegation-requests', '/staff/delegation-requests/'.$request->id.'/approve', '/staff/delegation-requests/'.$request->id.'/reject'] as $url) {
        auth()->logout();
        $this->postJson($url)->assertUnauthorized();
        $actor = $url === '/staff/delegation-requests' ? $this->assistant : $this->owner;
        $actor->update(['must_change_password' => true]);
        $this->actingAs($actor)->post($url)->assertRedirect(route('temporary-password.edit'));
        $actor->update(['must_change_password' => false]);
        $consents = Consent::query()->where('user_id', $actor->id)->get();
        Consent::query()->where('user_id', $actor->id)->delete();
        $this->post($url)->assertRedirect('/consent');
        foreach ($consents as $consent) {
            Consent::query()->create($consent->getAttributes());
        }
    }
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::PendingConfiguration]);
    ($this->submit)()->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-172: Action memeriksa aktor dan status DB terbaru, tanpa percaya model lama', function () {
    $request = ($this->pending)();
    $other = User::factory()->doctor()->create();
    expect(fn () => app(ApproveMedicalEditDelegationRequest::class)->handle($request, $other))->toThrow(AuthorizationException::class);
    expect(fn () => app(RequestMedicalEditDelegation::class)->handle(($this->payload)(), $this->owner))->toThrow(AuthorizationException::class);
    app(RejectMedicalEditDelegationRequest::class)->handle($request, $this->owner, 'Keputusan pertama');
    expect(fn () => app(ApproveMedicalEditDelegationRequest::class)->handle($request, $this->owner))->toThrow(ValidationException::class);
    expect(fn () => app(RejectMedicalEditDelegationRequest::class)->handle($request, $this->owner, 'Keputusan kedua'))->toThrow(ValidationException::class);
    expect($request->refresh()->review_note)->toBe('Keputusan pertama');
    $this->assertDatabaseCount('medical_edit_delegations', 0);
});

it('D-172: notifikasi tiga aksi menunggu commit terluar dan payload serta penerima dibekukan', function (string $action) {
    $request = $action === 'submit' ? null : ($this->pending)();
    DB::beginTransaction();
    $result = match ($action) {
        'submit' => app(RequestMedicalEditDelegation::class)->handle(($this->payload)(), $this->assistant),
        'approve' => app(ApproveMedicalEditDelegationRequest::class)->handle($request, $this->owner),
        'reject' => app(RejectMedicalEditDelegationRequest::class)->handle($request, $this->owner, 'Catatan fiktif'),
    };
    $this->assertDatabaseCount('notifications', 0);
    $result->status = DelegationRequestStatus::Pending;
    $this->assistant->update(['name' => 'Nama berubah sesudah keputusan']);
    DB::commit();
    $recipient = $action === 'submit' ? $this->owner : $this->assistant;
    $data = $recipient->notifications()->sole()->data;
    expect($data['assistant_name'])->toBe('Asisten Contoh')->and($data['status'])->toBe(match ($action) {
        'submit' => 'pending', 'approve' => 'approved', 'reject' => 'rejected',
    });
    $this->assertDatabaseCount('notifications', 1);
})->with(['submit', 'approve', 'reject']);

it('D-172: rollback luar membatalkan tiga aksi beserta audit dan callback notifikasi', function (string $action) {
    $request = $action === 'submit' ? null : ($this->pending)();
    DB::beginTransaction();
    match ($action) {
        'submit' => app(RequestMedicalEditDelegation::class)->handle(($this->payload)(), $this->assistant),
        'approve' => app(ApproveMedicalEditDelegationRequest::class)->handle($request, $this->owner),
        'reject' => app(RejectMedicalEditDelegationRequest::class)->handle($request, $this->owner, 'Catatan fiktif'),
    };
    DB::rollBack();
    // Commit transaksi aplikasi lain membuktikan callback yang dibuang tidak hidup kembali.
    DB::transaction(fn () => DB::select('select 1'));
    $this->assertDatabaseCount('medical_edit_delegation_requests', $request === null ? 0 : 1);
    if ($request !== null) {
        expect($request->refresh()->status)->toBe(DelegationRequestStatus::Pending);
    }
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with(['submit', 'approve', 'reject']);

it('D-172: kegagalan audit membatalkan submit, grant atau approval akhir, dan reject', function (string $action, string $description) {
    $request = $action === 'submit' ? null : ($this->pending)();
    $eventName = 'eloquent.creating: '.Activity::class;
    Event::listen($eventName, function (Activity $activity) use ($description): void {
        if ($activity->description === $description) {
            throw new RuntimeException('Audit fiktif gagal');
        }
    });
    try {
        expect(fn () => match ($action) {
            'submit' => app(RequestMedicalEditDelegation::class)->handle(($this->payload)(), $this->assistant),
            'approve' => app(ApproveMedicalEditDelegationRequest::class)->handle($request, $this->owner),
            'reject' => app(RejectMedicalEditDelegationRequest::class)->handle($request, $this->owner, 'Catatan fiktif'),
        })->toThrow(RuntimeException::class, 'Audit fiktif gagal');
    } finally {
        Event::forget($eventName);
    }
    $this->assertDatabaseCount('medical_edit_delegations', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
    if ($request !== null) {
        expect($request->refresh()->status)->toBe(DelegationRequestStatus::Pending)->and($request->reviewed_at)->toBeNull();
    } else {
        $this->assertDatabaseCount('medical_edit_delegation_requests', 0);
    }
})->with([
    ['submit', 'request_medical_edit_delegation'], ['approve', 'grant_medical_edit_delegation'],
    ['approve', 'approve_medical_edit_delegation_request'], ['reject', 'reject_medical_edit_delegation_request'],
]);
