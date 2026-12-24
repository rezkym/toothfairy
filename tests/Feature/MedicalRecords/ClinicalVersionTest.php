<?php

use App\Enums\FollowUpStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\FollowUp;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalRecord;
use App\Models\OdontogramEntry;
use App\Models\PeriodontalMeasurement;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

// Cek versi simpanan klinis (PK-40): domains/06-clinical-records/spec.md §4.18 dan domains/07-odontogram/spec.md §4.11.

const VERSION_CONFLICT = 'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';
const VERSION_MISSING = 'Versi catatan tidak ikut terkirim. Muat ulang halaman, lalu simpan lagi.';

beforeEach(function () {
    $this->withoutVite();
    // 12 Nov 2026 10:00 UTC = 17:00 WIB.
    $this->travelTo(now('UTC')->setDate(2026, 11, 12)->setTime(10, 0));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Dokter Sari']);
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Rina']);
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->visit->patient->update(['account_user_id' => User::factory()->withCurrentConsent()->create()->id]);
    $this->caries = ToothCondition::factory()->create(['code' => 'caries', 'label' => 'Karies (berlubang)']);
    $this->followUp = FollowUp::factory()->create([
        'visit_id' => $this->visit->id, 'due_on' => '2026-11-20', 'note' => 'Kontrol awal', 'created_by_user_id' => $this->owner->id,
    ]);
    $this->page = '/staff/visits/'.$this->visit->id;
    // Flash bertahan melewati redirect sampai sebuah halaman dirender, jadi browser yang mengikuti redirect ditiru di sini.
    $this->openPage = fn () => $this->get($this->page)->assertOk();
    $this->entry = fn (int $tooth): array => ['tooth_number' => $tooth, 'surface' => null, 'tooth_condition_id' => $this->caries->id, 'note' => null];
    $this->sites = fn (int $depth): array => [['site' => 'mid_buccal', 'probing_depth_mm' => $depth]];
    $this->delegate = fn (array $fields): MedicalEditDelegation => MedicalEditDelegation::factory()->create([
        'doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $this->branch->id,
        'allowed_fields' => $fields, 'valid_until' => now()->addDay(),
    ]);

    $this->saveRecord = fn (User $actor, array $body) => $this->actingAs($actor)->from($this->page)->patch($this->page.'/medical-record', $body);
    $this->saveOdontogram = fn (User $actor, array $body) => $this->actingAs($actor)->from($this->page)->put($this->page.'/odontogram', $body);
    $this->saveTooth = fn (User $actor, int $tooth, array $body) => $this->actingAs($actor)->from($this->page)->put($this->page.'/periodontal/'.$tooth, $body);
    $this->saveFollowUp = fn (User $actor, array $body) => $this->actingAs($actor)->from($this->page)->patch('/staff/follow-ups/'.$this->followUp->id, $body);

    $this->toothVersion = fn (int $tooth): int => (int) DB::table('periodontal_tooth_versions')
        ->where('visit_id', $this->visit->id)->where('tooth_number', $tooth)->value('version');
    $this->odontogramVersion = fn (): int => (int) DB::table('visits')->where('id', $this->visit->id)->value('odontogram_version');
    $this->entryTeeth = fn (): array => OdontogramEntry::query()->active()->where('visit_id', $this->visit->id)->orderBy('tooth_number')->pluck('tooth_number')->all();
    $this->depths = fn (int $tooth): array => PeriodontalMeasurement::query()->active()->where('visit_id', $this->visit->id)
        ->where('tooth_number', $tooth)->pluck('probing_depth_mm')->all();

    // Empat jalur simpan dalam satu bentuk, supaya aturan versi diuji sama pada semuanya. `start` = versi sebelum disimpan.
    $this->path = fn (string $kind): array => match ($kind) {
        'rekam medis' => [
            'start' => 0,
            'contents' => [['diagnosis' => 'Isi pertama'], ['diagnosis' => 'Isi kedua'], ['diagnosis' => 'Isi ketiga']],
            'send' => fn (array $body) => ($this->saveRecord)($this->owner, $body),
            'stored' => fn (): ?string => MedicalRecord::query()->where('visit_id', $this->visit->id)->value('diagnosis'),
            'version' => fn (): int => (int) MedicalRecord::query()->where('visit_id', $this->visit->id)->value('version'),
        ],
        'odontogram' => [
            'start' => 0,
            'contents' => [['entries' => [($this->entry)(16)]], ['entries' => [($this->entry)(26)]], ['entries' => [($this->entry)(36)]]],
            'send' => fn (array $body) => ($this->saveOdontogram)($this->owner, $body),
            'stored' => $this->entryTeeth,
            'version' => $this->odontogramVersion,
        ],
        'periodontal' => [
            'start' => 0,
            'contents' => [['sites' => ($this->sites)(4)], ['sites' => ($this->sites)(5)], ['sites' => ($this->sites)(6)]],
            'send' => fn (array $body) => ($this->saveTooth)($this->owner, 16, $body),
            'stored' => fn (): array => ($this->depths)(16),
            'version' => fn (): int => ($this->toothVersion)(16),
        ],
        'tindak lanjut' => [
            'start' => 1,
            'contents' => [['note' => 'Isi pertama'], ['note' => 'Isi kedua'], ['note' => 'Isi ketiga']],
            'send' => fn (array $body) => ($this->saveFollowUp)($this->owner, $body),
            'stored' => fn (): ?string => FollowUp::query()->whereKey($this->followUp->id)->value('note'),
            'version' => fn (): int => (int) DB::table('follow_ups')->where('id', $this->followUp->id)->value('version'),
        ],
    };
});

it('PK-40: diagnosis dokter tidak tertimpa simpanan asisten berdelegasi dari versi lama, dan galatnya base_version, bukan field_not_delegated', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Diagnosis awal', 'version' => 3]);
    ($this->delegate)(['treatment']);

    ($this->saveRecord)($this->owner, ['diagnosis' => 'Diagnosis Sari', 'base_version' => 3])->assertSessionHasNoErrors();
    ($this->openPage)();
    ($this->saveRecord)($this->assistant, ['diagnosis' => 'Diagnosis awal', 'treatment' => 'Tindakan Rina', 'base_version' => 3])
        ->assertRedirect($this->page)->assertSessionHasErrors(['base_version' => VERSION_CONFLICT])
        ->assertSessionDoesntHaveErrors('diagnosis')->assertInertiaFlashMissing('saved_version')->assertInertiaFlashMissing('toast');

    expect($record->refresh()->only(['diagnosis', 'treatment', 'version']))->toBe(['diagnosis' => 'Diagnosis Sari', 'treatment' => null, 'version' => 4])
        ->and(Activity::query()->sole()->causer_id)->toBe($this->owner->id);
});

it('PK-40: simpan kedua dari versi yang sama ditolak tanpa tulis, audit, atau notifikasi, juga pada simpan pertama', function (string $kind) {
    $path = ($this->path)($kind);
    [$first, $second] = $path['contents'];

    $path['send']([...$first, 'base_version' => $path['start']])->assertSessionHasNoErrors();
    ($this->openPage)();
    $stored = $path['stored']();
    $notifications = DB::table('notifications')->count();

    $path['send']([...$second, 'base_version' => $path['start']])
        ->assertRedirect($this->page)->assertSessionHasErrors(['base_version' => VERSION_CONFLICT])
        ->assertInertiaFlashMissing('saved_version')->assertInertiaFlashMissing('toast');

    expect($path['stored']())->toBe($stored)
        ->and($path['version']())->toBe($path['start'] + 1)
        ->and(Activity::query()->count())->toBe(1)
        ->and(DB::table('notifications')->count())->toBe($notifications);
    $this->assertDatabaseCount('medical_records', $kind === 'rekam medis' ? 1 : 0);
})->with(['rekam medis', 'odontogram', 'periodontal', 'tindak lanjut']);

it('PK-40: tanpa base_version, bukan angka, negatif, dan versi karangan yang lebih besar ditolak', function (string $kind, mixed $base, string $message) {
    $path = ($this->path)($kind);
    [$first, $second] = $path['contents'];
    $path['send']([...$first, 'base_version' => $path['start']])->assertSessionHasNoErrors();
    $stored = $path['stored']();

    $path['send'](['base_version' => $base] + $second)->assertSessionHasErrors(['base_version' => $message]);

    expect($path['stored']())->toBe($stored)->and($path['version']())->toBe($path['start'] + 1)->and(Activity::query()->count())->toBe(1);
})->with(['rekam medis', 'odontogram', 'periodontal', 'tindak lanjut'])->with([
    'tanpa versi (null)' => [null, VERSION_MISSING],
    'bukan angka' => ['tiga', VERSION_MISSING],
    'negatif' => [-1, VERSION_MISSING],
    'lebih besar' => [99, VERSION_CONFLICT],
]);

it('PK-40: kiriman tanpa kunci base_version sama sekali ditolak', function (string $kind) {
    $path = ($this->path)($kind);

    $path['send']($path['contents'][0])->assertSessionHasErrors(['base_version' => VERSION_MISSING]);

    expect($path['version']())->toBe($path['start']);
    $this->assertDatabaseCount('activity_log', 0);
})->with(['rekam medis', 'odontogram', 'periodontal', 'tindak lanjut']);

it('PK-40: isi sama dengan versi lama tetap ditolak; isi sama dengan versi cocok sukses tanpa naik versi dan tanpa audit', function (string $kind) {
    $path = ($this->path)($kind);
    $first = $path['contents'][0];
    $path['send']([...$first, 'base_version' => $path['start']])->assertSessionHasNoErrors();

    $path['send']([...$first, 'base_version' => $path['start']])->assertSessionHasErrors(['base_version' => VERSION_CONFLICT]);
    $path['send']([...$first, 'base_version' => $path['start'] + 1])->assertSessionHasNoErrors();

    expect($path['version']())->toBe($path['start'] + 1)->and(Activity::query()->count())->toBe(1);
})->with(['rekam medis', 'odontogram', 'periodontal', 'tindak lanjut']);

it('PK-40: orang yang sama menyimpan tiga kali memakai versi dari saved_version sebelumnya', function (string $kind) {
    $path = ($this->path)($kind);
    $base = $path['start'];

    foreach ($path['contents'] as $content) {
        $path['send']([...$content, 'base_version' => $base])->assertSessionHasNoErrors();
        $base = session(SessionKey::FLASH_DATA)['saved_version']['version'];
    }

    expect($base)->toBe($path['start'] + 3)->and($path['version']())->toBe($path['start'] + 3)->and(Activity::query()->count())->toBe(3);
})->with(['rekam medis', 'odontogram', 'periodontal', 'tindak lanjut']);

it('PK-40: saved_version memuat tepat jenis, kunjungan, gigi, tindak lanjut, dan versi, juga pada simpan tanpa perubahan', function (string $kind, string $key, ?int $tooth) {
    $path = ($this->path)($kind);
    $first = $path['contents'][0];
    $version = $path['start'] + 1;
    $flash = [
        'kind' => $key, 'visit_id' => $this->visit->id, 'tooth_number' => $tooth,
        'follow_up_id' => $key === 'follow_up' ? $this->followUp->id : null, 'version' => $version,
    ];

    $path['send']([...$first, 'base_version' => $path['start']])->assertInertiaFlash('saved_version', $flash);
    ($this->openPage)()->assertInertiaFlashMissing('saved_version');
    $path['send']([...$first, 'base_version' => $version])->assertInertiaFlash('saved_version', $flash);
})->with([
    ['rekam medis', 'medical_record', null],
    ['odontogram', 'odontogram', null],
    ['periodontal', 'periodontal', 16],
    ['tindak lanjut', 'follow_up', null],
]);

it('PK-40: gigi yang belum pernah diisi dan tetap kosong tidak menambah baris versi', function () {
    ($this->saveTooth)($this->owner, 16, ['sites' => [], 'base_version' => 0])->assertSessionHasNoErrors()
        ->assertInertiaFlash('saved_version', ['kind' => 'periodontal', 'visit_id' => $this->visit->id, 'tooth_number' => 16, 'follow_up_id' => null, 'version' => 0]);

    $this->assertDatabaseCount('periodontal_tooth_versions', 0);
    $this->assertDatabaseCount('activity_log', 0);
});

it('PK-40: dua orang menyimpan dua gigi periodontal berbeda dari versi nol, keduanya berhasil', function () {
    ($this->delegate)(['odontogram']);

    ($this->saveTooth)($this->owner, 16, ['sites' => ($this->sites)(4), 'base_version' => 0])->assertSessionHasNoErrors();
    ($this->saveTooth)($this->assistant, 17, ['sites' => ($this->sites)(5), 'base_version' => 0])->assertSessionHasNoErrors();

    expect(($this->depths)(16))->toBe([4])->and(($this->depths)(17))->toBe([5])
        ->and(($this->toothVersion)(16))->toBe(1)->and(($this->toothVersion)(17))->toBe(1);
});

it('PK-40: gigi yang dikosongkan menaikkan versinya sehingga layar lama tidak mengisinya lagi', function () {
    ($this->saveTooth)($this->owner, 16, ['sites' => ($this->sites)(4), 'base_version' => 0])->assertSessionHasNoErrors();
    ($this->saveTooth)($this->owner, 16, ['sites' => [], 'base_version' => 1])->assertSessionHasNoErrors();

    ($this->saveTooth)($this->owner, 16, ['sites' => ($this->sites)(4), 'base_version' => 1])
        ->assertSessionHasErrors(['base_version' => VERSION_CONFLICT]);

    expect(($this->depths)(16))->toBe([])->and(($this->toothVersion)(16))->toBe(2);
});

it('PK-40: permintaan perubahan teks yang disetujui menaikkan versi sehingga simpan dari layar lama ditolak', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['diagnosis' => 'Diagnosis awal', 'version' => 3]);
    $request = MedicalChangeRequest::factory()->create([
        'medical_record_id' => $record->id, 'requested_by_user_id' => $this->assistant->id,
        'before_values' => ['diagnosis' => 'Diagnosis awal'], 'proposed_values' => ['diagnosis' => 'Diagnosis usulan'],
    ]);
    $this->actingAs($this->owner)->post('/staff/change-requests/'.$request->id.'/approve')->assertSessionHasNoErrors();

    ($this->saveRecord)($this->owner, ['diagnosis' => 'Dari layar lama', 'base_version' => 3])
        ->assertSessionHasErrors(['base_version' => VERSION_CONFLICT]);

    expect($record->refresh()->diagnosis)->toBe('Diagnosis usulan')->and($record->version)->toBe(4);
});

it('PK-40: permintaan perubahan odontogram yang disetujui menaikkan versi odontogram sehingga simpan dari layar lama ditolak', function () {
    $record = MedicalRecord::factory()->for($this->visit)->create(['version' => 1]);
    $request = MedicalChangeRequest::factory()->create([
        'medical_record_id' => $record->id, 'requested_by_user_id' => $this->assistant->id,
        'before_values' => ['odontogram' => []], 'proposed_values' => ['odontogram' => [($this->entry)(16)]],
    ]);
    $this->actingAs($this->owner)->post('/staff/change-requests/'.$request->id.'/approve')->assertSessionHasNoErrors();

    ($this->saveOdontogram)($this->owner, ['entries' => [($this->entry)(26)], 'base_version' => 0])
        ->assertSessionHasErrors(['base_version' => VERSION_CONFLICT]);

    expect(($this->entryTeeth)())->toBe([16])->and(($this->odontogramVersion)())->toBe(1);
});

it('PK-40: kunjungan dengan isian sebelum ada versi mengirim versi nol dan bisa disimpan dengan versi nol', function () {
    OdontogramEntry::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 16, 'tooth_condition_id' => $this->caries->id]);
    PeriodontalMeasurement::factory()->create(['visit_id' => $this->visit->id, 'tooth_number' => 16]);

    $this->actingAs($this->owner)->get($this->page)->assertInertia(fn (Assert $page) => $page
        ->where('odontogram.version', 0)->where('odontogram_detail.periodontal.versions', [])->etc());
    ($this->saveOdontogram)($this->owner, ['entries' => [($this->entry)(26)], 'base_version' => 0])->assertSessionHasNoErrors();
    ($this->saveTooth)($this->owner, 16, ['sites' => ($this->sites)(5), 'base_version' => 0])->assertSessionHasNoErrors();

    expect(($this->odontogramVersion)())->toBe(1)->and(($this->toothVersion)(16))->toBe(1);
});

it('PK-40: menaikkan versi odontogram tidak mengubah kolom lain kunjungan dan hanya ada satu audit', function () {
    $before = (array) DB::table('visits')->where('id', $this->visit->id)->sole();
    $this->travel(1)->hours();

    ($this->saveOdontogram)($this->owner, ['entries' => [($this->entry)(16)], 'base_version' => 0])->assertSessionHasNoErrors();

    $after = (array) DB::table('visits')->where('id', $this->visit->id)->sole();
    expect(Arr::except($after, 'odontogram_version'))->toBe(Arr::except($before, 'odontogram_version'))
        ->and($after['odontogram_version'])->toBe(1)
        ->and(Activity::query()->sole()->description)->toBe('save_odontogram');
});

it('PK-40: tanpa hak (403) dan di luar lingkup (404) tetap sama walau versi tidak dikirim', function (string $method, string $path) {
    $url = str_replace(['{visit}', '{followUp}'], [(string) $this->visit->id, (string) $this->followUp->id], $path);
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();

    $this->actingAs($this->assistant)->json($method, $url)->assertForbidden();
    $this->actingAs($otherDoctor)->json($method, $url)->assertNotFound();
})->with([
    'rekam medis' => ['PATCH', '/staff/visits/{visit}/medical-record'],
    'odontogram' => ['PUT', '/staff/visits/{visit}/odontogram'],
    'periodontal' => ['PUT', '/staff/visits/{visit}/periodontal/16'],
    'tindak lanjut' => ['PATCH', '/staff/follow-ups/{followUp}'],
]);

it('PK-40: status tindak lanjut yang diubah mengirim saved_version, dan dari layar lama ditolak sebagai versi lama', function () {
    ($this->saveFollowUp)($this->owner, ['status' => 'completed', 'base_version' => 1])->assertSessionHasNoErrors()
        ->assertInertiaFlash('saved_version', [
            'kind' => 'follow_up', 'visit_id' => $this->visit->id, 'tooth_number' => null, 'follow_up_id' => $this->followUp->id, 'version' => 2,
        ]);
    ($this->openPage)();

    ($this->saveFollowUp)($this->owner, ['status' => 'cancelled', 'base_version' => 1])
        ->assertSessionHasErrors(['base_version' => VERSION_CONFLICT])->assertSessionDoesntHaveErrors('status')
        ->assertInertiaFlashMissing('saved_version');

    expect($this->followUp->refresh()->status)->toBe(FollowUpStatus::Completed)->and(Activity::query()->count())->toBe(1);
});

it('PK-40, D-188: tindak lanjut selesai menolak layar lama dengan galat versi dan versi cocok dengan galat status final', function () {
    ($this->saveFollowUp)($this->owner, ['status' => 'completed', 'base_version' => 1])->assertSessionHasNoErrors();

    ($this->saveFollowUp)($this->owner, ['note' => 'Dicoba', 'base_version' => 1])
        ->assertSessionHasErrors(['base_version' => VERSION_CONFLICT]);
    ($this->saveFollowUp)($this->owner, ['note' => 'Dicoba', 'base_version' => 2])
        ->assertSessionHasErrors(['status' => 'Tindak lanjut yang sudah selesai atau dibatalkan tidak dapat diubah.'])
        ->assertSessionDoesntHaveErrors('base_version');

    expect($this->followUp->refresh()->note)->toBe('Kontrol awal');
});

it('PK-40: tindak lanjut baru berversi satu, kiriman version diabaikan, dan tidak mengirim saved_version', function () {
    $this->actingAs($this->owner)->from($this->page)->post($this->page.'/follow-ups', ['note' => 'Baru', 'version' => 9, 'base_version' => 9])
        ->assertSessionHasNoErrors()->assertInertiaFlashMissing('saved_version');

    expect((int) DB::table('follow_ups')->where('note', 'Baru')->value('version'))->toBe(1);
});
