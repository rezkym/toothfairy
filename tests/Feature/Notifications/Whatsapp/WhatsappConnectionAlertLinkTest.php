<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Branch;
use App\Models\User;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Panel lonceng sambungan, domains/09-notifications/spec.md §4.9, D-921.
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2026-12-21 03:02:00', 'UTC'));
    $this->branch = Branch::factory()->create(['name' => 'Cabang Padang', 'timezone' => 'Asia/Jakarta']);
    $this->admin = User::factory()->withCurrentConsent()->adminOf($this->branch)->create();
    $this->super = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    $this->headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/settings/profile')), 'X-Inertia-Partial-Component' => 'settings/profile', 'X-Inertia-Partial-Data' => 'notifications'];
    config(['services.whatsapp.url' => 'http://whatsapp.test:3001', 'services.whatsapp.secret' => str_repeat('ab', 32)]);
    Http::preventStrayRequests();
    Http::fake(['http://whatsapp.test:3001/internal/sessions' => whatsappSessionsResponse([['key' => 'branch:'.$this->branch->id, 'connection' => 'connected', 'account' => null, 'last_connected_at' => null]])]);
    foreach ([$this->super, $this->admin] as $user) {
        $user->notify(new WhatsappConnectionProblem($this->branch, Carbon::now()->toImmutable()));
        $user->notify(new WhatsappConnectionRestored($this->branch));
    }
});

it('D-921: menampilkan enam field dan dua tautan untuk Superadmin', function () {
    $rows = $this->actingAs($this->super)->get(route('profile.edit'), $this->headers)->assertOk()->json('props.notifications');
    expect($rows)->toHaveCount(2);
    foreach ($rows as $row) {
        expect(array_keys($row))->toEqualCanonicalizing(['id', 'patient_name', 'message', 'created_at', 'read_at', 'url']);
        expect($row['patient_name'])->toBeNull()->and($row['url'])->toBe('/admin/whatsapp');
    }
    expect(array_column($rows, 'message'))->toEqualCanonicalizing(['WhatsApp Cabang Padang terputus sejak 10.02 WIB. Pemberitahuan cabang tidak terkirim. Buka halaman WhatsApp.', 'WhatsApp Cabang Padang tersambung kembali.']);
});

it('D-921: menautkan halaman untuk Admin Padang', function () {
    $this->actingAs($this->admin)->get(route('profile.edit'), $this->headers)->assertJsonPath('props.notifications.0.url', '/admin/whatsapp')->assertJsonPath('props.notifications.1.url', '/admin/whatsapp');
});

it('D-921: menyembunyikan tautan ketika hak dicabut', function () {
    $this->admin->syncRoles(['patient']);
    $this->actingAs($this->admin->fresh())->get(route('profile.edit'), $this->headers)->assertJsonCount(2, 'props.notifications')->assertJsonPath('props.notifications.0.url', null)->assertJsonPath('props.notifications.1.url', null);
});

it('D-921: membuka tujuan sebagai Admin Padang', function () {
    $url = $this->actingAs($this->admin)->get(route('profile.edit'), $this->headers)->json('props.notifications.0.url');
    expect($url)->toBe('/admin/whatsapp');
    $this->get($url)->assertOk();
});

it('D-1140, D-1144: kedua lonceng layanan menautkan halaman WhatsApp selama penerima masih berhak', function (string $type) {
    foreach ([$this->super, $this->admin] as $user) {
        $id = (string) Str::uuid();
        $user->notifications()->create(['id' => $id, 'type' => $type, 'data' => ['message' => 'Lonceng layanan WhatsApp']]);

        $rows = $this->actingAs($user)->get(route('profile.edit'), $this->headers)->assertOk()->json('props.notifications');
        $row = collect($rows)->sole('id', $id);
        expect($row['url'])->toBe('/admin/whatsapp');

        $user->syncRoles(['patient']);
        $rows = $this->actingAs($user->fresh())->get(route('profile.edit'), $this->headers)->assertOk()->json('props.notifications');
        $row = collect($rows)->sole('id', $id);
        expect($row['url'])->toBeNull();
    }
})->with(['App\\Notifications\\WhatsappServiceProblem', 'App\\Notifications\\WhatsappServiceRestored']);
