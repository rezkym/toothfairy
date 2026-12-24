<?php

use App\Actions\MedicalRecords\RequestMedicalRecordChange;
use App\Enums\AssignmentStatus;
use App\Enums\ChangeRequestStatus;
use App\Enums\DelegationStatus;
use App\Http\Resources\NotificationResource;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\MedicalChangeRequestSubmitted;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->record = MedicalRecord::factory()->create(['diagnosis' => 'Diagnosis awal privat', 'summary' => 'Ringkasan tetap', 'version' => 4]);
    $this->visit = $this->record->visit;
    $this->owner = $this->visit->doctor->user;
    User::factory()->withCurrentConsent()->create();
    $this->owner->update(['must_change_password' => false]);
    $consent = ConsentText::query()->where('is_active', true)->sole();
    Consent::factory()->create(['user_id' => $this->owner->id, 'consent_text_id' => $consent->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id]);
    $this->assistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create();
    $this->url = '/staff/visits/'.$this->visit->id.'/medical-record/change-requests';
    $this->payload = ['proposed_values' => ['diagnosis' => 'Diagnosis usulan privat', 'summary' => 'Ringkasan tetap'], 'reason' => 'Alasan klinis privat'];
    $this->delegate = fn (array $fields, array $extra = []) => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id, 'assistant_user_id' => $this->assistant->id,
        'allowed_fields' => $fields, 'valid_until' => now()->addDay(), ...$extra,
    ]);
});

it('TC-25, MED-04, D-175: asisten tanpa delegasi mengajukan pending diff nyata dan base_version tanpa mengubah catatan aktif', function () {
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->from('/staff/dashboard')->post($this->url, [
        ...$this->payload, 'requested_by_user_id' => $this->owner->id, 'base_version' => 999,
        'status' => 'approved', 'review_note' => 'Sisipan', 'reviewed_by_user_id' => $this->owner->id,
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors()->assertDontSee('Diagnosis usulan privat');
    $request = MedicalChangeRequest::query()->sole();
    expect($request->status)->toBe(ChangeRequestStatus::Pending)->and($request->base_version)->toBe(4)
        ->and($request->requested_by_user_id)->toBe($this->assistant->id)->and($request->medical_record_id)->toBe($this->record->id)
        ->and($request->before_values)->toBe(['diagnosis' => 'Diagnosis awal privat'])
        ->and($request->proposed_values)->toBe(['diagnosis' => 'Diagnosis usulan privat'])
        ->and($request->reason)->toBe('Alasan klinis privat')->and($request->reviewed_by_user_id)->toBeNull()
        ->and($request->review_note)->toBeNull()->and($request->reviewed_at)->toBeNull()
        ->and($this->record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
    $notification = $this->owner->notifications()->sole();
    expect($notification->type)->toBe(MedicalChangeRequestSubmitted::class)->and($notification->read_at)->toBeNull()
        ->and($notification->data)->toBe([
            'change_request_id' => $request->id, 'patient_name' => $this->visit->patient->name, 'status' => 'pending',
            'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' menunggu persetujuan dokter.',
        ]);
    $httpRequest = Request::create('/staff/dashboard');
    $httpRequest->setUserResolver(fn () => $this->owner);
    expect((new NotificationResource($notification))->resolve($httpRequest))->toBe([
        'id' => $notification->id, 'patient_name' => $this->visit->patient->name, 'message' => $notification->data['message'],
        'created_at' => $notification->created_at->toISOString(), 'read_at' => null, 'url' => '/staff/change-requests',
    ]);
    $this->assertDatabaseCount('notifications', 1);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Permintaan perubahan catatan medis untuk '.$this->visit->patient->name.' berhasil diajukan.',
    ]));
});

it('D-175 keputusan user: delapan field termasuk internal_note boleh diusulkan dan null membersihkan hanya setelah approval', function () {
    $fields = ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'internal_note'];
    $proposed = array_fill_keys($fields, 'Teks usulan privat');
    $proposed['diagnosis'] = '';
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->postJson($this->url, ['proposed_values' => $proposed, 'reason' => 'Alasan'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $request = MedicalChangeRequest::query()->sole();
    $proposed['diagnosis'] = null;
    expect($request->proposed_values)->toEqual($proposed)
        ->and($request->before_values)->toEqual(array_replace(array_fill_keys($fields, null), ['diagnosis' => 'Diagnosis awal privat', 'summary' => 'Ringkasan tetap']))
        ->and($this->record->refresh()->getRawOriginal())->toBe($before);
});

it('TC-25, D-175: alasan dan perubahan wajib valid, hanya delapan key teks atau null (odontogram: OdontogramChangeRequestTest, D-178)', function () {
    foreach ([[], ['reason' => null], ['reason' => ' '], ['reason' => ['bukan teks']]] as $body) {
        $payload = $body === [] ? ['proposed_values' => ['diagnosis' => 'Baru']] : [...$this->payload, ...$body];
        $this->actingAs($this->assistant)->postJson($this->url, $payload)->assertUnprocessable()->assertJsonValidationErrors('reason');
    }
    foreach ([null, [], 'teks', ['version' => 99], ['field_asing' => 'teks'], ['diagnosis']] as $proposed) {
        $this->postJson($this->url, ['proposed_values' => $proposed, 'reason' => 'Alasan'])->assertUnprocessable()->assertJsonValidationErrors('proposed_values');
    }
    $this->postJson($this->url, ['reason' => 'Alasan'])->assertUnprocessable()->assertJsonValidationErrors('proposed_values');
    $response = $this->postJson($this->url, ['proposed_values' => ['diagnosis' => []], 'reason' => 'Alasan'])
        ->assertUnprocessable()->assertJsonValidationErrors('proposed_values.diagnosis');
    expect($response->json('errors')['proposed_values.diagnosis'][0])->toBe('Diagnosis harus berupa teks.');
    $this->postJson($this->url, ['proposed_values' => ['field_asing' => 'teks'], 'reason' => 'Alasan'])
        ->assertJsonPath('errors.proposed_values.0', 'Field perubahan yang dipilih tidak valid.');
    $this->assertDatabaseCount('medical_change_requests', 0);
    $this->assertDatabaseCount('notifications', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-175: perubahan kosong nyata ditolak dan tanpa record tidak membuat catatan baru', function () {
    $this->actingAs($this->assistant)->postJson($this->url, ['proposed_values' => ['summary' => 'Ringkasan tetap', 'complaint' => null], 'reason' => 'Alasan'])
        ->assertUnprocessable()->assertJsonPath('errors.change_request.0', 'Tidak ada perubahan catatan medis yang diajukan.');
    $emptyVisit = Visit::factory()->create(['doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id]);
    $this->postJson('/staff/visits/'.$emptyVisit->id.'/medical-record/change-requests', $this->payload)->assertUnprocessable()
        ->assertJsonPath('errors.change_request.0', 'Catatan medis kunjungan ini belum tersedia. Minta dokter menyimpan catatan medis terlebih dahulu.');
    $this->assertDatabaseCount('medical_records', 1);
    $this->assertDatabaseCount('medical_change_requests', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('MED-04/06, D-169/175: sebagian delegasi tetap boleh mengajukan seluruh diff sementara PATCH lama tetap menolak', function () {
    ($this->delegate)(['diagnosis']);
    $proposed = ['diagnosis' => 'Diagnosis usulan privat', 'treatment' => 'Tindakan usulan'];
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->patchJson('/staff/visits/'.$this->visit->id.'/medical-record', [...$proposed, 'base_version' => 4])
        ->assertUnprocessable()->assertJsonPath('errors.treatment.0', 'Anda tidak memiliki izin delegasi untuk mengubah Tindakan.');
    $this->postJson($this->url, ['proposed_values' => $proposed, 'reason' => 'Alasan'])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalChangeRequest::query()->sole()->proposed_values)->toBe($proposed)
        ->and($this->record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-169/175: gabungan delegasi mencakup semua perubahan ditolak tetapi kedaluwarsa dicabut dan catatan internal tetap bisa diajukan', function (string $case) {
    ($this->delegate)(['diagnosis'], match ($case) {
        'kedaluwarsa' => ['valid_until' => now()->subSecond()],
        'dicabut' => ['status' => DelegationStatus::Revoked, 'revoked_at' => now()],
        default => [],
    });
    ($this->delegate)(['treatment']);
    $proposed = ['diagnosis' => 'Baru', 'treatment' => 'Tindakan'];
    if ($case === 'internal_note') {
        $proposed['internal_note'] = 'Catatan privat diusulkan';
    }
    $response = $this->actingAs($this->assistant)->postJson($this->url, ['proposed_values' => $proposed, 'reason' => 'Alasan']);
    if ($case === 'semua tercakup') {
        $response->assertUnprocessable()->assertJsonPath('errors.change_request.0', 'Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung.');
        $this->assertDatabaseCount('medical_change_requests', 0);

        return;
    }
    $response->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalChangeRequest::query()->sole()->proposed_values)->toBe($proposed);
})->with(['semua tercakup', 'kedaluwarsa', 'dicabut', 'internal_note']);

it('D-175: pending ganda dibolehkan dengan snapshot versi sama dan notifikasi masing-masing', function () {
    foreach (range(1, 2) as $number) {
        $this->actingAs($this->assistant)->postJson($this->url, $this->payload)->assertRedirect()->assertSessionHasNoErrors();
    }
    $this->assertDatabaseCount('medical_change_requests', 2);
    $this->assertDatabaseCount('notifications', 2);
    expect(MedicalChangeRequest::query()->pluck('base_version')->all())->toBe([4, 4]);
});

it('D-175: mengajukan wajib assistant, request-change dan view tanpa bypass superadmin', function () {
    foreach (['doctor', 'patient', 'admin', 'superadmin'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $actor->givePermissionTo(['medical-records.request-change', 'medical-records.view']);
        $this->actingAs($actor)->postJson($this->url, $this->payload)->assertForbidden();
    }
    foreach (['medical-records.request-change', 'medical-records.view'] as $permission) {
        Role::findByName('assistant')->revokePermissionTo($permission);
        $this->actingAs($this->assistant)->postJson($this->url, $this->payload)->assertForbidden();
        Role::findByName('assistant')->givePermissionTo($permission);
    }
    $this->assertDatabaseCount('medical_change_requests', 0);
});

it('D-167/175: assignment dicabut atau praktik nonaktif langsung menutup pengajuan dan Action memeriksa scope terbaru', function () {
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    $assignment = DoctorAssistantAssignment::query()->where('assistant_user_id', $this->assistant->id)->where('doctor_id', $this->visit->doctor_id)->sole();
    $assignment->update(['status' => AssignmentStatus::Revoked]);
    $this->actingAs($this->assistant)->postJson($this->url, $this->payload)->assertNotFound();
    expect(fn () => app(RequestMedicalRecordChange::class)->handle($this->visit, $this->payload, $this->assistant))->toThrow(AuthorizationException::class);
    $assignment->update(['status' => AssignmentStatus::Active]);
    DoctorBranch::query()->where('doctor_id', $this->visit->doctor_id)->update(['is_active' => false]);
    $this->postJson($this->url, $this->payload)->assertNotFound();
    $this->assertDatabaseCount('medical_change_requests', 0);
});

it('D-511, D-582, D-175: dokter nonaktif menutup pengajuan asisten 404 tanpa permintaan, notifikasi, dan perubahan catatan; aktif lagi membukanya', function () {
    $before = $this->record->refresh()->getRawOriginal();
    $this->visit->doctor->update(['is_active' => false]);
    $this->actingAs($this->assistant)->postJson($this->url, $this->payload)->assertNotFound()->assertDontSee('Diagnosis awal privat');
    expect(fn () => app(RequestMedicalRecordChange::class)->handle($this->visit, $this->payload, $this->assistant))->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('medical_change_requests', 0);
    expect($this->owner->notifications()->count())->toBe(0)->and($this->record->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);

    $this->visit->doctor->update(['is_active' => true]);
    $this->actingAs($this->assistant)->from('/staff/dashboard')->post($this->url, $this->payload)->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $this->assertDatabaseCount('medical_change_requests', 1);
});

it('D-175: pengajuan mengunci Visit pertama lalu record dan memakai versi DB terbaru tanpa percaya model lama', function () {
    $this->visit->setRelation('medicalRecord', $this->record);
    MedicalRecord::query()->whereKey($this->record->id)->update(['version' => 8, 'diagnosis' => 'Diagnosis terbaru']);
    DB::enableQueryLog();
    try {
        $request = app(RequestMedicalRecordChange::class)->handle($this->visit, $this->payload, $this->assistant);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_starts_with(strtolower($query), 'select'))->values();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect(strtolower($queries[0]))->toContain('from `visits`', 'for update')
        ->and(strtolower($queries->first(fn (string $query): bool => str_contains($query, 'from `medical_records`'))))->toContain('for update')
        ->and($request->base_version)->toBe(8)->and($request->before_values)->toBe(['diagnosis' => 'Diagnosis terbaru']);
});

it('D-175: pengajuan menunggu commit terluar, snapshot nama dan penerima tetap, rollback membuang permintaan dan callback', function (bool $commit) {
    DB::beginTransaction();
    $request = app(RequestMedicalRecordChange::class)->handle($this->visit, $this->payload, $this->assistant);
    $name = $this->visit->patient->name;
    $this->assertDatabaseCount('notifications', 0);
    $request->status = ChangeRequestStatus::Approved;
    $this->visit->patient->update(['name' => 'Nama berubah']);
    $this->visit->doctor->update(['user_id' => User::factory()->create()->id]);
    if ($commit) {
        DB::commit();
        expect($this->owner->notifications()->sole()->data)->toMatchArray(['patient_name' => $name, 'status' => 'pending']);
    } else {
        DB::rollBack();
        DB::transaction(fn () => DB::select('select 1'));
    }
    $this->assertDatabaseCount('medical_change_requests', $commit ? 1 : 0);
    $this->assertDatabaseCount('notifications', $commit ? 1 : 0);
})->with([true, false]);

it('D-175: gagal menyimpan request tidak meninggalkan perubahan klinis ataupun notifikasi', function () {
    $before = $this->record->refresh()->getRawOriginal();
    $event = 'eloquent.created: '.MedicalChangeRequest::class;
    Event::listen($event, fn () => throw new RuntimeException('Gagal sesudah insert request'));
    try {
        expect(fn () => app(RequestMedicalRecordChange::class)->handle($this->visit, $this->payload, $this->assistant))
            ->toThrow(RuntimeException::class, 'Gagal sesudah insert request');
    } finally {
        Event::forget($event);
    }
    expect($this->record->refresh()->getRawOriginal())->toBe($before)->and(Activity::query()->count())->toBe(0);
    $this->assertDatabaseCount('medical_change_requests', 0);
    $this->assertDatabaseCount('notifications', 0);
});
