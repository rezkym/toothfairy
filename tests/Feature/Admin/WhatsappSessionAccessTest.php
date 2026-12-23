<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

/*
| Harapan dari domains/12-whatsapp-service/spec.md §2 (tabel hak per nomor), backend.md §4 B, domains/02-access-organization/spec.md §4.2–§4.3,
| 04-security-privacy.md §Otorisasi berlapis dan keputusan D-444, D-481, D-583, D-880: Superadmin semua nomor, Admin cabang hanya cabangnya,
| nomor utama bagi Admin cabang 403, cabang lain atau yang tidak ada 404, peran lain 403; semua penolakan tanpa menghubungi layanan.
*/

const WSA_URL = 'http://whatsapp.test:3001';
const WSA_MAIN_ROUTES = [
    'GET main/qr' => ['GET', 'admin.whatsapp.main.qr'],
    'POST main/reset' => ['POST', 'admin.whatsapp.main.reset'],
    'DELETE main' => ['DELETE', 'admin.whatsapp.main.destroy'],
];
const WSA_BRANCH_ROUTES = [
    'GET branches/{b}/qr' => ['GET', 'admin.whatsapp.branches.qr'],
    'POST branches/{b}/connect' => ['POST', 'admin.whatsapp.branches.connect'],
    'POST branches/{b}/reset' => ['POST', 'admin.whatsapp.branches.reset'],
    'DELETE branches/{b}' => ['DELETE', 'admin.whatsapp.branches.destroy'],
];

dataset('wsa-main-routes', WSA_MAIN_ROUTES);
dataset('wsa-branch-routes', WSA_BRANCH_ROUTES);
dataset('wsa-all-routes', [...WSA_MAIN_ROUTES, ...WSA_BRANCH_ROUTES]);

beforeEach(function () {
    config(['services.whatsapp.url' => WSA_URL, 'services.whatsapp.secret' => 'f3a1c9d07b5e42a688d0e1f4a9c27b36510de8a47c93b2f6e0d18a5c4b7f9e21']);
    $this->travelTo(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->padang = Branch::factory()->create(['name' => 'Cabang Padang']);
    $this->bukittinggi = Branch::factory()->create(['name' => 'Cabang Bukittinggi']);
    $this->superadmin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->adminPadang = User::factory()->withCurrentConsent()->adminOf($this->padang)->create();
});

/** Layanan palsu yang menjawab semua rute sesi dengan jawaban sah (nomor utama tersambung, cabang Padang perlu scan QR, cabang Bukittinggi tersambung). */
function wsaFakeService(Branch $padang, Branch $bukittinggi): void
{
    Http::fake(function (Request $request) use ($padang, $bukittinggi) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $key = rawurldecode(explode('/', $path)[3] ?? '');

        return match (true) {
            $path === '/internal/sessions' => whatsappSessionsResponse([
                ['key' => 'main', 'connection' => 'connected', 'account' => null, 'last_connected_at' => null],
                ['key' => "branch:{$padang->id}", 'connection' => 'needs_pairing', 'account' => null, 'last_connected_at' => null],
                ['key' => "branch:{$bukittinggi->id}", 'connection' => 'connected', 'account' => null, 'last_connected_at' => null],
            ]),
            str_ends_with($path, '/pairing-qr') => Http::response(['qr' => null]),
            str_ends_with($path, '/reset') => Http::response(['key' => $key, 'connection' => 'needs_pairing', 'device_unlinked' => true]),
            default => Http::response(['key' => $key, 'device_unlinked' => true]),
        };
    });
}

/** @return array<string, mixed> */
function wsaParameters(?Branch $branch): array
{
    return $branch === null ? [] : ['branch' => $branch->id];
}

function wsaCall(mixed $test, User $user, string $method, string $routeName, ?Branch $branch = null): TestResponse
{
    return $test->actingAs($user)->call($method, route($routeName, wsaParameters($branch)));
}

function wsaAssertDeniedUntouched(): void
{
    Http::assertNothingSent();
    expect(DB::table('activity_log')->count())->toBe(0);
}

it('D-880: Superadmin pemegang whatsapp.manage boleh semua rute nomor utama dan cabang mana pun', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    $branch = str_contains($routeName, 'branches') ? $this->bukittinggi : null;

    expect(wsaCall($this, $this->superadmin, $method, $routeName, $branch)->status())->toBeIn([200, 302]);
})->with('wsa-all-routes');

it('D-880: Admin cabang boleh halaman dan semua rute cabangnya', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);

    $this->actingAs($this->adminPadang)->get('/admin/whatsapp')->assertOk();
    expect(wsaCall($this, $this->adminPadang, $method, $routeName, $this->padang)->status())->toBeIn([200, 302]);
})->with('wsa-branch-routes');

it('D-880, D-444: Admin cabang pada nomor utama mendapat 403 dan layanan tidak dihubungi', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);

    wsaCall($this, $this->adminPadang, $method, $routeName)->assertForbidden();
    wsaAssertDeniedUntouched();
})->with('wsa-main-routes');

it('D-880, D-444: Admin cabang pada cabang lain mendapat 404 dan layanan tidak dihubungi', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);

    wsaCall($this, $this->adminPadang, $method, $routeName, $this->bukittinggi)->assertNotFound();
    wsaAssertDeniedUntouched();
})->with('wsa-branch-routes');

it('D-880, D-444: Admin cabang pada cabang yang tidak ada mendapat 404 dan layanan tidak dihubungi', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);

    $this->actingAs($this->adminPadang)->call($method, route($routeName, ['branch' => Branch::query()->max('id') + 1]))->assertNotFound();
    wsaAssertDeniedUntouched();
})->with('wsa-branch-routes');

it('D-880, D-244: Admin tanpa cabang mendapat 403 di halaman dan semua rute, layanan tidak dihubungi', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('admin');
    $branch = str_contains($routeName, 'branches') ? $this->padang : null;

    $this->actingAs($admin)->get('/admin/whatsapp')->assertForbidden();
    wsaCall($this, $admin, $method, $routeName, $branch)->assertForbidden();
    wsaAssertDeniedUntouched();
})->with('wsa-all-routes');

it('D-880: dokter, asisten, dan pasien mendapat 403 di halaman dan semua rute, layanan tidak dihubungi', function (string $role, string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    $user = User::factory()->withCurrentConsent()->create()->assignRole($role);
    if ($role === 'assistant') {
        DoctorAssistantAssignment::factory()->create(['assistant_user_id' => $user->id, 'status' => AssignmentStatus::Active, 'configured_at' => now()]);
    }
    $branch = str_contains($routeName, 'branches') ? $this->padang : null;

    $this->actingAs($user)->get('/admin/whatsapp')->assertForbidden();
    wsaCall($this, $user, $method, $routeName, $branch)->assertForbidden();
    wsaAssertDeniedUntouched();
})->with(['doctor', 'assistant', 'patient'])->with('wsa-all-routes');

it('D-439, D-577, D-880: pemegang izin whatsapp.manage tanpa role Superadmin mendapat 403', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    $holder = User::factory()->withCurrentConsent()->create()->givePermissionTo('whatsapp.manage');
    $branch = str_contains($routeName, 'branches') ? $this->padang : null;

    $this->actingAs($holder)->get('/admin/whatsapp')->assertForbidden();
    wsaCall($this, $holder, $method, $routeName, $branch)->assertForbidden();
    wsaAssertDeniedUntouched();
})->with('wsa-all-routes');

it('D-439, D-578, D-880: Superadmin yang izinnya dicabut tidak mendapat bypass role', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    Role::findByName('superadmin')->revokePermissionTo('whatsapp.manage');
    $branch = str_contains($routeName, 'branches') ? $this->padang : null;

    $this->actingAs($this->superadmin)->get('/admin/whatsapp')->assertForbidden();
    wsaCall($this, $this->superadmin, $method, $routeName, $branch)->assertForbidden();
    wsaAssertDeniedUntouched();
})->with('wsa-all-routes');

it('D-880: Superadmin yang juga Admin cabang tetap boleh semua nomor dan cabang lain', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    $both = User::factory()->withCurrentConsent()->adminOf($this->padang)->create()->assignRole('superadmin');
    $branch = str_contains($routeName, 'branches') ? $this->bukittinggi : null;

    expect(wsaCall($this, $both, $method, $routeName, $branch)->status())->toBeIn([200, 302]);
})->with('wsa-all-routes');

it('AUTH-07: tamu diarahkan ke login pada semua rute, layanan tidak dihubungi', function (string $method, string $routeName) {
    wsaFakeService($this->padang, $this->bukittinggi);
    $branch = str_contains($routeName, 'branches') ? $this->padang : null;

    $this->call($method, route($routeName, wsaParameters($branch)))->assertRedirect(route('login'));
    wsaAssertDeniedUntouched();
})->with('wsa-all-routes');
