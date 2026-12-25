<?php

use App\Actions\MedicalRecords\ApproveMedicalChangeRequest;
use App\Actions\MedicalRecords\RejectMedicalChangeRequest;
use App\Enums\AssignmentStatus;
use App\Enums\ChangeRequestStatus;
use App\Http\Resources\NotificationResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\MedicalChangeRequestReviewed;
use Illuminate\Auth\Access\AuthorizationException;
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
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->owner->doctor()->sole()->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Awal privat', 'internal_note' => 'Internal lama', 'summary' => 'Tetap', 'version' => 4]);
    $this->assistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create();
    $this->pending = fn (array $extra = []) => MedicalChangeRequest::factory()->create([
        'medical_record_id' => $this->record->id, 'requested_by_user_id' => $this->assistant->id, 'base_version' => 4,
        'before_values' => ['diagnosis' => 'Awal privat', 'internal_note' => 'Internal lama'],
        'proposed_values' => ['diagnosis' => 'Usulan privat', 'internal_note' => 'Internal baru'], ...$extra,
    ]);
});

it('TC-26, MED-05, D-175: approve atomik menerapkan usulan termasuk internal_note sekali dengan versi dan audit approval aktor dokter', function () {
    $request = ($this->pending)();
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/change-requests/'.$request->id.'/approve', [
        'proposed_values' => ['diagnosis' => 'Sisipan'], 'base_version' => 99, 'review_note' => 'Sisipan', 'status' => 'rejected',
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors()->assertDontSee('Usulan privat');
    expect($this->record->refresh()->diagnosis)->toBe('Usulan privat')->and($this->record->internal_note)->toBe('Internal baru')
        ->and($this->record->summary)->toBe('Tetap')->and($this->record->version)->toBe(5)->and($this->record->updated_by_user_id)->toBe($this->owner->id)
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)->and($request->review_note)->toBeNull()
        ->and($request->reviewed_by_user_id)->toBe($this->owner->id)->and($request->reviewed_at->equalTo(now()))->toBeTrue();
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('save_medical_record')
        ->and($audit->causer_type)->toBe(User::class)->and($audit->causer_id)->toBe($this->owner->id)
        ->and($audit->subject_type)->toBe(MedicalRecord::class)->and($audit->subject_id)->toBe($this->record->id)
        ->and($audit->properties->all())->toEqual([
            'old' => ['diagnosis' => 'Awal privat', 'internal_note' => 'Internal lama'], 'new' => ['diagnosis' => 'Usulan privat', 'internal_note' => 'Internal baru'],
            'version' => 5, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
    $notification = $this->assistant->notifications()->sole();
    expect($notification->type)->toBe(MedicalChangeRequestReviewed::class)->and($notification->data)->toBe([
        'change_request_id' => $request->id, 'patient_name' => $this->visit->patient->name, 'status' => 'approved',
        'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' disetujui.',
    ]);
    $httpRequest = Request::create('/staff/dashboard');
    $httpRequest->setUserResolver(fn () => $this->assistant);
    expect((new NotificationResource($notification))->resolve($httpRequest)['url'])->toBe('/staff/change-requests');
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' berhasil disetujui.',
    ]));
});

it('TC-26, D-175: versi berbeda menghasilkan conflict tanpa perubahan klinis dengan audit status dan notifikasi mengajukan ulang', function (int $version) {
    $request = ($this->pending)();
    $this->record->update(['diagnosis' => 'Diagnosis dokter terbaru', 'version' => $version]);
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/change-requests/'.$request->id.'/approve')
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Conflict)->and($request->reviewed_by_user_id)->toBe($this->owner->id)
        ->and($request->reviewed_at->equalTo(now()))->toBeTrue()->and($request->review_note)->toBeNull()
        ->and($this->record->refresh()->getRawOriginal())->toBe($before);
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('conflict_medical_change_request')->and($audit->subject_type)->toBe(MedicalChangeRequest::class)
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->properties->all())->toEqual([
            'old' => ['status' => 'pending'], 'new' => ['status' => 'conflict'], 'version' => $version, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
    expect($this->assistant->notifications()->sole()->data)->toBe([
        'change_request_id' => $request->id, 'patient_name' => $this->visit->patient->name, 'status' => 'conflict',
        'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' mengalami konflik. Silakan ajukan ulang berdasarkan catatan terbaru.',
    ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'warning', 'message' => 'Catatan medis '.$this->visit->patient->name.' telah berubah. Permintaan ditandai konflik; asisten perlu mengajukan ulang.',
    ]));
})->with(['lebih baru' => 6, 'tidak sama meski lebih kecil' => 3]);

it('TC-26, D-175: reject wajib catatan dan menyimpan alasan tanpa mengubah catatan klinis', function () {
    $request = ($this->pending)();
    $before = $this->record->refresh()->getRawOriginal();
    foreach ([[], ['review_note' => null], ['review_note' => ' '], ['review_note' => []]] as $body) {
        $this->actingAs($this->owner)->postJson('/staff/change-requests/'.$request->id.'/reject', $body)
            ->assertUnprocessable()->assertJsonValidationErrors('review_note');
    }
    $this->assertDatabaseCount('activity_log', 0);
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/change-requests/'.$request->id.'/reject', [
        'review_note' => 'Alasan penolakan privat', 'proposed_values' => ['diagnosis' => 'Sisipan'], 'status' => 'approved',
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Rejected)->and($request->review_note)->toBe('Alasan penolakan privat')
        ->and($request->reviewed_by_user_id)->toBe($this->owner->id)->and($request->reviewed_at->equalTo(now()))->toBeTrue()
        ->and($this->record->refresh()->getRawOriginal())->toBe($before);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('reject_medical_change_request')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_type)->toBe(MedicalChangeRequest::class)
        ->and($audit->properties->all())->toEqual([
            'old' => ['status' => 'pending'], 'new' => ['status' => 'rejected'], 'version' => 4, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
    expect($this->assistant->notifications()->sole()->data)->toBe([
        'change_request_id' => $request->id, 'patient_name' => $this->visit->patient->name, 'status' => 'rejected',
        'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' ditolak.',
    ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' berhasil ditolak.',
    ]));
});

it('TC-26, D-175: semua keputusan terminal menolak keputusan ulang atau silang tanpa audit notifikasi maupun perubahan', function (string $first) {
    $request = ($this->pending)();
    if ($first === 'conflict') {
        $this->record->update(['version' => 6]);
    }
    $this->actingAs($this->owner)->post('/staff/change-requests/'.$request->id.'/'.($first === 'reject' ? 'reject' : 'approve'), ['review_note' => 'Pertama'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $before = $request->refresh()->getRawOriginal();
    $recordBefore = $this->record->refresh()->getRawOriginal();
    foreach (['approve', 'reject'] as $next) {
        $this->postJson('/staff/change-requests/'.$request->id.'/'.$next, ['review_note' => 'Kedua'])->assertUnprocessable()
            ->assertJsonPath('errors.change_request.0', 'Permintaan perubahan ini sudah diputuskan.');
    }
    expect($request->refresh()->getRawOriginal())->toBe($before)->and($this->record->refresh()->getRawOriginal())->toBe($recordBefore);
    $this->assertDatabaseCount('activity_log', 1);
    $this->assertDatabaseCount('notifications', 1);
})->with(['approve', 'reject', 'conflict']);

it('D-175: pending ganda menjadi conflict saat approval kedua sehingga perubahan pertama tidak ditimpa', function () {
    $first = ($this->pending)();
    $second = ($this->pending)(['proposed_values' => ['diagnosis' => 'Usulan kedua']]);
    app(ApproveMedicalChangeRequest::class)->handle($first, $this->owner);
    app(ApproveMedicalChangeRequest::class)->handle($second, $this->owner);
    expect($second->refresh()->status)->toBe(ChangeRequestStatus::Conflict)->and($this->record->refresh()->version)->toBe(5)
        ->and($this->record->diagnosis)->toBe('Usulan privat');
});

it('D-165/175: dokter tetap boleh memutuskan kunjungan selesai dan praktik nonaktif meskipun assignment dicabut', function (string $action) {
    $request = ($this->pending)();
    $this->visit->update(['finished_at' => now()]);
    $this->visit->doctor->update(['is_active' => false]);
    $this->visit->branch->update(['is_active' => false]);
    DoctorAssistantAssignment::query()->update(['status' => AssignmentStatus::Revoked]);
    $this->actingAs($this->owner)->post('/staff/change-requests/'.$request->id.'/'.$action, ['review_note' => 'Alasan'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe($action === 'approve' ? ChangeRequestStatus::Approved : ChangeRequestStatus::Rejected);
})->with(['approve', 'reject']);

it('D-175: Action review mengunci Visit lalu record lalu request, menggunakan versi dan usulan terbaru dari DB', function () {
    $request = ($this->pending)();
    MedicalChangeRequest::query()->whereKey($request->id)->update(['proposed_values' => ['diagnosis' => 'Usulan DB terbaru']]);
    DB::enableQueryLog();
    try {
        app(ApproveMedicalChangeRequest::class)->handle($request, $this->owner);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'for update'))->values();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect($queries)->toHaveCount(3)->and($queries[0])->toContain('from `visits`')
        ->and($queries[1])->toContain('from `medical_records`')->and($queries[2])->toContain('from `medical_change_requests`')
        ->and($this->record->refresh()->diagnosis)->toBe('Usulan DB terbaru');
});

it('D-175: Action mengotorisasi ulang pemilik kunjungan dan status DB terbaru tanpa model lama', function () {
    $request = ($this->pending)();
    $other = User::factory()->doctor()->create();
    foreach ([ApproveMedicalChangeRequest::class, RejectMedicalChangeRequest::class] as $action) {
        expect(fn () => app($action)->handle($request, $other, 'Alasan'))->toThrow(AuthorizationException::class);
    }
    app(RejectMedicalChangeRequest::class)->handle($request, $this->owner, 'Pertama');
    foreach ([ApproveMedicalChangeRequest::class, RejectMedicalChangeRequest::class] as $action) {
        expect(fn () => app($action)->handle($request, $this->owner, 'Kedua'))->toThrow(ValidationException::class);
    }
    expect($request->refresh()->review_note)->toBe('Pertama');
});

it('D-175: ketiga endpoint tetap melewati gerbang tamu password dan consent serta onboarding pengajuan', function () {
    $request = ($this->pending)();
    foreach ([['/staff/visits/'.$this->visit->id.'/medical-record/change-requests', $this->assistant],
        ['/staff/change-requests/'.$request->id.'/approve', $this->owner], ['/staff/change-requests/'.$request->id.'/reject', $this->owner]] as [$url, $actor]) {
        auth()->logout();
        $this->postJson($url)->assertUnauthorized();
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
    $this->actingAs($this->assistant)->postJson('/staff/visits/'.$this->visit->id.'/medical-record/change-requests')->assertForbidden();
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-175: keputusan menunggu commit terluar dan membekukan nama status penerima tanpa isi klinis', function (string $decision) {
    $request = ($this->pending)();
    if ($decision === 'conflict') {
        $this->record->update(['version' => 5]);
    }
    $name = $this->visit->patient->name;
    DB::beginTransaction();
    $result = $decision === 'rejected'
        ? app(RejectMedicalChangeRequest::class)->handle($request, $this->owner, 'Alasan klinis privat')
        : app(ApproveMedicalChangeRequest::class)->handle($request, $this->owner);
    $this->assertDatabaseCount('notifications', 0);
    $result->status = ChangeRequestStatus::Pending;
    $this->visit->patient->update(['name' => 'Nama berubah']);
    MedicalChangeRequest::query()->whereKey($request->id)->update(['requested_by_user_id' => $this->owner->id]);
    DB::commit();
    expect($this->assistant->notifications()->sole()->data)->toMatchArray(['patient_name' => $name, 'status' => $decision]);
    $this->assertDatabaseCount('notifications', 1);
})->with(['approved', 'rejected', 'conflict']);

it('D-175: rollback luar atau audit gagal membatalkan keputusan nilai versi updater dan notifikasi', function (string $decision, bool $auditFails) {
    $request = ($this->pending)();
    if ($decision === 'conflict') {
        $this->record->update(['version' => 5]);
    }
    $before = $request->refresh()->getRawOriginal();
    $recordBefore = $this->record->refresh()->getRawOriginal();
    $event = 'eloquent.creating: '.Activity::class;
    if ($auditFails) {
        Event::listen($event, fn () => throw new RuntimeException('Audit gagal'));
    } else {
        DB::beginTransaction();
    }
    $apply = fn () => $decision === 'rejected'
        ? app(RejectMedicalChangeRequest::class)->handle($request, $this->owner, 'Alasan')
        : app(ApproveMedicalChangeRequest::class)->handle($request, $this->owner);
    try {
        if ($auditFails) {
            expect($apply)->toThrow(RuntimeException::class, 'Audit gagal');
        } else {
            $apply();
            DB::rollBack();
            DB::transaction(fn () => DB::select('select 1'));
        }
    } finally {
        Event::forget($event);
    }
    expect($request->refresh()->getRawOriginal())->toBe($before)->and($this->record->refresh()->getRawOriginal())->toBe($recordBefore);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([
    ['approved', true], ['rejected', true], ['conflict', true],
    ['approved', false], ['rejected', false], ['conflict', false],
]);

// Karakterisasi: hijau sebelum dan sesudah penyatuan pemeriksaan pemilik kunjungan di `MedicalChangeRequestPolicy::approve`.
it('D-175, D-599: hak setujui dan tolak per peran akun', function (string $actorKind, int $status, string $action) {
    $request = ($this->pending)();
    $visit = $this->visit;
    DoctorBranch::query()->firstOrCreate(['doctor_id' => $visit->doctor_id, 'branch_id' => $visit->branch_id]);
    $dualAccount = function () use ($visit): User {
        $user = User::factory()->doctor()->assistantOf($visit->doctor, $visit->branch)->withCurrentConsent()->create();
        expect($user->hasRole('assistant'))->toBeTrue()->and($user->canOperatePractice($visit->doctor, $visit->branch))->toBeTrue();

        return $user;
    };
    $ownerAlsoAssistant = function (): User {
        $practice = DoctorBranch::factory()->create();
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id, 'assistant_user_id' => $this->owner->id,
            'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
        expect($this->owner->refresh()->hasRole('assistant'))->toBeTrue()
            ->and($this->owner->canOperatePractice($practice->doctor, $practice->branch))->toBeTrue();

        return $this->owner;
    };
    $actor = match ($actorKind) {
        'pemilik merangkap asisten dokter lain' => $ownerAlsoAssistant(),
        'dokter lain merangkap asisten di praktik kunjungan' => $dualAccount(),
        'pemilik tanpa izin edit' => tap($this->owner, fn () => Role::findByName('doctor')->revokePermissionTo('medical-records.edit')),
        'pemilik merangkap superadmin' => $this->owner->assignRole('superadmin'),
        'dokter lain' => User::factory()->doctor()->withCurrentConsent()->create(),
        'asisten' => $this->assistant,
        'superadmin' => User::factory()->withCurrentConsent()->create()->assignRole('superadmin'),
    };
    $recordBefore = $this->record->refresh()->getRawOriginal();

    $this->actingAs($actor)->postJson('/staff/change-requests/'.$request->id.'/'.$action, ['review_note' => 'Alasan'])->assertStatus($status);

    if ($status === 302) {
        expect($request->refresh()->status)->toBe($action === 'approve' ? ChangeRequestStatus::Approved : ChangeRequestStatus::Rejected);
    } else {
        expect($request->refresh()->status)->toBe(ChangeRequestStatus::Pending)->and($this->record->refresh()->getRawOriginal())->toBe($recordBefore);
    }
})->with([
    ['pemilik merangkap asisten dokter lain', 302],
    ['dokter lain merangkap asisten di praktik kunjungan', 404],
    ['pemilik tanpa izin edit', 403],
    ['pemilik merangkap superadmin', 403],
    ['dokter lain', 404],
    ['asisten', 403],
    ['superadmin', 403],
])->with(['approve', 'reject']);
