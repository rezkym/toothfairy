<?php

use App\Enums\ChangeRequestStatus;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->startOfSecond());
    $this->record = MedicalRecord::factory()->create(['diagnosis' => 'Diagnosis awal privat', 'summary' => 'Ringkasan tetap', 'version' => 4]);
    $this->visit = $this->record->visit;
    $this->owner = $this->visit->doctor->user;
    User::factory()->withCurrentConsent()->create();
    $this->owner->update(['must_change_password' => false]);
    Consent::factory()->create(['user_id' => $this->owner->id, 'consent_text_id' => ConsentText::query()->where('is_active', true)->sole()->id]);
    DoctorBranch::factory()->create(['doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id]);
    $this->assistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create();
    $this->url = '/staff/visits/'.$this->visit->id.'/medical-record/change-requests';
    $this->caries = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)']);
    $this->filling = ToothCondition::factory()->create(['code' => 'filling', 'label' => 'Tambalan']);
    $this->entry = fn (int $tooth, ?string $surface, ?ToothCondition $condition = null, ?string $note = null): array => [
        'tooth_number' => $tooth, 'surface' => $surface, 'tooth_condition_id' => ($condition ?? $this->caries)->id, 'note' => $note,
    ];
    $this->submit = fn (array $proposed, ?User $actor = null) => $this->actingAs($actor ?? $this->assistant)
        ->postJson($this->url, ['proposed_values' => $proposed, 'reason' => 'Alasan klinis privat']);
    $this->stored = fn (): array => OdontogramEntry::query()->active()->where('visit_id', $this->visit->id)->orderBy('tooth_number')->orderBy('id')
        ->get()->map(fn (OdontogramEntry $entry): array => [
            'tooth_number' => $entry->tooth_number, 'surface' => $entry->surface?->value,
            'tooth_condition_id' => $entry->tooth_condition_id, 'note' => $entry->note,
        ])->all();
    $this->pending = fn (array $before, array $proposed, array $extra = []) => MedicalChangeRequest::factory()->create([
        'medical_record_id' => $this->record->id, 'requested_by_user_id' => $this->assistant->id, 'base_version' => 4,
        'before_values' => $before, 'proposed_values' => $proposed, ...$extra,
    ]);
    $this->delegate = fn (array $fields) => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id, 'assistant_user_id' => $this->assistant->id,
        'allowed_fields' => $fields, 'valid_until' => now()->addDay(),
    ]);
});

it('TC-25, MED-04, ODONTO-06, D-178: asisten tanpa delegasi mengajukan daftar odontogram pengganti tanpa mengubah entri atau catatan aktif', function () {
    ($this->submit)(['odontogram' => [($this->entry)(26, null, $this->filling), ($this->entry)(16, 'occlusal', $this->caries, 'Lubang')]])
        ->assertRedirect()->assertSessionHasNoErrors();
    $request = MedicalChangeRequest::query()->sole();
    expect($request->status)->toBe(ChangeRequestStatus::Pending)->and($request->base_version)->toBe(4)
        ->and($request->before_values)->toBe(['odontogram' => []])
        ->and($request->proposed_values)->toEqual(['odontogram' => [($this->entry)(16, 'occlusal', $this->caries, 'Lubang'), ($this->entry)(26, null, $this->filling)]])
        ->and($this->record->refresh()->version)->toBe(4);
    $this->assertDatabaseCount('odontogram_entries', 0);
    $this->assertDatabaseCount('activity_log', 0);
    expect($this->owner->notifications()->sole()->data)->toHaveKeys(['change_request_id', 'patient_name', 'status', 'message']);
});

it('D-178: snapshot before_values.odontogram memuat entri kunjungan saat ini dalam urutan kanonik dan field teks digabung dalam satu request', function () {
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 26, 'surface' => 'distal', 'tooth_condition_id' => $this->caries->id]);
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 16, 'surface' => 'mesial', 'tooth_condition_id' => $this->caries->id]);
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 16, 'surface' => null, 'tooth_condition_id' => $this->filling->id]);
    ($this->submit)(['diagnosis' => 'Diagnosis usulan', 'odontogram' => [($this->entry)(16, null, $this->filling)]])->assertRedirect()->assertSessionHasNoErrors();
    $request = MedicalChangeRequest::query()->sole();
    expect($request->before_values)->toEqual([
        'diagnosis' => 'Diagnosis awal privat',
        'odontogram' => [($this->entry)(16, null, $this->filling), ($this->entry)(16, 'mesial'), ($this->entry)(26, 'distal')],
    ])->and($request->proposed_values)->toEqual(['diagnosis' => 'Diagnosis usulan', 'odontogram' => [($this->entry)(16, null, $this->filling)]]);
    $this->assertDatabaseCount('odontogram_entries', 3);
});

it('D-178: odontogram sama dengan yang tersimpan tanpa urutan bukan perubahan, odontogram kosong pada kunjungan kosong juga bukan', function () {
    ($this->submit)(['odontogram' => []])->assertUnprocessable()->assertJsonPath('errors.change_request.0', 'Tidak ada perubahan catatan medis yang diajukan.');
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 16, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 26, 'surface' => 'mesial', 'tooth_condition_id' => $this->filling->id]);
    ($this->submit)(['odontogram' => [($this->entry)(26, 'mesial', $this->filling), ($this->entry)(16, null)], 'summary' => 'Ringkasan tetap'])
        ->assertUnprocessable()->assertJsonPath('errors.change_request.0', 'Tidak ada perubahan catatan medis yang diajukan.');
    ($this->submit)(['odontogram' => []])->assertRedirect();
    expect(MedicalChangeRequest::query()->sole()->proposed_values)->toBe(['odontogram' => []]);
});

it('D-178: aturan validasi odontogram pada proposed_values sama dengan body simpan dan galat bernama jelas', function () {
    $inactive = ToothCondition::factory()->create(['is_active' => false]);
    $response = ($this->submit)(['odontogram' => [
        ($this->entry)(10, null), ($this->entry)(16, null, $inactive), ($this->entry)(17, 'mesial'), ($this->entry)(17, 'mesial'),
        [...($this->entry)(18, 'tengah')], [...($this->entry)(11, null), 'note' => str_repeat('a', 256)],
    ]])->assertUnprocessable();
    expect($response->json('errors'))->toEqual([
        'proposed_values.odontogram.0.tooth_number' => ['Nomor gigi tidak valid.'],
        'proposed_values.odontogram.3.tooth_number' => ['Gigi dan permukaan ini sudah dipilih lebih dari sekali.'],
        'proposed_values.odontogram.1.tooth_condition_id' => ['Kondisi gigi yang dipilih tidak tersedia.'],
        'proposed_values.odontogram.4.surface' => ['Permukaan gigi yang dipilih tidak valid.'],
        'proposed_values.odontogram.5.note' => ['Catatan gigi tidak boleh lebih dari 255 karakter.'],
    ]);
    foreach ([null, 'teks', 5] as $bad) {
        ($this->submit)(['odontogram' => $bad])->assertUnprocessable()->assertJsonValidationErrors('proposed_values.odontogram');
    }
    expect(($this->submit)(['odontogram' => ['bukan entri']])->assertUnprocessable()->json('errors')['proposed_values.odontogram.0'][0])->toBe('Entri gigi harus berupa daftar.');
    $this->assertDatabaseCount('medical_change_requests', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-178: key lain tetap ditolak dan teks field biasa tetap divalidasi sebagai teks bersama odontogram', function () {
    ($this->submit)(['field_asing' => 'x', 'odontogram' => []])->assertUnprocessable()->assertJsonPath('errors.proposed_values.0', 'Field perubahan yang dipilih tidak valid.');
    ($this->submit)(['diagnosis' => [], 'odontogram' => [($this->entry)(16, null)]])->assertUnprocessable()->assertJsonValidationErrors('proposed_values.diagnosis');
    $this->assertDatabaseCount('medical_change_requests', 0);
});

it('D-175, D-178: cakupan delegasi odontogram — semua perubahan tercakup 422, sebagian di luar delegasi diajukan seluruh diff', function () {
    ($this->delegate)(['odontogram']);
    ($this->submit)(['odontogram' => [($this->entry)(16, null)]])->assertUnprocessable()
        ->assertJsonPath('errors.change_request.0', 'Semua perubahan ini sudah tercakup delegasi. Silakan simpan catatan medis langsung.');
    $this->assertDatabaseCount('medical_change_requests', 0);
    ($this->submit)(['odontogram' => [($this->entry)(16, null)], 'diagnosis' => 'Diagnosis usulan'])->assertRedirect()->assertSessionHasNoErrors();
    expect(MedicalChangeRequest::query()->sole()->proposed_values)->toEqual(['diagnosis' => 'Diagnosis usulan', 'odontogram' => [($this->entry)(16, null)]]);
});

it('D-175, D-178: delegasi hanya teks tidak menutup odontogram sehingga pengajuan tetap diterima', function () {
    ($this->delegate)(['diagnosis']);
    ($this->submit)(['odontogram' => [($this->entry)(16, null)]])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('medical_change_requests', 1);
});

it('D-175, D-178: kunjungan tanpa catatan medis menolak pengajuan odontogram 422 tanpa membuat placeholder', function () {
    $noRecordVisit = Visit::factory()->create(['doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id]);
    $this->actingAs($this->assistant)->postJson('/staff/visits/'.$noRecordVisit->id.'/medical-record/change-requests', [
        'proposed_values' => ['odontogram' => [($this->entry)(16, null)]], 'reason' => 'Alasan',
    ])->assertUnprocessable()->assertJsonPath('errors.change_request.0', 'Catatan medis kunjungan ini belum tersedia. Minta dokter menyimpan catatan medis terlebih dahulu.');
    expect(MedicalRecord::query()->where('visit_id', $noRecordVisit->id)->exists())->toBeFalse();
    $this->assertDatabaseCount('medical_change_requests', 0);
});

it('TC-26, MED-05, D-178: approve odontogram saja menggantikan entri atomik tanpa versi plus satu dan tanpa audit teks', function () {
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    $proposed = [($this->entry)(16, 'occlusal', $this->filling, 'Tambal'), ($this->entry)(26, null)];
    $request = ($this->pending)(['odontogram' => [($this->entry)(11, null)]], ['odontogram' => $proposed]);
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/change-requests/'.$request->id.'/approve')
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    expect(($this->stored)())->toBe($proposed)
        ->and(OdontogramEntry::query()->active()->pluck('recorded_by_user_id')->unique()->all())->toBe([$this->owner->id])
        ->and($this->record->refresh()->getRawOriginal())->toBe($before)
        ->and($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)->and($request->reviewed_by_user_id)->toBe($this->owner->id);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('save_odontogram')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_type)->toBe(Visit::class)->and($audit->subject_id)->toBe($this->visit->id)
        ->and($audit->properties->all())->toEqual([
            'old' => [($this->entry)(11, null)], 'new' => $proposed, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
});

it('TC-26, D-178: approve campuran menerapkan teks dengan audit teks lama tanpa key odontogram dan odontogram dengan audit sendiri', function () {
    $proposed = [($this->entry)(16, null, $this->filling)];
    $request = ($this->pending)(
        ['diagnosis' => 'Diagnosis awal privat', 'odontogram' => []],
        ['diagnosis' => 'Diagnosis disetujui', 'odontogram' => $proposed],
    );
    $this->actingAs($this->owner)->post('/staff/change-requests/'.$request->id.'/approve')->assertRedirect()->assertSessionHasNoErrors();
    expect($this->record->refresh()->diagnosis)->toBe('Diagnosis disetujui')->and($this->record->version)->toBe(5)
        ->and($this->record->updated_by_user_id)->toBe($this->owner->id)->and(($this->stored)())->toBe($proposed);
    $text = Activity::query()->where('description', 'save_medical_record')->sole();
    expect($text->subject_type)->toBe(MedicalRecord::class)->and($text->properties->all())->toEqual([
        'old' => ['diagnosis' => 'Diagnosis awal privat'], 'new' => ['diagnosis' => 'Diagnosis disetujui'],
        'version' => 5, 'method' => 'approval', 'change_request_id' => $request->id,
    ]);
    $odontogram = Activity::query()->where('description', 'save_odontogram')->sole();
    expect($odontogram->properties->all())->toEqual(['old' => [], 'new' => $proposed, 'method' => 'approval', 'change_request_id' => $request->id]);
    $this->assertDatabaseCount('activity_log', 2);
});

it('TC-26, D-178: odontogram berubah sejak pengajuan menghasilkan conflict walau versi catatan sama, tanpa perubahan klinis', function () {
    $request = ($this->pending)(['odontogram' => []], ['odontogram' => [($this->entry)(16, null, $this->filling)]]);
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 36, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->from('/staff/dashboard')->post('/staff/change-requests/'.$request->id.'/approve')
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Conflict)->and($request->reviewed_by_user_id)->toBe($this->owner->id)
        ->and(($this->stored)())->toBe([($this->entry)(36, null)])->and($this->record->refresh()->getRawOriginal())->toBe($before);
    $audit = Activity::query()->sole();
    expect($audit->description)->toBe('conflict_medical_change_request')->and($audit->subject_type)->toBe(MedicalChangeRequest::class)
        ->and($audit->properties->all())->toEqual([
            'old' => ['status' => 'pending'], 'new' => ['status' => 'conflict'], 'version' => 4, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'warning', 'message' => 'Catatan medis '.$this->visit->patient->name.' telah berubah. Permintaan ditandai konflik; asisten perlu mengajukan ulang.',
    ]));
});

it('TC-26, D-178: simpan langsung dokter setelah pengajuan membuat approval odontogram konflik, tetapi simpan yang tak mengubah set tidak', function () {
    $request = ($this->pending)(['odontogram' => []], ['odontogram' => [($this->entry)(16, null, $this->filling)]]);
    $this->actingAs($this->owner)->putJson('/staff/visits/'.$this->visit->id.'/odontogram', ['entries' => [], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson('/staff/change-requests/'.$request->id.'/approve')->assertRedirect();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)->and(($this->stored)())->toBe([($this->entry)(16, null, $this->filling)]);
    $second = ($this->pending)(['odontogram' => []], ['odontogram' => [($this->entry)(17, null)]]);
    $this->putJson('/staff/visits/'.$this->visit->id.'/odontogram', ['entries' => [($this->entry)(18, null)], 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson('/staff/change-requests/'.$second->id.'/approve')->assertRedirect();
    expect($second->refresh()->status)->toBe(ChangeRequestStatus::Conflict)->and(($this->stored)())->toBe([($this->entry)(18, null)]);
});

it('D-178: approve memvalidasi ulang kondisi gigi, kondisi nonaktif 422 key change_request dan request tetap pending tanpa tulis', function () {
    $request = ($this->pending)(['diagnosis' => 'Diagnosis awal privat', 'odontogram' => []], ['diagnosis' => 'Diagnosis disetujui', 'odontogram' => [($this->entry)(16, null, $this->filling)]]);
    $this->filling->update(['is_active' => false]);
    $before = $this->record->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->postJson('/staff/change-requests/'.$request->id.'/approve')->assertUnprocessable()
        ->assertJsonPath('errors.change_request.0', 'Kondisi gigi pada permintaan ini sudah tidak tersedia. Minta asisten mengajukan ulang.');
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Pending)->and($request->reviewed_by_user_id)->toBeNull()
        ->and($this->record->refresh()->getRawOriginal())->toBe($before)->and(($this->stored)())->toBe([]);
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-178: approve odontogram tidak mengubah request lama tanpa key odontogram dan tolak tidak menyentuh entri', function () {
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    $text = ($this->pending)(['diagnosis' => 'Diagnosis awal privat'], ['diagnosis' => 'Diagnosis disetujui']);
    $this->actingAs($this->owner)->postJson('/staff/change-requests/'.$text->id.'/approve')->assertRedirect();
    expect($this->record->refresh()->diagnosis)->toBe('Diagnosis disetujui')->and(($this->stored)())->toBe([($this->entry)(11, null)]);
    $rejected = ($this->pending)(['odontogram' => [($this->entry)(11, null)]], ['odontogram' => []], ['base_version' => 5]);
    $this->postJson('/staff/change-requests/'.$rejected->id.'/reject', ['review_note' => 'Tidak sesuai'])->assertRedirect();
    expect(($this->stored)())->toBe([($this->entry)(11, null)])->and($rejected->refresh()->status)->toBe(ChangeRequestStatus::Rejected);
});

it('D-178, D-176: daftar permintaan menampilkan diff odontogram berlabel Sebelum dan Sesudah, teks tetap terpisah, key null bila tidak menyentuh odontogram', function () {
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'surface' => 'distal', 'tooth_condition_id' => $this->caries->id, 'note' => 'Lama']);
    $withOdontogram = ($this->pending)(
        ['diagnosis' => 'Diagnosis awal privat', 'odontogram' => [($this->entry)(11, 'distal', $this->caries, 'Lama')]],
        ['diagnosis' => 'Diagnosis disetujui', 'odontogram' => [($this->entry)(16, null, $this->filling, 'Baru')]],
    );
    $textOnly = ($this->pending)(['diagnosis' => 'A'], ['diagnosis' => 'B'], ['created_at' => now()->subDay()]);
    $data = $this->actingAs($this->owner)->get('/staff/change-requests')->inertiaProps()['changeRequests']['data'];
    expect($data[0]['id'])->toBe($withOdontogram->id)
        ->and($data[0]['fields'])->toBe([['value' => 'diagnosis', 'label' => 'Diagnosis'], ['value' => 'odontogram', 'label' => 'Odontogram']])
        ->and($data[0]['before_values'])->toBe(['diagnosis' => 'Diagnosis awal privat'])
        ->and($data[0]['proposed_values'])->toBe(['diagnosis' => 'Diagnosis disetujui'])
        ->and($data[0]['odontogram'])->toBe([
            'before' => [['tooth_number' => 11, 'surface' => 'distal', 'surface_label' => 'Distal', 'condition_label' => 'Karies (berlubang)', 'note' => 'Lama']],
            'after' => [['tooth_number' => 16, 'surface' => null, 'surface_label' => 'Seluruh gigi', 'condition_label' => 'Tambalan', 'note' => 'Baru']],
        ])->and($data[1]['id'])->toBe($textOnly->id)->and($data[1]['odontogram'])->toBeNull()
        ->and(json_encode($data))->not->toContain('tooth_condition_id');
});

it('D-176, D-178: jumlah query daftar tidak bertambah menurut jumlah permintaan berodontogram', function () {
    $make = fn () => ($this->pending)(['odontogram' => []], ['odontogram' => [($this->entry)(16, null, $this->filling), ($this->entry)(26, 'mesial')]]);
    $make();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/staff/change-requests')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $this->actingAs($this->owner);
    $count();
    $small = $count();
    foreach (range(1, 6) as $ignored) {
        $make();
    }
    expect($count())->toBe($small);
});

it('D-178: asisten pengaju melihat diff odontogram miliknya dan tanpa hak review', function () {
    ($this->pending)(['odontogram' => []], ['odontogram' => [($this->entry)(16, null, $this->filling)]]);
    $item = $this->actingAs($this->assistant)->get('/staff/change-requests')->inertiaProps()['changeRequests']['data'][0];
    expect($item['odontogram']['after'][0]['condition_label'])->toBe('Tambalan')->and($item['can'])->toBe(['approve' => false, 'reject' => false]);
});

it('D-179: approve odontogram menandai entri lama diganti, bukan menghapus, dan audit tetap sama', function () {
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    $proposed = [($this->entry)(16, 'occlusal', $this->filling, 'Tambal')];
    $request = ($this->pending)(['odontogram' => [($this->entry)(11, null)]], ['odontogram' => $proposed]);
    $this->actingAs($this->owner)->postJson('/staff/change-requests/'.$request->id.'/approve')->assertRedirect();
    $this->assertDatabaseCount('odontogram_entries', 2);
    $old = OdontogramEntry::query()->where('tooth_number', 11)->sole();
    expect($old->superseded_at->equalTo(now()))->toBeTrue()
        ->and(($this->stored)())->toBe($proposed)
        ->and(OdontogramEntry::query()->where('tooth_number', 16)->sole()->superseded_at)->toBeNull()
        ->and(Activity::query()->sole()->properties->all())->toEqual([
            'old' => [($this->entry)(11, null)], 'new' => $proposed, 'method' => 'approval', 'change_request_id' => $request->id,
        ]);
});

it('D-179: snapshot before_values dan deteksi konflik hanya memakai entri aktif, riwayat diganti diabaikan', function () {
    OdontogramEntry::factory()->superseded()->create(['visit_id' => $this->visit->id, 'tooth_number' => 36, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    ($this->submit)(['odontogram' => [($this->entry)(16, null, $this->filling)]])->assertRedirect();
    $request = MedicalChangeRequest::query()->sole();
    expect($request->before_values)->toEqual(['odontogram' => [($this->entry)(11, null)]]);
    OdontogramEntry::factory()->superseded()->create(['visit_id' => $this->visit->id, 'tooth_number' => 46, 'surface' => null, 'tooth_condition_id' => $this->caries->id]);
    $this->actingAs($this->owner)->postJson('/staff/change-requests/'.$request->id.'/approve')->assertRedirect();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Approved)->and(($this->stored)())->toBe([($this->entry)(16, null, $this->filling)]);
    $this->assertDatabaseCount('odontogram_entries', 4);
});

it('D-179: simpan langsung yang kembali ke snapshot pengajuan membuat approve tetap berlaku dan riwayat tetap utuh', function () {
    $request = ($this->pending)(['odontogram' => []], ['odontogram' => [($this->entry)(16, null, $this->filling)]]);
    $this->actingAs($this->owner)->putJson('/staff/visits/'.$this->visit->id.'/odontogram', ['entries' => [($this->entry)(18, null)], 'base_version' => 0])->assertRedirect();
    $this->putJson('/staff/visits/'.$this->visit->id.'/odontogram', ['entries' => [], 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson('/staff/change-requests/'.$request->id.'/approve')->assertRedirect();
    expect($request->refresh()->status)->toBe(ChangeRequestStatus::Approved);
    $this->assertDatabaseCount('odontogram_entries', 2);
});
