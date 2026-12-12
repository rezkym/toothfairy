<?php

use App\Enums\DelegationRequestStatus;
use App\Enums\DelegationStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorBranch;
use App\Models\MedicalEditDelegation;
use App\Models\MedicalEditDelegationRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

// Harapan: D-333 (prop `attention` per audiens, tidak ikut hasil cari; cari per daftar dengan kunci sendiri; `q` lama diabaikan).

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->doctor->update(['display_name' => 'drg. Pemilik Uji']); // nama tetap: nama dokter dicocokkan pencarian asisten, nama Faker acak bisa memuat kata cari [D-548]
    $this->branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->assistant = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Satu']);
    $this->delegation = fn (array $attributes = [], ?User $assistant = null, ?Doctor $doctor = null) => MedicalEditDelegation::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'assistant_user_id' => ($assistant ?? $this->assistant)->id, 'branch_id' => $this->branch->id, ...$attributes,
    ]);
    $this->request = fn (array $attributes = [], ?User $assistant = null, ?Doctor $doctor = null) => MedicalEditDelegationRequest::factory()->create([
        'doctor_id' => ($doctor ?? $this->doctor)->id, 'assistant_user_id' => ($assistant ?? $this->assistant)->id, 'branch_id' => $this->branch->id, ...$attributes,
    ]);
    $this->otherDoctor = User::factory()->doctor()->withCurrentConsent()->create()->doctor()->sole();
    $this->otherAssistant = User::factory()->assistantOf($this->otherDoctor, $this->branch)->withCurrentConsent()->create(['name' => 'Asisten Lain']);
    $this->seedEndingSoon = function (): void {
        // Masuk: tepat 24 jam, dan 1 detik ke depan. Tidak masuk: 24 jam + 1 menit, sudah kedaluwarsa, dicabut.
        ($this->delegation)(['valid_until' => now()->addHours(24)]);
        ($this->delegation)(['valid_until' => now()->addSecond()]);
        ($this->delegation)(['valid_until' => now()->addHours(24)->addMinute()]);
        ($this->delegation)(['valid_until' => now()->subMinute()]);
        ($this->delegation)(['valid_until' => now()->addHours(2), 'status' => DelegationStatus::Revoked, 'revoked_at' => now()]);
        // Milik dokter/asisten lain: tidak masuk hitungan siapa pun di atas.
        ($this->delegation)(['valid_until' => now()->addHours(2)], $this->otherAssistant, $this->otherDoctor);
    };
    $this->seedRequests = function (): void {
        ($this->request)();
        ($this->request)();
        ($this->request)(['status' => DelegationRequestStatus::Approved]);
        ($this->request)(['status' => DelegationRequestStatus::Rejected]);
        ($this->request)([], $this->otherAssistant, $this->otherDoctor);
    };
});

it('D-333: dokter — attention.delegations menghitung delegasi Aktif yang berakhir dalam 24 jam ke depan', function () {
    ($this->seedEndingSoon)();

    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('attention.delegations', 2)->where('attention.requests', 0));
});

it('D-333: dokter — attention.requests menghitung permintaan Menunggu dan sama dengan angka menu', function () {
    ($this->seedRequests)();

    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('attention.requests', 2)->where('pendingDelegationRequestsCount', 2)->where('attention.delegations', 0));
});

it('D-333: asisten — attention.delegations hanya delegasi miliknya, attention.requests hanya permintaannya yang Menunggu', function () {
    ($this->seedEndingSoon)();
    ($this->seedRequests)();

    $this->actingAs($this->assistant)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('attention.delegations', 2)->where('attention.requests', 2));
    $this->actingAs($this->otherAssistant)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('attention.delegations', 1)->where('attention.requests', 1));
});

it('D-333: attention nol bila tidak ada yang perlu perhatian (kunci selalu hadir)', function () {
    $this->actingAs($this->owner)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('attention', ['delegations' => 0, 'requests' => 0]));
    $this->actingAs($this->assistant)->get('/staff/delegations')->assertInertia(fn (Assert $page) => $page
        ->where('attention', ['delegations' => 0, 'requests' => 0]));
});

it('D-333: attention tidak dipengaruhi hasil cari (dokter dan asisten)', function () {
    ($this->seedEndingSoon)();
    ($this->seedRequests)();
    $query = http_build_query(['delegations_q' => 'tidak-ada-yang-cocok', 'requests_q' => 'tidak-ada-yang-cocok', 'my_delegations_q' => 'tidak-ada-yang-cocok', 'my_requests_q' => 'tidak-ada-yang-cocok']);

    $this->actingAs($this->owner)->get('/staff/delegations?'.$query)->assertInertia(fn (Assert $page) => $page
        ->has('delegations.data', 0)->has('requests.data', 0)->where('attention.delegations', 2)->where('attention.requests', 2));
    $this->actingAs($this->assistant)->get('/staff/delegations?'.$query)->assertInertia(fn (Assert $page) => $page
        ->has('myDelegations.data', 0)->has('myRequests.data', 0)->where('attention.delegations', 2)->where('attention.requests', 2));
});

it('D-333: dokter — cari Delegasi tidak mengubah Permintaan dan sebaliknya', function () {
    $budi = User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create(['name' => 'Budi Santoso']);
    ($this->delegation)([], $this->assistant);
    $budiDelegation = ($this->delegation)([], $budi);
    ($this->request)([], $this->assistant);
    $budiRequest = ($this->request)([], $budi);

    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query(['delegations_q' => 'Budi']))->assertInertia(fn (Assert $page) => $page
        ->where('delegations.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$budiDelegation->id])
        ->has('requests.data', 2)
        ->where('filters.delegations_q', 'Budi')->where('filters.requests_q', null));
    $this->get('/staff/delegations?'.http_build_query(['requests_q' => 'Budi']))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$budiRequest->id])
        ->has('delegations.data', 2)
        ->where('filters.requests_q', 'Budi')->where('filters.delegations_q', null));
});

it('D-333: asisten — cari Delegasi tidak mengubah Permintaan dan sebaliknya', function () {
    $otherBranch = Branch::factory()->create(['name' => 'Cabang Barat']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $otherBranch->id]);
    ($this->delegation)();
    $west = MedicalEditDelegation::factory()->create(['doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $otherBranch->id]);
    ($this->request)();
    $westRequest = MedicalEditDelegationRequest::factory()->create(['doctor_id' => $this->doctor->id, 'assistant_user_id' => $this->assistant->id, 'branch_id' => $otherBranch->id]);

    $this->actingAs($this->assistant)->get('/staff/delegations?'.http_build_query(['my_delegations_q' => 'Barat']))->assertInertia(fn (Assert $page) => $page
        ->where('myDelegations.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$west->id])
        ->has('myRequests.data', 2)
        ->where('filters.my_delegations_q', 'Barat')->where('filters.my_requests_q', null));
    $this->get('/staff/delegations?'.http_build_query(['my_requests_q' => 'Barat']))->assertInertia(fn (Assert $page) => $page
        ->where('myRequests.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$westRequest->id])
        ->has('myDelegations.data', 2)
        ->where('filters.my_requests_q', 'Barat')->where('filters.my_delegations_q', null));
});

it('D-333: q lama diabaikan — tidak menyaring daftar mana pun dan tidak divalidasi; filters tanpa kunci q', function () {
    ($this->delegation)();
    ($this->request)();

    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query(['q' => 'tidak-ada']))->assertSessionHasNoErrors()->assertInertia(fn (Assert $page) => $page
        ->has('delegations.data', 1)->has('requests.data', 1)->missing('filters.q'));
    $this->get('/staff/delegations?'.http_build_query(['q' => str_repeat('a', 101)]))->assertSessionHasNoErrors();
    $this->actingAs($this->assistant)->get('/staff/delegations?'.http_build_query(['q' => 'tidak-ada']))->assertInertia(fn (Assert $page) => $page
        ->has('myDelegations.data', 1)->has('myRequests.data', 1));
});

it('D-333: keempat kunci cari lebih dari 100 karakter ditolak validasi, kosong berarti daftar penuh', function (string $key) {
    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query([$key => str_repeat('a', 101)]))->assertSessionHasErrors($key);
    $this->get('/staff/delegations?'.http_build_query([$key => '']))->assertSessionHasNoErrors();
})->with(['delegations_q', 'requests_q', 'my_delegations_q', 'my_requests_q']);

it('D-333: tautan paginasi tiap daftar membawa kata cari kedua daftar dan kunci tab', function () {
    foreach (range(1, 11) as $unused) {
        ($this->delegation)();
        ($this->request)();
    }
    $query = ['delegations_q' => 'Asisten', 'requests_q' => 'Satu', 'tab' => 'permintaan'];

    $this->actingAs($this->owner)->get('/staff/delegations?'.http_build_query($query))->assertInertia(fn (Assert $page) => $page
        ->where('delegations.links.next', fn (string $url) => collect(['delegations_page=2', 'delegations_q=Asisten', 'requests_q=Satu', 'tab=permintaan'])->every(fn (string $part) => str_contains($url, $part)))
        ->where('requests.links.next', fn (string $url) => collect(['requests_page=2', 'delegations_q=Asisten', 'requests_q=Satu', 'tab=permintaan'])->every(fn (string $part) => str_contains($url, $part))));
});
