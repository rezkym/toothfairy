<?php

use App\Enums\AssignmentStatus;
use App\Enums\ChangeRequestStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\MedicalChangeRequest;
use App\Models\MedicalRecord;
use App\Models\Treatment;
use App\Models\User;
use App\Models\Visit;
use App\Support\ListPagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now('UTC')->startOfSecond());
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->create(['doctor_id' => $this->owner->doctor()->sole()->id]);
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->visit->doctor_id, 'branch_id' => $this->visit->branch_id]);
    $this->assistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create();
    $this->record = MedicalRecord::factory()->for($this->visit)->create();
    $this->makeRequest = fn (array $extra = []) => MedicalChangeRequest::factory()->create([
        'medical_record_id' => $this->record->id, 'requested_by_user_id' => $this->assistant->id,
        'before_values' => ['internal_note' => 'Internal lama privat', 'diagnosis' => 'Diagnosis lama privat'],
        'proposed_values' => ['internal_note' => null, 'diagnosis' => 'Diagnosis baru privat'], ...$extra,
    ]);
});

it('MED-04/05, D-176, D-286: daftar kosong dokter dan asisten dengan default Menunggu serta route bernama', function () {
    expect(route('staff.change-requests.index', absolute: false))->toBe('/staff/change-requests');
    foreach ([$this->owner, $this->assistant] as $actor) {
        $this->actingAs($actor)->get('/staff/change-requests')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('staff/change-requests/index', false)->where('filters', ['status' => 'pending', 'q' => null])
            ->has('changeRequests.data', 0)->where('changeRequests.meta.per_page', ListPagination::PER_PAGE));
    }
    $this->assertDatabaseCount('activity_log', 0);
});

it('MED-05, DL-32, D-176: whitelist klinis hanya untuk dokter kunjungan atau asisten pengaju dengan label enum dan hak review', function () {
    $item = ($this->makeRequest)();
    MedicalChangeRequest::factory()->create();
    $expected = [
        'id' => $item->id, 'visit_id' => $this->visit->id, 'patient_name' => $this->visit->patient->name,
        'medical_record_number' => $this->visit->patient->medical_record_number,
        'doctor_name' => $this->visit->doctor->display_name, 'branch_name' => $this->visit->branch->name,
        'branch_timezone' => $this->visit->branch->timezone, 'requested_by_name' => $this->assistant->name,
        'created_at' => $item->created_at->toISOString(), 'status' => 'pending', 'status_label' => 'Menunggu',
        'reason' => 'Alasan perubahan fiktif', 'review_note' => null, 'reviewed_at' => null,
        'fields' => [['value' => 'diagnosis', 'label' => 'Diagnosis'], ['value' => 'internal_note', 'label' => 'Catatan internal']],
        'before_values' => ['diagnosis' => 'Diagnosis lama privat', 'internal_note' => 'Internal lama privat'],
        'proposed_values' => ['diagnosis' => 'Diagnosis baru privat', 'internal_note' => null],
        'odontogram' => null,
        'treatment_choices' => null,
        'can' => ['approve' => true, 'reject' => true],
    ];
    foreach ([$this->owner, $this->assistant] as $actor) {
        $expected['can'] = ['approve' => $actor === $this->owner, 'reject' => $actor === $this->owner];
        $this->actingAs($actor)->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->where('changeRequests.data', [$expected]));
    }
    $otherDoctor = User::factory()->doctor()->withCurrentConsent()->create();
    $otherAssistant = User::factory()->assistantOf($this->visit->doctor, $this->visit->branch)->withCurrentConsent()->create();
    foreach ([$otherDoctor, $otherAssistant] as $actor) {
        $this->actingAs($actor)->get('/staff/change-requests')->assertOk()->assertDontSee('Internal lama privat')
            ->assertDontSee('Diagnosis baru privat')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
    }
    $this->assertDatabaseCount('activity_log', 0);
});

it('D-176, D-286: tab Selesai berisi seluruh terminal, terbaru dahulu dengan tie id, paginasi 10 per halaman mempertahankan status', function () {
    ($this->makeRequest)();
    $items = [];
    foreach (range(1, ListPagination::PER_PAGE + 3) as $index) {
        $status = [ChangeRequestStatus::Approved, ChangeRequestStatus::Rejected, ChangeRequestStatus::Conflict][($index - 1) % 3];
        $items[] = ($this->makeRequest)(['status' => $status, 'review_note' => $status === ChangeRequestStatus::Rejected ? 'Alasan penolakan privat' : null, 'reviewed_at' => now()]);
    }
    $this->actingAs($this->owner)->get('/staff/change-requests?status=completed')->assertInertia(fn (Assert $page) => $page
        ->where('filters.status', 'completed')->has('changeRequests.data', ListPagination::PER_PAGE)->where('changeRequests.meta.total', ListPagination::PER_PAGE + 3)
        ->where('changeRequests.data.0.id', $items[ListPagination::PER_PAGE + 2]->id)->where('changeRequests.data.0.status_label', 'Disetujui')
        ->where('changeRequests.data.0.can', ['approve' => false, 'reject' => false])
        ->where('changeRequests.links.next', fn ($url) => str_contains($url, 'status=completed') && str_contains($url, 'page=2')));
    // Halaman 2 memuat tiga terminal tertua: items[2] (Konflik), items[1] (Ditolak, dengan catatan), items[0] (Disetujui).
    $this->get('/staff/change-requests?status=completed&page=2')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 3)
        ->where('changeRequests.data.0.id', $items[2]->id)
        ->where('changeRequests.data.1.id', $items[1]->id)->where('changeRequests.data.1.review_note', 'Alasan penolakan privat'));
    $this->actingAs($this->assistant)->get('/staff/change-requests?status=completed')->assertInertia(fn (Assert $page) => $page->where('changeRequests.meta.total', ListPagination::PER_PAGE + 3));
    foreach (['invalid', 'approved', '', ['pending']] as $status) {
        $this->getJson('/staff/change-requests?'.http_build_query(['status' => $status]))->assertUnprocessable()->assertJsonValidationErrors('status');
    }
});

it('D-167/176: asisten kehilangan scope klinis sesudah pencabutan atau praktik nonaktif tetapi dokter tetap membaca histori', function () {
    ($this->makeRequest)();
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $this->assistant->id, 'status' => AssignmentStatus::Active]);
    $assignment = DoctorAssistantAssignment::query()->where('assistant_user_id', $this->assistant->id)->where('doctor_id', $this->visit->doctor_id)->sole();
    $assignment->update(['status' => AssignmentStatus::Revoked]);
    $this->actingAs($this->assistant)->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
    $assignment->update(['status' => AssignmentStatus::Active]);
    // D-511, D-582: dokter nonaktif menutup praktiknya, jadi daftar asisten kosong; dokter pemilik tetap membaca histori; aktif lagi membuka kembali.
    $this->visit->doctor->update(['is_active' => false]);
    $this->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
    $this->actingAs($this->owner)->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 1));
    $this->visit->doctor->update(['is_active' => true]);
    $this->actingAs($this->assistant)->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 1));
    DoctorBranch::query()->where('doctor_id', $this->visit->doctor_id)->update(['is_active' => false]);
    $this->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
    DoctorBranch::query()->where('doctor_id', $this->visit->doctor_id)->update(['is_active' => true]);
    $this->visit->branch->update(['is_active' => false]);
    $this->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 0));
    $this->actingAs($this->owner)->get('/staff/change-requests')->assertInertia(fn (Assert $page) => $page->has('changeRequests.data', 1));
});

it('D-176: role dan permission wajib tanpa bypass superadmin, gerbang tamu tetap', function () {
    $this->get('/staff/change-requests')->assertRedirect('/login');
    foreach (['patient', 'admin'] as $role) {
        $actor = User::factory()->withCurrentConsent()->create()->assignRole($role);
        $actor->givePermissionTo(['medical-records.view', 'medical-records.edit', 'medical-records.request-change']);
        $this->actingAs($actor)->get('/staff/change-requests')->assertForbidden();
    }
    // Superadmin membaca daftar ini hanya selama role-nya memegang medical-records.view.
    $superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->actingAs($superadmin)->get('/staff/change-requests')->assertOk();
    Role::findByName('superadmin')->revokePermissionTo('medical-records.view');
    $this->actingAs($superadmin->fresh())->get('/staff/change-requests')->assertForbidden();
    $actor = User::factory()->withCurrentConsent()->create()->assignRole('doctor');
    $this->actingAs($actor)->get('/staff/change-requests')->assertForbidden();
    foreach ([['doctor', $this->owner, 'medical-records.edit'], ['doctor', $this->owner, 'medical-records.view'],
        ['assistant', $this->assistant, 'medical-records.request-change'], ['assistant', $this->assistant, 'medical-records.view']] as [$role, $actor, $permission]) {
        Role::findByName($role)->revokePermissionTo($permission);
        $this->actingAs($actor)->get('/staff/change-requests')->assertForbidden();
        Role::findByName($role)->givePermissionTo($permission);
    }
});

it('D-176: shared count pending milik dokter sebelum filter dan pagination, partial lain tidak menjalankan query', function () {
    ($this->makeRequest)();
    ($this->makeRequest)(['status' => ChangeRequestStatus::Conflict]);
    MedicalChangeRequest::factory()->create();
    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('pendingMedicalChangeRequestsCount', 0));
    $this->actingAs($this->owner)->get('/staff/change-requests?status=completed')->assertInertia(fn (Assert $page) => $page->where('pendingMedicalChangeRequestsCount', 1));
    $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingMedicalChangeRequestsCount', 1));
    foreach ([$this->assistant, User::factory()->withCurrentConsent()->create()->assignRole('superadmin')] as $actor) {
        $this->actingAs($actor)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingMedicalChangeRequestsCount', 0));
    }
    $this->actingAs($this->owner);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $this->get('/settings/profile', ['X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/settings/profile')),
            'X-Inertia-Partial-Component' => 'settings/profile', 'X-Inertia-Partial-Data' => 'clinicTimezone'])
            ->assertOk()->assertJsonMissingPath('props.pendingMedicalChangeRequestsCount');
        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, '`medical_change_requests`')))->toBeEmpty();
    } finally {
        DB::disableQueryLog();
    }
    Role::findByName('doctor')->revokePermissionTo('medical-records.edit');
    $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('pendingMedicalChangeRequestsCount', 0));
});

it('D-176: jumlah query daftar tidak bertambah sesuai jumlah item untuk kedua audiens', function (string $audience) {
    $actor = $audience === 'doctor' ? $this->owner : $this->assistant;
    $count = function () use ($actor): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->actingAs($actor)->get('/staff/change-requests')->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    };
    ($this->makeRequest)();
    $count();
    $one = $count();
    foreach (range(1, 4) as $index) {
        ($this->makeRequest)();
    }
    expect($count())->toBe($one);
})->with(['doctor', 'assistant']);

it('D-1028: usulan tindakan tampil sebagai satu bagian Tindakan dengan nama salinan sebelum dan sesudah', function (bool $withText, bool $withChoices) {
    $filling = Treatment::factory()->create(['name' => 'Tambal gigi']);
    $scaling = Treatment::factory()->create(['name' => 'Scaling']);
    $choice = fn (Treatment $treatment): array => ['treatment_id' => $treatment->id, 'treatment_name' => $treatment->name];
    ($this->makeRequest)([
        'before_values' => [...($withText ? ['treatment' => 'gigi 16'] : []), ...($withChoices ? ['treatment_choices' => [$choice($filling)]] : [])],
        'proposed_values' => [...($withText ? ['treatment' => 'gigi 16, komposit'] : []), ...($withChoices ? ['treatment_choices' => [$choice($filling), $choice($scaling)]] : [])],
    ]);
    $scaling->update(['name' => 'Scaling gigi']);

    $item = $this->actingAs($this->owner)->get('/staff/change-requests')->assertOk()->inertiaProps('changeRequests.data.0');

    expect($item['fields'])->toBe([['value' => 'treatment', 'label' => 'Tindakan']])
        ->and($item['before_values'])->toBe($withText ? ['treatment' => 'gigi 16'] : [])
        ->and($item['proposed_values'])->toBe($withText ? ['treatment' => 'gigi 16, komposit'] : [])
        ->and($item['treatment_choices'])->toBe($withChoices ? ['before' => ['Tambal gigi'], 'after' => ['Tambal gigi', 'Scaling']] : null);
})->with([
    'catatan saja' => [true, false],
    'pilihan saja' => [false, true],
    'keduanya' => [true, true],
]);

it('D-1028: jumlah query daftar tidak bertambah per permintaan yang memuat usulan pilihan', function () {
    $choices = [['treatment_id' => Treatment::factory()->create(['name' => 'Scaling'])->id, 'treatment_name' => 'Scaling']];
    $makeChoiceRequest = fn () => ($this->makeRequest)(['before_values' => ['treatment_choices' => []], 'proposed_values' => ['treatment_choices' => $choices]]);
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->actingAs($this->owner)->get('/staff/change-requests')->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    };
    $makeChoiceRequest();
    $count();
    $one = $count();
    foreach (range(1, 4) as $index) {
        $makeChoiceRequest();
    }
    expect($count())->toBe($one);
});
