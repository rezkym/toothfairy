<?php

use App\Actions\MedicalRecords\SaveOdontogram;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use App\Support\FdiTooth;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->url = '/staff/visits/'.$this->visit->id.'/odontogram';
    $this->caries = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)']);
    $this->filling = ToothCondition::factory()->create(['code' => 'filling', 'label' => 'Tambalan']);
    $this->entry = fn (int $tooth, ?string $surface, ?ToothCondition $condition = null, ?string $note = null): array => [
        'tooth_number' => $tooth, 'surface' => $surface, 'tooth_condition_id' => ($condition ?? $this->caries)->id, 'note' => $note,
    ];
    $this->stored = fn (): array => OdontogramEntry::query()->active()->where('visit_id', $this->visit->id)->orderBy('tooth_number')->orderBy('id')
        ->get()->map(fn (OdontogramEntry $entry): array => [
            'tooth_number' => $entry->tooth_number, 'surface' => $entry->surface?->value,
            'tooth_condition_id' => $entry->tooth_condition_id, 'note' => $entry->note,
        ])->all();
    $this->delegate = fn (array $fields, array $attributes = []): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => $fields, 'valid_until' => now()->addDay(), ...$attributes,
    ]);
});

it('TC-48, ODONTO-02/03/05, D-178: dokter menyimpan kondisi per gigi dan permukaan dengan catatan, audit langsung, dan toast', function () {
    $entries = [($this->entry)(16, 'occlusal', $this->caries, 'Lubang dalam'), ($this->entry)(16, null, $this->filling), ($this->entry)(55, 'mesial')];
    $this->actingAs($this->owner)->from('/staff/dashboard')->put($this->url, [
        'entries' => $entries, 'base_version' => 0, 'visit_id' => 999999, 'patient_id' => 999999, 'recorded_by_user_id' => 999999,
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    expect(($this->stored)())->toBe([
        ($this->entry)(16, null, $this->filling), ($this->entry)(16, 'occlusal', $this->caries, 'Lubang dalam'), ($this->entry)(55, 'mesial'),
    ]);
    $rows = OdontogramEntry::query()->where('visit_id', $this->visit->id)->get();
    expect($rows->pluck('patient_id')->unique()->all())->toBe([$this->visit->patient_id])
        ->and($rows->pluck('recorded_by_user_id')->unique()->all())->toBe([$this->owner->id]);
    $audit = Activity::query()->sole();
    expect($audit->log_name)->toBe('medical-records')->and($audit->description)->toBe('save_odontogram')
        ->and($audit->causer_id)->toBe($this->owner->id)->and($audit->subject_type)->toBe(Visit::class)->and($audit->subject_id)->toBe($this->visit->id)
        ->and($audit->properties->all())->toEqual([
            'old' => [], 'new' => [($this->entry)(16, null, $this->filling), ($this->entry)(16, 'occlusal', $this->caries, 'Lubang dalam'), ($this->entry)(55, 'mesial')],
            'method' => 'direct',
        ]);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Odontogram '.$this->visit->patient->name.' berhasil disimpan.',
    ]));
    $this->assertDatabaseCount('medical_records', 0);
});

it('TC-48, ODONTO-04, D-178: simpan mengganti seluruh entri kunjungan dan audit old/new tanpa version, kunjungan lain tidak tersentuh', function () {
    $otherVisit = Visit::factory()->create();
    $otherEntry = OdontogramEntry::factory()->create(['visit_id' => $otherVisit->id, 'tooth_number' => 11]);
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, 'occlusal'), ($this->entry)(26, null)], 'base_version' => 0])->assertRedirect();
    $this->putJson($this->url, ['entries' => [($this->entry)(26, null, $this->filling, 'Diganti')], 'base_version' => 1])->assertRedirect();
    expect(($this->stored)())->toBe([($this->entry)(26, null, $this->filling, 'Diganti')])
        ->and($otherEntry->refresh()->tooth_number)->toBe(11);
    $audit = Activity::query()->latest('id')->first();
    expect($audit->properties->all())->toEqual([
        'old' => [($this->entry)(16, 'occlusal'), ($this->entry)(26, null)],
        'new' => [($this->entry)(26, null, $this->filling, 'Diganti')], 'method' => 'direct',
    ])->and($audit->properties->has('version'))->toBeFalse();
    $this->assertDatabaseCount('activity_log', 2);
});

it('D-178: entries kosong mengosongkan odontogram kunjungan dan kiriman sama tanpa urutan sukses tanpa tulis atau audit', function () {
    $entries = [($this->entry)(16, 'occlusal'), ($this->entry)(26, null)];
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => $entries, 'base_version' => 0])->assertRedirect();
    $created = OdontogramEntry::query()->pluck('created_at', 'id')->all();
    $this->travel(5)->minutes();
    $this->putJson($this->url, ['entries' => array_reverse($entries), 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect(OdontogramEntry::query()->pluck('created_at', 'id')->all())->toEqual($created);
    $this->assertDatabaseCount('activity_log', 1);
    $this->putJson($this->url, ['entries' => [], 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect(($this->stored)())->toBe([]);
    $this->assertDatabaseCount('activity_log', 2);
    expect(Activity::query()->latest('id')->first()->properties->all())->toEqual(['old' => $entries, 'new' => [], 'method' => 'direct']);
});

it('D-178: simpan odontogram tidak menyentuh catatan medis, versi, atau membuat record', function () {
    $record = MedicalRecord::factory()->create(['visit_id' => $this->visit->id, 'diagnosis' => 'Diagnosis tetap', 'version' => 3]);
    $before = $record->refresh()->getRawOriginal();
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    expect($record->refresh()->getRawOriginal())->toBe($before);
});

it('ODONTO-01, D-178: nomor gigi harus FDI sah dan bilangan bulat', function (mixed $number) {
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null), [...($this->entry)(16, null), 'tooth_number' => $number]]])
        ->assertUnprocessable()->assertJsonValidationErrors('entries.1.tooth_number');
    $this->assertDatabaseCount('odontogram_entries', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with([0, 10, 19, 29, 56, 66, 76, 86, 90, 99, 255, 'abc', null, [16]]);

it('ODONTO-01, D-178: pesan nomor gigi tidak valid, kondisi tidak tersedia, dan duplikat memakai teks Indonesia', function () {
    $inactive = ToothCondition::factory()->create(['is_active' => false]);
    $response = $this->actingAs($this->owner)->putJson($this->url, ['entries' => [
        [...($this->entry)(10, null)],
        [...($this->entry)(16, null, $inactive)],
        ($this->entry)(17, 'mesial'), ($this->entry)(17, 'mesial'),
    ], 'base_version' => 0])->assertUnprocessable();
    expect($response->json('errors'))->toEqual([
        'entries.0.tooth_number' => ['Nomor gigi tidak valid.'],
        'entries.1.tooth_condition_id' => ['Kondisi gigi yang dipilih tidak tersedia.'],
        'entries.3.tooth_number' => ['Gigi dan permukaan ini sudah dipilih lebih dari sekali.'],
    ]);
});

it('ODONTO-02/03, D-178: kondisi tidak ada atau nonaktif, permukaan salah, catatan terlalu panjang, dan bentuk salah ditolak', function (array $override, string $errorKey) {
    $entry = [...($this->entry)(16, null), ...$override];
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [$entry]])->assertUnprocessable()->assertJsonValidationErrors($errorKey);
    $this->assertDatabaseCount('odontogram_entries', 0);
})->with([
    'kondisi hilang' => [['tooth_condition_id' => 999999], 'entries.0.tooth_condition_id'],
    'kondisi kosong' => [['tooth_condition_id' => null], 'entries.0.tooth_condition_id'],
    'permukaan asing' => [['surface' => 'tengah'], 'entries.0.surface'],
    'catatan 256 karakter' => [['note' => str_repeat('a', 256)], 'entries.0.note'],
    'catatan bukan teks' => [['note' => ['x']], 'entries.0.note'],
]);

it('D-178: entries wajib hadir berbentuk daftar dan duplikat pasangan sama ditolak, pasangan beda boleh', function () {
    $this->actingAs($this->owner)->putJson($this->url, [])->assertUnprocessable()->assertJsonValidationErrors('entries');
    $this->putJson($this->url, ['entries' => 'teks'])->assertUnprocessable()->assertJsonValidationErrors('entries');
    $this->putJson($this->url, ['entries' => ['bukan entri']])->assertUnprocessable()->assertJsonValidationErrors('entries.0');
    $this->putJson($this->url, ['entries' => [($this->entry)(16, null), ($this->entry)(16, null, $this->filling)]])
        ->assertUnprocessable()->assertJsonValidationErrors('entries.1.tooth_number');
    $this->putJson($this->url, ['entries' => [($this->entry)(16, 'mesial'), ($this->entry)(16, 'mesial')]])
        ->assertUnprocessable()->assertJsonValidationErrors('entries.1.tooth_number');
    $this->assertDatabaseCount('odontogram_entries', 0);
    $this->putJson($this->url, ['entries' => [($this->entry)(16, null), ($this->entry)(16, 'mesial'), ($this->entry)(16, 'distal'), ($this->entry)(26, null)], 'base_version' => 0])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('odontogram_entries', 4);
});

it('D-178: semua 52 gigi FDI dengan lima permukaan dan seluruh gigi tanpa batas jumlah baru', function () {
    $entries = [];
    foreach ([...FdiTooth::permanentNumbers(), ...FdiTooth::primaryNumbers()] as $tooth) {
        foreach ([null, 'mesial', 'distal', 'occlusal', 'buccal', 'lingual'] as $surface) {
            $entries[] = ($this->entry)($tooth, $surface);
        }
    }
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => $entries, 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('odontogram_entries', 312);
});

it('D-178: kegagalan di tengah penggantian membatalkan seluruh transaksi', function () {
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0])->assertRedirect();
    $before = ($this->stored)();
    $auditCount = Activity::query()->count();
    Activity::creating(function (): never {
        throw new RuntimeException('audit gagal');
    });
    expect(fn () => app(SaveOdontogram::class)->handle($this->visit, [($this->entry)(26, null)], $this->owner, 1))->toThrow(RuntimeException::class);
    Activity::flushEventListeners();
    expect(($this->stored)())->toBe($before)->and(Activity::query()->count())->toBe($auditCount);
});

it('ODONTO-06, D-165, D-178: dokter bukan pemilik 404, tanpa permission edit 403, Superadmin dan role lain 403 tanpa tulis', function () {
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($other)->putJson($this->url, ['entries' => [($this->entry)(16, null)]])->assertNotFound();
    foreach (['patient', 'admin', 'superadmin'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $actor->givePermissionTo('medical-records.edit');
        $this->actingAs($actor)->putJson($this->url, ['entries' => [($this->entry)(16, null)]])->assertForbidden();
    }
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null)]])->assertForbidden();
    $this->assertDatabaseCount('odontogram_entries', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('ODONTO-06, D-165: dokter pemilik tetap boleh mengisi kunjungan selesai', function () {
    $this->visit->update(['finished_at' => now('UTC')->subDay()]);
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('odontogram_entries', 1);
});

it('ODONTO-06, D-169, D-178: asisten dengan delegasi odontogram menyimpan langsung dengan audit delegation', function () {
    $delegation = ($this->delegate)(['odontogram']);
    ($this->delegate)(['odontogram', 'diagnosis']);
    ($this->delegate)(['diagnosis']);
    $this->actingAs($this->assistant)->from('/staff/dashboard')->put($this->url, ['entries' => [($this->entry)(16, 'occlusal')], 'base_version' => 0])
        ->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    expect(($this->stored)())->toBe([($this->entry)(16, 'occlusal')])
        ->and(OdontogramEntry::query()->sole()->recorded_by_user_id)->toBe($this->assistant->id);
    $audit = Activity::query()->sole();
    expect($audit->causer_id)->toBe($this->assistant->id)->and($audit->description)->toBe('save_odontogram')
        ->and($audit->properties->all())->toEqual([
            'old' => [], 'new' => [($this->entry)(16, 'occlusal')], 'method' => 'delegation',
            'delegation_ids' => [$delegation->id, $delegation->id + 1], 'giver_user_id' => $this->owner->id,
        ]);
});

it('ODONTO-06, D-169, D-178: asisten tanpa delegasi odontogram berlaku ditolak 403 tanpa tulis', function (string $case) {
    match ($case) {
        'tanpa delegasi' => null,
        'hanya teks' => ($this->delegate)(['diagnosis']),
        'hanya izin tampilan' => ($this->delegate)([], ['can_manage_visibility' => true]),
        'dicabut' => ($this->delegate)(['odontogram'], ['status' => 'revoked', 'revoked_at' => now()]),
        'kedaluwarsa' => ($this->delegate)(['odontogram'], ['valid_until' => now()->subSecond()]),
        'dokter lain' => ($this->delegate)(['odontogram'], ['doctor_id' => DoctorBranch::factory()->create()->doctor_id]),
        'cabang lain' => ($this->delegate)(['odontogram'], ['branch_id' => Branch::factory()->create()->id]),
        'asisten lain' => ($this->delegate)(['odontogram'], ['assistant_user_id' => User::factory()->create()->id]),
    };
    $this->actingAs($this->assistant)->putJson($this->url, ['entries' => [($this->entry)(16, null)]])->assertForbidden();
    $this->assertDatabaseCount('odontogram_entries', 0);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['tanpa delegasi', 'hanya teks', 'hanya izin tampilan', 'dicabut', 'kedaluwarsa', 'dokter lain', 'cabang lain', 'asisten lain']);

it('ODONTO-06, D-38, D-169: delegasi tepat di valid_until masih berlaku dan sedetik sesudahnya tidak', function () {
    ($this->delegate)(['odontogram'], ['valid_until' => now()]);
    $this->actingAs($this->assistant)->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->travel(1)->seconds();
    $this->putJson($this->url, ['entries' => [($this->entry)(26, null)]])->assertForbidden();
    $this->assertDatabaseCount('odontogram_entries', 1);
});

it('D-169, D-178: delegasi dibaca ulang setelah kunci kunjungan dan kosong membuat Action melempar AuthorizationException', function () {
    ($this->delegate)(['odontogram']);
    $this->actingAs($this->assistant);
    MedicalEditDelegation::query()->update(['status' => 'revoked', 'revoked_at' => now()]);
    expect(fn () => app(SaveOdontogram::class)->handle($this->visit, [($this->entry)(16, null)], $this->assistant, 0))->toThrow(AuthorizationException::class);
    expect(DB::table('odontogram_entries')->count())->toBe(0);
});

it('ODONTO-06, D-178: asisten tanpa assignment aktif ke praktik kunjungan mendapat 403 walau punya delegasi', function () {
    ($this->delegate)(['odontogram']);
    $outsider = User::factory()->assistantOf(DoctorBranch::factory()->create()->doctor, Branch::factory()->create())->withCurrentConsent()->create();
    ($this->delegate)(['odontogram'], ['assistant_user_id' => $outsider->id]);
    $this->actingAs($outsider)->putJson($this->url, ['entries' => [($this->entry)(16, null)]])->assertForbidden();
    $this->assertDatabaseCount('odontogram_entries', 0);
});

it('TC-36, D-178: kunjungan hilang 404 dan sisipan metode atau delegasi dari input tidak dipakai', function () {
    $this->actingAs($this->owner)->putJson('/staff/visits/'.($this->visit->id + 1000).'/odontogram', ['entries' => []])->assertNotFound();
    $this->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0, 'method' => 'delegation', 'delegation_ids' => [1], 'giver_user_id' => 1])->assertRedirect();
    expect(Activity::query()->sole()->properties->all())->toEqual(['old' => [], 'new' => [($this->entry)(16, null)], 'method' => 'direct']);
});

it('D-179, 03-data-model.md §1: simpan ulang menandai entri lama diganti tanpa menghapus baris; yang aktif hanya set baru', function () {
    $otherVisit = Visit::factory()->create();
    $otherEntry = OdontogramEntry::factory()->create(['visit_id' => $otherVisit->id, 'tooth_number' => 11]);
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, 'occlusal'), ($this->entry)(26, null)], 'base_version' => 0])->assertRedirect();
    $firstAt = now();
    $this->travel(5)->minutes();
    $secondAt = now();
    $this->putJson($this->url, ['entries' => [($this->entry)(26, null, $this->filling, 'Diganti')], 'base_version' => 1])->assertRedirect();
    $this->assertDatabaseCount('odontogram_entries', 4);
    $rows = OdontogramEntry::query()->where('visit_id', $this->visit->id)->orderBy('id')->get();
    expect($rows->pluck('superseded_at')->map(fn ($at) => $at?->toISOString())->all())
        ->toBe([$secondAt->toISOString(), $secondAt->toISOString(), null])
        ->and($rows->pluck('tooth_number')->all())->toBe([16, 26, 26])
        ->and($rows->last()->created_at->equalTo($secondAt))->toBeTrue()
        ->and(($this->stored)())->toBe([($this->entry)(26, null, $this->filling, 'Diganti')])
        ->and($otherEntry->refresh()->superseded_at)->toBeNull()
        ->and($firstAt->lessThan($secondAt))->toBeTrue();
});

it('D-179: baris yang sudah diganti tidak ditandai ulang pada simpan berikutnya dan riwayat tetap utuh', function () {
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0])->assertRedirect();
    $this->travel(5)->minutes();
    $replacedAt = now();
    $this->putJson($this->url, ['entries' => [($this->entry)(17, null)], 'base_version' => 1])->assertRedirect();
    $this->travel(5)->minutes();
    $this->putJson($this->url, ['entries' => [($this->entry)(18, null)], 'base_version' => 2])->assertRedirect();
    $rows = OdontogramEntry::query()->where('visit_id', $this->visit->id)->orderBy('id')->get();
    expect($rows)->toHaveCount(3)
        ->and($rows[0]->superseded_at->equalTo($replacedAt))->toBeTrue()
        ->and($rows[1]->superseded_at->equalTo($replacedAt->copy()->addMinutes(5)))->toBeTrue()
        ->and($rows[2]->superseded_at)->toBeNull()
        ->and(($this->stored)())->toBe([($this->entry)(18, null)]);
});

it('D-179: entries kosong menandai seluruh entri aktif diganti tanpa menghapus satu baris pun', function () {
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, 'occlusal'), ($this->entry)(26, null)], 'base_version' => 0])->assertRedirect();
    $this->putJson($this->url, ['entries' => [], 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('odontogram_entries', 2);
    expect(OdontogramEntry::query()->whereNull('superseded_at')->count())->toBe(0)
        ->and(OdontogramEntry::query()->whereNotNull('superseded_at')->count())->toBe(2)
        ->and(($this->stored)())->toBe([]);
});

it('D-179: kiriman sama (no-op) tidak menandai, menulis, atau mengubah updated_at baris mana pun', function () {
    $entries = [($this->entry)(16, 'occlusal'), ($this->entry)(26, null)];
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => $entries, 'base_version' => 0])->assertRedirect();
    $before = DB::table('odontogram_entries')->orderBy('id')->get()->all();
    $this->travel(5)->minutes();
    $this->putJson($this->url, ['entries' => array_reverse($entries), 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect(DB::table('odontogram_entries')->orderBy('id')->get()->all())->toEqual($before)
        ->and(OdontogramEntry::query()->whereNotNull('superseded_at')->count())->toBe(0);
});

it('D-179: kegagalan audit membatalkan penandaan diganti dan baris baru', function () {
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(16, null)], 'base_version' => 0])->assertRedirect();
    Activity::creating(function (): never {
        throw new RuntimeException('audit gagal');
    });
    expect(fn () => app(SaveOdontogram::class)->handle($this->visit, [($this->entry)(26, null)], $this->owner, 1))->toThrow(RuntimeException::class);
    Activity::flushEventListeners();
    $this->assertDatabaseCount('odontogram_entries', 1);
    expect(OdontogramEntry::query()->sole()->superseded_at)->toBeNull();
});

it('D-179: audit old hanya memuat entri aktif walau ada riwayat diganti', function () {
    OdontogramEntry::factory()->superseded()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'tooth_condition_id' => $this->caries->id]);
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 12, 'tooth_condition_id' => $this->caries->id]);
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [($this->entry)(11, null)], 'base_version' => 0])->assertRedirect();
    expect(Activity::query()->sole()->properties->all())->toEqual([
        'old' => [($this->entry)(12, null)], 'new' => [($this->entry)(11, null)], 'method' => 'direct',
    ]);
    $this->assertDatabaseCount('odontogram_entries', 3);
});

it('D-179: set yang sama dengan entri aktif tetap no-op walau ada riwayat diganti yang berbeda', function () {
    OdontogramEntry::factory()->superseded()->create(['visit_id' => $this->visit->id, 'tooth_number' => 11, 'tooth_condition_id' => $this->caries->id]);
    $this->actingAs($this->owner)->putJson($this->url, ['entries' => [], 'base_version' => 0])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('odontogram_entries', 1);
});
