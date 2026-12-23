<?php

use App\Actions\MedicalRecords\SaveFollowUp;
use App\Enums\FollowUpStatus;
use App\Http\Resources\NotificationResource;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalEditDelegation;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\FollowUpScheduled;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    // 12 Nov 2026 10:00 UTC = 12 Nov 17:00 WIB (cabang Asia/Jakarta): hari ini lokal cabang = 2026-11-12.
    $this->travelTo(now('UTC')->setDate(2026, 11, 12)->setTime(10, 0));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->account = User::factory()->withCurrentConsent()->create();
    $this->visit->patient->update(['account_user_id' => $this->account->id]);
    $this->name = $this->visit->patient->name;
    $this->storeUrl = '/staff/visits/'.$this->visit->id.'/follow-ups';
    $this->existing = fn (array $attributes = []): FollowUp => FollowUp::factory()->create([
        'visit_id' => $this->visit->id, 'due_on' => '2026-11-20', 'note' => 'Kontrol awal', 'created_by_user_id' => $this->owner->id, ...$attributes,
    ]);
    $this->updateUrl = fn (FollowUp $followUp): string => '/staff/follow-ups/'.$followUp->id;
});

it('MED-07, DL-13: dokter pemilik membuat tindak lanjut; data pasien/dokter dari kunjungan, status terjadwal, toast tanpa isi klinis', function () {
    $this->actingAs($this->owner)->from('/staff/dashboard')->post($this->storeUrl, [
        'due_on' => '2026-11-26', 'note' => 'Kontrol tambalan', 'status' => 'completed',
        'patient_id' => 999999, 'doctor_id' => 999999, 'visit_id' => 999999, 'created_by_user_id' => 999999,
    ])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    $followUp = FollowUp::query()->sole();
    expect($followUp->visit_id)->toBe($this->visit->id)->and($followUp->patient_id)->toBe($this->visit->patient_id)
        ->and($followUp->doctor_id)->toBe($this->doctor->id)->and($followUp->created_by_user_id)->toBe($this->owner->id)
        ->and($followUp->due_on->toDateString())->toBe('2026-11-26')->and($followUp->note)->toBe('Kontrol tambalan')
        ->and($followUp->status)->toBe(FollowUpStatus::Scheduled);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Jadwal kontrol '.$this->name.' berhasil dibuat.',
    ]));
});

it('MED-07: tanggal saja, catatan saja, atau keduanya sah; satu kunjungan boleh punya banyak tindak lanjut', function () {
    $this->actingAs($this->owner);
    $this->postJson($this->storeUrl, ['due_on' => '2026-11-12'])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($this->storeUrl, ['note' => 'Cukup saran tanpa tanggal'])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson($this->storeUrl, ['due_on' => '2026-12-01', 'note' => 'Kontrol ketiga'])->assertRedirect()->assertSessionHasNoErrors();
    expect(FollowUp::query()->where('visit_id', $this->visit->id)->count())->toBe(3)
        ->and(FollowUp::query()->whereNull('due_on')->sole()->note)->toBe('Cukup saran tanpa tanggal');
});

it('MED-07, D-188: tanggal dan catatan sama-sama kosong ditolak 422 tanpa tulis, audit, atau notifikasi', function (array $body) {
    $response = $this->actingAs($this->owner)->postJson($this->storeUrl, $body)->assertUnprocessable()->assertJsonValidationErrors('due_on');
    expect($response->json('errors.due_on.0'))->toBe('Isi tanggal kontrol atau saran kontrol.');
    $this->assertDatabaseCount('follow_ups', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([[[]], [['due_on' => null, 'note' => null]], [['due_on' => '', 'note' => '   ']]]);

it('MED-07, D-188: tanggal kontrol tidak boleh sebelum hari ini menurut zona waktu cabang (batas tengah malam WIB)', function () {
    // 12 Nov 2026 17:30 UTC = 13 Nov 00:30 WIB: kemarin lokal = 12 Nov, hari ini lokal = 13 Nov.
    $this->travelTo(now('UTC')->setDate(2026, 11, 12)->setTime(17, 30));
    $this->actingAs($this->owner);
    $response = $this->postJson($this->storeUrl, ['due_on' => '2026-11-12'])->assertUnprocessable()->assertJsonValidationErrors('due_on');
    expect($response->json('errors.due_on.0'))->toBe('Tanggal kontrol tidak boleh sebelum hari ini.');
    $this->assertDatabaseCount('follow_ups', 0);
    $this->postJson($this->storeUrl, ['due_on' => '2026-11-13'])->assertRedirect()->assertSessionHasNoErrors();
    expect(FollowUp::query()->sole()->due_on->toDateString())->toBe('2026-11-13');
});

it('MED-07, D-188: format tanggal, tipe catatan, dan status tidak valid ditolak 422 berpesan Indonesia', function () {
    $this->actingAs($this->owner);
    foreach (['12-11-2026', '2026-13-40', 'besok', ['2026-11-20']] as $due) {
        $this->postJson($this->storeUrl, ['due_on' => $due, 'note' => 'Catatan'])->assertUnprocessable()->assertJsonValidationErrors('due_on');
    }
    $this->postJson($this->storeUrl, ['due_on' => '2026-11-20', 'note' => ['bukan teks']])->assertUnprocessable()->assertJsonValidationErrors('note');
    $followUp = ($this->existing)();
    $response = $this->patchJson(($this->updateUrl)($followUp), ['status' => 'tidak-ada', 'base_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($response->json('errors.status.0'))->toBe('Status tindak lanjut yang dipilih tidak valid.');
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('MED-10, DL-24, D-28: pembuatan dan perubahan tercatat di activitylog medical-records dengan nilai lama/baru, pengubah, dan waktu', function () {
    $this->actingAs($this->owner)->postJson($this->storeUrl, ['due_on' => '2026-11-26', 'note' => 'Kontrol tambalan'])->assertRedirect();
    $followUp = FollowUp::query()->sole();
    $created = Activity::query()->sole();
    expect($created->log_name)->toBe('medical-records')->and($created->description)->toBe('save_follow_up')
        ->and($created->causer_id)->toBe($this->owner->id)->and($created->subject_type)->toBe(FollowUp::class)->and($created->subject_id)->toBe($followUp->id)
        ->and($created->created_at->equalTo(now()))->toBeTrue()
        ->and($created->properties->toArray())->toEqual([
            'old' => null, 'new' => ['due_on' => '2026-11-26', 'note' => 'Kontrol tambalan', 'status' => 'scheduled'], 'method' => 'direct',
        ]);

    $this->travelTo(now()->addHour());
    $this->patchJson(($this->updateUrl)($followUp), ['due_on' => '2026-12-03', 'note' => 'Kontrol tambalan', 'status' => 'scheduled', 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $followUp->refresh();
    expect($followUp->due_on->toDateString())->toBe('2026-12-03')->and($followUp->created_by_user_id)->toBe($this->owner->id);
    $updated = Activity::query()->latest('id')->first();
    expect(Activity::query()->count())->toBe(2)->and($updated->description)->toBe('save_follow_up')
        ->and($updated->causer_id)->toBe($this->owner->id)->and($updated->created_at->equalTo(now()))->toBeTrue()
        ->and($updated->properties->toArray())->toEqual(['old' => ['due_on' => '2026-11-26'], 'new' => ['due_on' => '2026-12-03'], 'method' => 'direct']);
});

it('MED-10: perubahan catatan dan status dicatat sebagai nilai lama/baru, tanpa menghapus baris', function () {
    $followUp = ($this->existing)();
    $this->actingAs($this->owner)->patchJson(($this->updateUrl)($followUp), ['note' => 'Kontrol dipercepat', 'status' => 'cancelled', 'base_version' => 1])->assertRedirect();
    expect($followUp->refresh()->status)->toBe(FollowUpStatus::Cancelled)->and($followUp->note)->toBe('Kontrol dipercepat');
    $audit = Activity::query()->sole();
    expect($audit->properties->toArray())->toEqual([
        'old' => ['note' => 'Kontrol awal', 'status' => 'scheduled'], 'new' => ['note' => 'Kontrol dipercepat', 'status' => 'cancelled'], 'method' => 'direct',
    ]);
    $this->assertDatabaseCount('follow_ups', 1);
});

it('MED-07, MED-10: tanpa perubahan nyata (nilai sama, body kosong) sukses tanpa tulis, audit, dan notifikasi', function () {
    $followUp = ($this->existing)();
    $before = $followUp->refresh()->getRawOriginal();
    $this->travelTo(now()->addHour());
    foreach ([[], ['due_on' => '2026-11-20', 'note' => 'Kontrol awal', 'status' => 'scheduled']] as $body) {
        $this->actingAs($this->owner)->from('/staff/dashboard')->patch(($this->updateUrl)($followUp), [...$body, 'base_version' => 1])->assertRedirect('/staff/dashboard')->assertSessionHasNoErrors();
    }
    expect($followUp->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
    $this->get('/staff/dashboard')->assertInertia(fn (Assert $page) => $page->hasFlash('toast', [
        'type' => 'success', 'message' => 'Jadwal kontrol '.$this->name.' berhasil disimpan.',
    ]));
});

it('MED-07, D-188: tanggal hanya dicek saat nilainya berubah; catatan tindak lanjut lama yang sudah lewat tetap bisa disunting', function () {
    $followUp = ($this->existing)(['due_on' => '2026-11-01']);
    $this->actingAs($this->owner)->patchJson(($this->updateUrl)($followUp), ['due_on' => '2026-11-01', 'note' => 'Catatan baru', 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($followUp->refresh()->note)->toBe('Catatan baru');
    $response = $this->patchJson(($this->updateUrl)($followUp), ['due_on' => '2026-11-05', 'base_version' => 2])->assertUnprocessable()->assertJsonValidationErrors('due_on');
    expect($response->json('errors.due_on.0'))->toBe('Tanggal kontrol tidak boleh sebelum hari ini.')
        ->and($followUp->refresh()->due_on->toDateString())->toBe('2026-11-01');
});

it('MED-07, D-188: ubah yang menghasilkan tanggal dan catatan sama-sama kosong ditolak', function () {
    $followUp = ($this->existing)(['due_on' => '2026-11-20', 'note' => null]);
    $response = $this->actingAs($this->owner)->patchJson(($this->updateUrl)($followUp), ['due_on' => null, 'base_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('due_on');
    expect($response->json('errors.due_on.0'))->toBe('Isi tanggal kontrol atau saran kontrol.')
        ->and($followUp->refresh()->due_on->toDateString())->toBe('2026-11-20');
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-188: selesai dan dibatalkan bersifat final; perubahan apa pun ditolak 422, nilai sama tetap no-op', function (FollowUpStatus $final) {
    $followUp = ($this->existing)(['status' => $final]);
    $before = $followUp->refresh()->getRawOriginal();
    foreach ([['note' => 'Diubah'], ['status' => 'scheduled'], ['due_on' => '2026-12-01'], ['status' => $final === FollowUpStatus::Completed ? 'cancelled' : 'completed']] as $body) {
        $response = $this->actingAs($this->owner)->patchJson(($this->updateUrl)($followUp), [...$body, 'base_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('status');
        expect($response->json('errors.status.0'))->toBe('Tindak lanjut yang sudah selesai atau dibatalkan tidak dapat diubah.');
    }
    $this->patchJson(($this->updateUrl)($followUp), ['status' => $final->value, 'note' => 'Kontrol awal', 'base_version' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($followUp->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
})->with([FollowUpStatus::Completed, FollowUpStatus::Cancelled]);

it('MED-07, D-188: notifikasi FollowUpScheduled ke pemilik akun saat dibuat; payload empat key tanpa isi klinis, tanggal, atau URL', function () {
    $this->actingAs($this->owner)->postJson($this->storeUrl, ['due_on' => '2026-11-26', 'note' => 'Saran klinis privat'])->assertRedirect();
    $followUp = FollowUp::query()->sole();
    $notification = $this->account->notifications()->sole();
    expect($notification->type)->toBe(FollowUpScheduled::class)->and($notification->read_at)->toBeNull()
        ->and($notification->data)->toBe([
            'follow_up_id' => $followUp->id, 'patient_name' => $this->name, 'status' => 'scheduled',
            'message' => 'Jadwal kontrol untuk '.$this->name.' telah dibuat.',
        ]);
    $request = Request::create('/dashboard');
    $request->setUserResolver(fn () => $this->account);
    expect((new NotificationResource($notification))->resolve($request))->toBe([
        'id' => $notification->id, 'patient_name' => $this->name, 'message' => $notification->data['message'],
        'created_at' => $notification->created_at->toISOString(), 'read_at' => null, 'url' => null,
    ]);
    $this->assertDatabaseCount('notifications', 1);
});

it('MED-07, D-188: perubahan nyata dan pembatalan memberi notifikasi; selesai dan no-op tidak', function () {
    $followUp = ($this->existing)();
    $this->actingAs($this->owner)->patchJson(($this->updateUrl)($followUp), ['note' => 'Kontrol dipercepat', 'base_version' => 1])->assertRedirect();
    $this->travelTo(now()->addMinute());
    $this->patchJson(($this->updateUrl)($followUp), ['note' => 'Kontrol dipercepat', 'base_version' => 2])->assertRedirect();
    $this->patchJson(($this->updateUrl)($followUp), ['status' => 'cancelled', 'base_version' => 2])->assertRedirect();
    expect($this->account->notifications()->reorder('created_at')->get()->map(fn ($n) => [$n->data['status'], $n->data['message']])->all())->toBe([
        ['scheduled', 'Jadwal kontrol untuk '.$this->name.' telah diubah.'],
        ['cancelled', 'Jadwal kontrol untuk '.$this->name.' dibatalkan.'],
    ]);

    $done = ($this->existing)();
    $this->patchJson(($this->updateUrl)($done), ['status' => 'completed', 'base_version' => 1])->assertRedirect();
    expect($done->refresh()->status)->toBe(FollowUpStatus::Completed)->and($this->account->notifications()->count())->toBe(2);
    expect(Activity::query()->where('subject_id', $done->id)->count())->toBe(1);
});

it('MED-07: pasien tanpa akun disimpan tanpa notifikasi dan tanpa fallback ke akun lain', function () {
    $this->visit->patient->update(['account_user_id' => null]);
    $this->actingAs($this->owner)->postJson($this->storeUrl, ['note' => 'Kontrol'])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('notifications', 0);
    expect(Activity::query()->count())->toBe(1);
});

it('D-188: notifikasi menunggu commit terluar, nama dan penerima dibekukan, rollback membuang tindak lanjut dan callback', function (bool $commit) {
    DB::beginTransaction();
    $followUp = app(SaveFollowUp::class)->handle($this->visit, null, ['note' => 'Kontrol'], $this->owner);
    $this->assertDatabaseCount('notifications', 0);
    $this->visit->patient->update(['name' => 'Nama berubah', 'account_user_id' => null]);
    if ($commit) {
        DB::commit();
        expect($this->account->notifications()->sole()->data)->toMatchArray(['patient_name' => $this->name, 'follow_up_id' => $followUp->id]);
    } else {
        DB::rollBack();
        DB::transaction(fn () => DB::select('select 1'));
    }
    $this->assertDatabaseCount('follow_ups', $commit ? 1 : 0);
    $this->assertDatabaseCount('notifications', $commit ? 1 : 0);
    $this->assertDatabaseCount('activity_log', $commit ? 1 : 0);
})->with([true, false]);

it('MED-10: audit gagal membatalkan simpan tindak lanjut dan tidak mengirim notifikasi', function () {
    Activity::creating(function (): never {
        throw new RuntimeException('audit gagal');
    });
    expect(fn () => app(SaveFollowUp::class)->handle($this->visit, null, ['note' => 'Kontrol'], $this->owner))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('follow_ups', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('MED-07, D-165, D-188: Action mengunci kunjungan lebih dulu lalu tindak lanjut (for update)', function () {
    $followUp = ($this->existing)();
    DB::enableQueryLog();
    app(SaveFollowUp::class)->handle($this->visit, $followUp, ['note' => 'Baru', 'base_version' => 1], $this->owner);
    $queries = collect(DB::getQueryLog())->pluck('query')->map(strtolower(...));
    DB::disableQueryLog();
    expect($queries->first(fn (string $q): bool => str_contains($q, 'for update')))->toContain('from `visits`')
        ->and($queries->first(fn (string $q): bool => str_contains($q, 'from `follow_ups`') && str_contains($q, 'for update')))->not->toBeNull();
});

it('MED-10, D-188 keputusan user: asisten tidak bisa membuat atau mengubah tindak lanjut, juga dengan delegasi semua field', function () {
    MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => ['complaint', 'findings', 'diagnosis', 'treatment', 'medication', 'summary', 'recommendation', 'odontogram'],
        'can_manage_visibility' => true, 'valid_until' => now()->addDay(),
    ]);
    $followUp = ($this->existing)();
    $before = $followUp->refresh()->getRawOriginal();
    $this->actingAs($this->assistant)->postJson($this->storeUrl, ['note' => 'Dicoba'])->assertForbidden();
    $this->patchJson(($this->updateUrl)($followUp), ['note' => 'Dicoba ubah'])->assertForbidden();
    expect($followUp->refresh()->getRawOriginal())->toBe($before);
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('ACCESS-07, D-28, D-188: superadmin ditolak walau permission klinis diberikan manual', function () {
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $superadmin->givePermissionTo(['medical-records.view', 'medical-records.edit']);
    $followUp = ($this->existing)();
    $this->actingAs($superadmin)->postJson($this->storeUrl, ['note' => 'Dicoba'])->assertForbidden();
    $this->patchJson(($this->updateUrl)($followUp), ['note' => 'Dicoba'])->assertForbidden();
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-10: dokter tanpa permission edit, dokter lain (404), dan pasien ditolak tanpa tulis', function () {
    $followUp = ($this->existing)();
    $other = User::factory()->doctor()->withCurrentConsent()->create();
    $this->actingAs($other)->postJson($this->storeUrl, ['note' => 'Dicoba'])->assertNotFound();
    $this->patchJson(($this->updateUrl)($followUp), ['note' => 'Dicoba'])->assertNotFound();
    $patient = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create();
    $this->actingAs($patient)->postJson($this->storeUrl, ['note' => 'Dicoba'])->assertForbidden();
    $this->patchJson(($this->updateUrl)($followUp), ['note' => 'Dicoba'])->assertForbidden();
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    $this->actingAs($this->owner->refresh())->postJson($this->storeUrl, ['note' => 'Dicoba'])->assertForbidden();
    $this->patchJson(($this->updateUrl)($followUp), ['note' => 'Dicoba'])->assertForbidden();
    expect($followUp->refresh()->note)->toBe('Kontrol awal');
    $this->assertDatabaseCount('follow_ups', 1);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('MED-10: tamu diarahkan ke login', function () {
    $followUp = ($this->existing)();
    $this->post($this->storeUrl, ['note' => 'Dicoba'])->assertRedirect('/login');
    $this->patch(($this->updateUrl)($followUp), ['note' => 'Dicoba'])->assertRedirect('/login');
    expect($followUp->refresh()->note)->toBe('Kontrol awal');
});

it('MED-10, D-165: dokter pemilik tetap boleh setelah kunjungan selesai atau praktik dinonaktifkan; Action mengulang otorisasi', function () {
    $this->visit->update(['finished_at' => now()]);
    DoctorBranch::query()->where('doctor_id', $this->doctor->id)->update(['is_active' => false]);
    $this->actingAs($this->owner)->postJson($this->storeUrl, ['note' => 'Kontrol'])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseCount('follow_ups', 1);
    expect(fn () => app(SaveFollowUp::class)->handle($this->visit, null, ['note' => 'Lagi'], $this->assistant))
        ->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('follow_ups', 1);
});

it('D-188: tidak ada route hapus tindak lanjut (tanpa hard delete)', function () {
    $followUp = ($this->existing)();
    $this->actingAs($this->owner)->deleteJson(($this->updateUrl)($followUp))->assertStatus(405);
    $this->assertDatabaseCount('follow_ups', 1);
});
