<?php

use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| D-330 (keputusan user 1 Des 2026): redirect sesudah "Batalkan undangan" dan "Cabut asisten"
|--------------------------------------------------------------------------
|
| Sesudah aksi berhasil server kembali ke `staff.assistants.index` dengan query daftar yang sedang dipakai (segmen `tab`, kata cari,
| halaman, urutan, dan jumlah baris tiap daftar) lewat daftar putih kunci; kunci lain dibuang, nilai tidak sah dibuang tanpa galat,
| tanpa query tetap `staff.assistants.index` polos. Bukan `back()`/Referer (risiko arahan ke alamat lain). Jalur 422 dan perilaku
| lain tidak berubah (dibuktikan test lama `AssistantInviteTest`, `RevokeAssignmentTest`).
|
*/

const REVOKE_REDIRECT_QUERY = [
    'q' => 'Cempaka', 'tab' => 'undangan',
    'assistants_page' => '3', 'assistants_per_page' => '25', 'assistants_sort' => 'name', 'assistants_direction' => 'asc',
    'invites_page' => '2', 'invites_per_page' => '20', 'invites_sort' => 'expires', 'invites_direction' => 'desc',
];

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 12:00:00', 'UTC'));
    $this->owner = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->owner->doctor()->sole();
    $this->branch = Branch::factory()->create();
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    User::factory()->assistantOf($this->doctor, $this->branch)->withCurrentConsent()->create();
    $this->assignment = DoctorAssistantAssignment::query()->sole();
    $this->invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
});

/** Alamat DELETE aksi (dengan query) untuk dua aksi yang diizinkan mengikuti query daftar. */
function revokeActionUrl(string $action, array $query = []): string
{
    $path = $action === 'invite'
        ? '/staff/assistant-invites/'.test()->invite->id
        : '/staff/assistant-assignments/'.test()->assignment->id;

    return $path.($query === [] ? '' : '?'.http_build_query($query));
}

/** @return array{path: string, query: array<string, mixed>} */
function redirectTarget(TestResponse $response): array
{
    $location = $response->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    return ['path' => (string) parse_url((string) $location, PHP_URL_PATH), 'query' => $query];
}

it('D-330: sesudah aksi berhasil, redirect ke staff.assistants.index membawa semua kunci daftar putih', function (string $action) {
    $response = $this->actingAs($this->owner)->delete(revokeActionUrl($action, REVOKE_REDIRECT_QUERY))->assertRedirect()->assertSessionHasNoErrors();

    $target = redirectTarget($response);
    expect($target['path'])->toBe(route('staff.assistants.index', absolute: false))
        ->and($target['query'])->toEqualCanonicalizing(REVOKE_REDIRECT_QUERY);
})->with(['invite', 'assignment']);

it('D-330: kunci di luar daftar putih dibuang (tujuan lain, halaman bersama, kunci asing); kunci sah tetap', function (string $action) {
    $response = $this->actingAs($this->owner)->delete(revokeActionUrl($action, [
        'tab' => 'undangan', 'redirect' => 'https://evil.test/', 'url' => '//evil.test', 'page' => '2', 'per_page' => '20',
        'sort' => 'name', 'status' => 'active', 'foo' => 'bar', 'invites_page' => '2',
    ]))->assertRedirect();

    $target = redirectTarget($response);
    expect($target['path'])->toBe(route('staff.assistants.index', absolute: false))
        ->and($target['query'])->toEqualCanonicalizing(['tab' => 'undangan', 'invites_page' => '2'])
        ->and((string) $response->headers->get('Location'))->not->toContain('evil');
})->with(['invite', 'assignment']);

it('D-330: tanpa query, redirect tetap staff.assistants.index polos', function (string $action) {
    $this->actingAs($this->owner)->delete(revokeActionUrl($action))->assertRedirect(route('staff.assistants.index'))->assertSessionHasNoErrors();
})->with(['invite', 'assignment']);

it('D-330: nilai tidak sah dibuang tanpa galat 500 dan redirect tetap bisa dibuka index', function (string $action) {
    $response = $this->actingAs($this->owner)->delete(revokeActionUrl($action, [
        'tab' => 'lain', 'assistants_page' => 'abc', 'invites_page' => '0', 'assistants_per_page' => 'banyak', 'invites_per_page' => '1.5',
        'assistants_sort' => 'password', 'invites_direction' => 'sideways', 'q' => 'Budi',
    ]))->assertRedirect()->assertSessionHasNoErrors();
    // Nilai bukan teks (array) juga dibuang, bukan galat.
    $arrays = $this->actingAs($this->owner)->delete(revokeActionUrl($action === 'invite' ? 'assignment' : 'invite', ['q' => ['a'], 'tab' => ['undangan'], 'invites_page' => ['1']]))
        ->assertRedirect();

    expect(redirectTarget($response)['query'])->toBe(['q' => 'Budi'])
        ->and(redirectTarget($arrays)['query'])->toBe([]);
    $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/assistants/index'));
})->with(['invite', 'assignment']);

it('D-330: nilai sah dari daftar putih tetap dipakai index (halaman, cari, segmen tidak mengubah izin atau hasil)', function () {
    $response = $this->actingAs($this->owner)->delete(revokeActionUrl('invite', ['q' => 'x', 'invites_per_page' => '20']))->assertRedirect();

    $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('staff/assistants/index')
        ->where('filters.q', 'x')->where('invites.meta.per_page', 20));
});
