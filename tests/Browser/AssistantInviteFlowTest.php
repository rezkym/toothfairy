<?php

use App\Enums\AssignmentStatus;
use App\Enums\InviteStatus;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * ACCESS-03, D-23, DL-37, D-83/D-84; halaman `staff/assistants/index` (design/06 §4, teks D-84):
 * tabel design/04 §7.1 + design/03 §6, dialog design/04 §8.1, field design/04 §2.1, menu design/03 §2.1,
 * kontrak undangan 03-system-design §2.2 (JSON 201 + CSRF XSRF-TOKEN). Tombol cabut assignment + dialog konfirmasi
 * (MT-T2.7-01 bagian B, D-86/D-87, design/06 §4, design/04 §8.1) ada di bagian akhir berkas; cabut undangan oleh dokter (MT-T10.5-02 bagian 1, D-237 butir 4) ada di bagian tengah berkas.
 */
const ASSISTANT_SIDEBAR = '[data-sidebar="sidebar"]';
const ASSISTANT_NAV = '[data-sidebar="sidebar"] [data-test="nav-doctor-assistants"]';
const FAR_FUTURE = '2036-11-15 12:00:00';

/** @param  list<Branch>|null  $branches  null = satu cabang bawaan; [] = dokter tanpa cabang aktif */
function inviteDoctor(?array $branches = null): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $branches ??= [Branch::factory()->create(['name' => 'Cabang Cempaka'])];

    foreach ($branches as $branch) {
        DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    }

    test()->actingAs($owner);

    return $owner;
}

function invitePage(int $width = 1440): mixed
{
    return visit('/staff/assistants')->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function inviteHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

/** Jeda 0,3 dtk agar animasi buka dialog (zoom-in 200 ms) selesai sebelum Select dibuka; menghindari galat ResizeObserver floating-ui saat beban tinggi. */
function pickBranch(mixed $page, string $name): mixed
{
    return $page->wait(0.3)->click('#branch_id')->click('[role="option"]:has-text("'.$name.'")');
}

it('ACCESS-03, D-84: h1, judul halaman, tombol utama, dan header kolom dua tabel', function () {
    // D-265: tabel kosong digantikan kalimat kosong, jadi header diperiksa dengan satu asisten dan satu undangan.
    $owner = inviteDoctor();
    $branch = $owner->doctor->branches()->sole();
    DoctorAssistantAssignment::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);

    // D-330 [lama: 1440px — hanya lebar layar yang diubah, harapan sama]: tabel biasa (judul kolom dan tombol urut) mulai lebar kolom
    // 35rem ≈ layar 1472px; di 1440px kedua daftar berbentuk daftar ringkas.
    invitePage(1600)
        ->assertTitleContains('Asisten')
        ->assertScript('document.querySelector("main h1").textContent', 'Asisten')
        ->assertSeeIn('@create-invite-button', 'Buat undangan')
        ->assertSeeIn('main h2:has-text("Asisten")', 'Asisten')
        ->assertSeeIn('main h2:has-text("Undangan")', 'Undangan')
        ->assertSeeIn('[data-test="assistant-table"] thead [aria-label="Urutkan Nama"]', 'Nama')
        ->assertSeeIn('[data-test="assistant-table"] thead [aria-label="Urutkan Cabang"]', 'Cabang')
        ->assertSeeIn('[data-test="assistant-table"] thead', 'Status')
        ->assertSeeIn('[data-test="assistant-table"] thead [aria-label="Urutkan Sejak"]', 'Sejak')
        ->assertSeeIn('[data-test="invite-table"] thead', 'Kode')
        ->assertSeeIn('[data-test="invite-table"] thead [aria-label="Urutkan Cabang"]', 'Cabang')
        ->assertSeeIn('[data-test="invite-table"] thead', 'Status')
        ->assertSeeIn('[data-test="invite-table"] thead [aria-label="Urutkan Kedaluwarsa"]', 'Kedaluwarsa');
});

it('ACCESS-03, D-84, design/04 §10: state kosong tabel asisten dan undangan', function () {
    inviteDoctor();

    invitePage()
        ->assertSeeIn('@assistant-empty', 'Belum ada asisten. Buat undangan agar asisten dapat bergabung.')
        ->assertSeeIn('@invite-empty', 'Belum ada undangan.')
        ->assertScript('document.querySelectorAll(`[data-test="assistant-table"] tbody tr`).length', 1)
        ->assertScript('document.querySelectorAll(`[data-test="invite-table"] tbody tr`).length', 1);
});

it('ACCESS-03, D-84, design/04 §1: tanpa cabang praktik aktif tombol Buat undangan nonaktif dengan alasan terlihat', function () {
    inviteDoctor([]);

    invitePage()
        ->assertSeeIn('@no-branch-hint', 'Belum ada cabang praktik aktif. Hubungi admin untuk menambahkan cabang.')
        ->assertAttribute('@create-invite-button', 'disabled', '');
});

it('ACCESS-03, D-83, D-84: tabel asisten berisi nama, cabang, badge AssignmentStatus berlabel server, dan sejak di zona cabang', function () {
    $makassar = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    $owner = inviteDoctor([$makassar]);
    $active = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $makassar->id, 'status' => AssignmentStatus::Active,
        'assistant_user_id' => User::factory()->create(['name' => 'Sari Asisten']), 'created_at' => '2026-11-07 20:30:00',
    ]);
    $pending = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $makassar->id, 'status' => AssignmentStatus::PendingConfiguration,
        'assistant_user_id' => User::factory()->create(['name' => 'Budi Baru']),
    ]);
    $revoked = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $makassar->id, 'status' => AssignmentStatus::Revoked,
        'assistant_user_id' => User::factory()->create(['name' => 'Citra Lama']),
    ]);
    DoctorAssistantAssignment::factory()->create(['assistant_user_id' => User::factory()->create(['name' => 'Asisten Dokter Lain'])]);

    $page = invitePage();

    $page->assertSeeIn("@assistant-{$active->id}", 'Sari Asisten')
        ->assertSeeIn("@assistant-{$active->id}-branch", 'Cabang Makassar')
        ->assertSeeIn("@assistant-{$active->id}-status", 'Aktif')
        ->assertSeeIn("@assistant-{$active->id}-since", '8 Nov 2026, 04.30')
        ->assertSeeIn("@assistant-{$pending->id}-status", 'Perlu Konfigurasi')
        ->assertSeeIn("@assistant-{$revoked->id}-status", 'Dicabut')
        ->assertDontSee('Asisten Dokter Lain')
        ->assertMissing('@assistant-empty');
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="assistant-table"] tbody tr\')].map((tr) => tr.dataset.test)'))
        ->toBe(["assistant-{$pending->id}", "assistant-{$revoked->id}", "assistant-{$active->id}"]) // D-255: nama A-Z
        ->and($page->script("() => document.querySelectorAll('[data-test=\"assistant-{$active->id}-status\"] [data-slot=\"badge\"]').length"))->toBe(1)
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"assistant-{$active->id}-status\"] [data-slot=\"badge\"]')).backgroundColor"))
        ->not->toBe($page->script("() => getComputedStyle(document.querySelector('[data-test=\"assistant-{$pending->id}-status\"] [data-slot=\"badge\"]')).backgroundColor"));
});

it('ACCESS-03, D-83, D-84: tabel undangan berisi kode tersamar, cabang, badge InviteStatus, dan kedaluwarsa dengan singkatan zona', function () {
    $makassar = Branch::factory()->create(['name' => 'Cabang Makassar', 'timezone' => 'Asia/Makassar']);
    $jakarta = Branch::factory()->create(['name' => 'Cabang Cempaka', 'timezone' => 'Asia/Jakarta']);
    $owner = inviteDoctor([$makassar, $jakarta]);
    $make = fn (Branch $branch, InviteStatus $status, string $expires) => DoctorAssistantInvite::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'status' => $status, 'expires_at' => $expires,
    ]);
    $pending = $make($makassar, InviteStatus::Pending, FAR_FUTURE);
    $expired = $make($jakarta, InviteStatus::Pending, '2020-01-01 03:04:00');
    $accepted = $make($jakarta, InviteStatus::Accepted, FAR_FUTURE);
    $revoked = $make($jakarta, InviteStatus::Revoked, FAR_FUTURE);
    DoctorAssistantInvite::factory()->create();

    $page = invitePage();

    $page->assertSeeIn("@invite-{$pending->id}-code", '********')
        ->assertSeeIn("@invite-{$pending->id}-branch", 'Cabang Makassar')
        ->assertSeeIn("@invite-{$pending->id}-status", 'Menunggu')
        ->assertSeeIn("@invite-{$pending->id}-expires", '15 Nov 2036, 20.00 WITA')
        ->assertSeeIn("@invite-{$expired->id}-status", 'Kedaluwarsa')
        ->assertSeeIn("@invite-{$expired->id}-expires", '1 Jan 2020, 10.04 WIB')
        ->assertSeeIn("@invite-{$accepted->id}-status", 'Diterima')
        ->assertSeeIn("@invite-{$revoked->id}-status", 'Dicabut')
        ->assertMissing('@invite-empty');
    expect($page->script('() => [...document.querySelectorAll(\'[data-test="invite-table"] tbody tr\')].map((tr) => tr.dataset.test)'))
        ->toBe(["invite-{$revoked->id}", "invite-{$accepted->id}", "invite-{$expired->id}", "invite-{$pending->id}"]); // D-255: terbaru dulu
});

it('D-237 butir 4: tombol Batalkan hanya pada undangan yang masih bisa dibatalkan (menunggu, belum kedaluwarsa)', function () {
    $owner = inviteDoctor();
    $branchId = $owner->doctor->branches()->value('branches.id');
    $make = fn (array $attributes) => DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branchId, 'expires_at' => FAR_FUTURE, ...$attributes]);
    $pending = $make([]);
    $expired = $make(['expires_at' => '2020-01-01 03:04:00']);
    $accepted = $make(['status' => InviteStatus::Accepted]);
    $revoked = $make(['status' => InviteStatus::Revoked]);

    invitePage()
        ->assertPresent("@revoke-invite-{$pending->id}")
        ->assertMissing("@revoke-invite-{$expired->id}")
        ->assertMissing("@revoke-invite-{$accepted->id}")
        ->assertMissing("@revoke-invite-{$revoked->id}")
        ->assertCount('[data-test="invite-table"] tbody button', 1)
        ->assertSeeIn('[data-test="invite-table"] thead', 'Aksi')
        ->assertAttribute("@revoke-invite-{$pending->id}", 'aria-label', 'Batalkan undangan Cabang Cempaka');
});

it('D-237 butir 4, design/04 §8.1: dialog Batalkan undangan menyebut cabang dan kedaluwarsa tanpa kode; fokus awal di Kembali; Kembali tidak mengubah apa pun', function () {
    $owner = inviteDoctor();
    $invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $owner->doctor->branches()->value('branches.id'), 'expires_at' => FAR_FUTURE]);

    $page = invitePage();
    $page->click("@revoke-invite-{$invite->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Batalkan undangan?')
        ->assertSeeIn('[role="dialog"]', 'Undangan untuk Cabang Cempaka (berlaku sampai 15 Nov 2036, 19.00 WIB) tidak dapat dipakai lagi. Kode yang sudah Anda berikan menjadi tidak berlaku.')
        ->assertSeeIn('@cancel-revoke-invite-button', 'Kembali')
        ->assertSeeIn('@confirm-revoke-invite-button', 'Batalkan undangan')
        ->assertScript('document.activeElement.dataset.test', 'cancel-revoke-invite-button')
        ->assertDontSeeIn('[role="dialog"]', '********')
        ->press('@cancel-revoke-invite-button')
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "revoke-invite-{$invite->id}")
        ->assertSeeIn("@invite-{$invite->id}-status", 'Menunggu');

    expect($invite->refresh()->status)->toBe(InviteStatus::Pending);
});

it('D-237 butir 4, D-241 butir 1: konfirmasi membatalkan undangan — toast server, badge Dicabut, tombol hilang, dialog tertutup, undangan lain tetap', function () {
    $owner = inviteDoctor();
    $make = fn () => DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'expires_at' => FAR_FUTURE]);
    $target = $make();
    $other = $make();

    $page = invitePage();
    $page->click("@revoke-invite-{$target->id}")
        ->press('@confirm-revoke-invite-button')
        ->assertSee('Undangan asisten berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@invite-{$target->id}-status", 'Dicabut')
        ->assertMissing("@revoke-invite-{$target->id}")
        ->assertPresent("@revoke-invite-{$other->id}")
        ->assertScript('document.activeElement.dataset.test', 'invites-heading')
        ->assertNoJavaScriptErrors();

    expect($target->refresh()->status)->toBe(InviteStatus::Revoked)->and($other->refresh()->status)->toBe(InviteStatus::Pending);
    $this->assertDatabaseHas('doctor_assistant_invites', ['id' => $target->id]);
});

it('D-237 butir 4: galat `invite` (sudah dibatalkan di tempat lain) tampil di dalam dialog sebagai alert, dialog tetap terbuka', function () {
    $owner = inviteDoctor();
    $invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'expires_at' => FAR_FUTURE]);

    $page = invitePage();
    $page->click("@revoke-invite-{$invite->id}");
    $invite->update(['status' => InviteStatus::Revoked]);
    $page->press('@confirm-revoke-invite-button')
        ->assertPresent('[role="dialog"]')
        ->assertSeeIn('@revoke-invite-error', 'Undangan ini tidak dapat dicabut.')
        ->assertNoJavaScriptErrors();
});

it('NFR-01, design/03 §6, design/04 §1/§8.1: tombol Batalkan dan dialognya tanpa scroll horizontal di 390/768/1440; target sentuh sesuai lebar', function () {
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    $owner = inviteDoctor([$branch]);
    $invite = DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'expires_at' => FAR_FUTURE]);

    foreach ([390, 768, 1440] as $width) {
        // D-330 [lama: satu visit('/staff/assistants') untuk tiga lebar — diubah atas izin user D-330]: di bawah 768px hanya satu daftar
        // tampil (segmen), jadi daftar Undangan dibuka lewat `?tab=undangan`; mulai 768px kedua daftar berdampingan.
        $page = visit('/staff/assistants'.($width < 768 ? '?tab=undangan' : ''))->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $trigger = "[data-test=\"revoke-invite-{$invite->id}\"]";
        $minTrigger = $width < 768 ? 44 : 32;
        $minDialog = $width < 768 ? 44 : 40;

        expect($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('{$trigger}').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($minTrigger, "lebar {$width}")
            ->and($page->script("() => { const row = document.querySelector('[data-test=\"invite-{$invite->id}\"]').getBoundingClientRect(); const b = document.querySelector('{$trigger}').getBoundingClientRect(); return b.top >= row.top && b.bottom <= row.bottom && b.left >= 0 && b.right <= window.innerWidth; }"))->toBeTrue("lebar {$width}");

        $page->click("@revoke-invite-{$invite->id}")->assertPresent('[role="dialog"]')->assertSee('Batalkan undangan?');
        expect($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="confirm-revoke-invite-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($minDialog, "lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="cancel-revoke-invite-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($minDialog, "lebar {$width}")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth && r.width <= 480; }'))->toBeTrue("lebar {$width}");
    }
});

it('ACCESS-03, D-23, D-84: dialog buat undangan berisi judul, pilih cabang tanpa nilai awal, masa berlaku bawaan 7, Buat undangan + Kembali', function () {
    inviteDoctor();

    invitePage()
        ->click('@create-invite-button')
        ->assertSeeIn('[role="dialog"]', 'Buat undangan asisten')
        ->assertSeeIn('label[for="branch_id"]', 'Cabang praktik')
        ->assertSeeIn('#branch_id', 'Pilih cabang')
        ->assertSeeIn('label[for="valid_days"]', 'Masa berlaku (hari)')
        ->assertValue('#valid_days', '7')
        ->assertSeeIn('#valid_days-help', 'Antara 1 dan 30 hari.')
        ->assertSeeIn('@submit-invite-button', 'Buat undangan')
        ->assertSeeIn('@cancel-invite-button', 'Kembali')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup')
        ->assertMissing('@invite-code');
});

it('ACCESS-03, TC-12, DL-37, D-23, D-83: buat undangan menampilkan kode 8 karakter sekali dengan Salin, dua peringatan, toast, dan baris baru tersamar', function () {
    $owner = inviteDoctor();

    $page = invitePage();
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka')
        ->fill('#valid_days', '3')
        ->press('@submit-invite-button')
        ->assertSee('Undangan asisten berhasil dibuat.')
        ->assertPresent('@invite-code')
        ->assertSeeIn('[role="dialog"]', 'Kode undangan')
        ->assertSeeIn('[role="dialog"]', 'Kode hanya ditampilkan sekali')
        ->assertSeeIn('[role="dialog"]', 'Kode hanya untuk satu asisten')
        ->assertSeeIn('@copy-invite-code-button', 'Salin')
        ->assertSeeIn('@close-invite-button', 'Tutup')
        ->assertMissing('#branch_id')
        ->assertMissing('@submit-invite-button')
        ->assertNoJavaScriptErrors();

    $code = $page->script('() => document.querySelector(\'[data-test="invite-code"]\').textContent');
    expect($code)->toMatch('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{8}$/');

    $invite = DoctorAssistantInvite::query()->where('doctor_id', $owner->doctor->id)->sole();
    expect($invite->code_hash)->toBe(hash('sha256', $code))->and($invite->status)->toBe(InviteStatus::Pending)
        ->and($invite->expires_at->equalTo(CarbonImmutable::parse($invite->created_at)->addDays(3)))->toBeTrue();

    $page->assertSeeIn("@invite-{$invite->id}-code", '********')
        ->assertSeeIn("@invite-{$invite->id}-branch", 'Cabang Cempaka')
        ->assertSeeIn("@invite-{$invite->id}-status", 'Menunggu')
        ->assertMissing('@invite-empty')
        ->assertPresent('@invite-code')
        ->assertScript('document.querySelector(\'[data-test="invite-code"]\').textContent', $code);
    expect($page->script('() => getComputedStyle(document.querySelector(\'[data-test="invite-code"]\')).fontSize'))->toBe('24px')
        ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="invite-code"]\')).fontVariantNumeric'))->toContain('tabular-nums');
});

it('ACCESS-03, DL-37: Salin memberi kabar kode disalin', function () {
    inviteDoctor();

    $page = invitePage();
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka')
        ->press('@submit-invite-button')
        ->assertPresent('@invite-code');
    // Chromium headless menolak izin clipboard; stub hanya merekam isi yang diminta disalin.
    $page->script('() => { window.__copied = null; navigator.clipboard.writeText = (text) => { window.__copied = text; return Promise.resolve(); }; }');
    $page->press('@copy-invite-code-button')
        ->assertSeeIn('@copy-status', 'Kode disalin.')
        ->assertSeeIn('@copy-invite-code-button', 'Salin');
    expect($page->script('() => window.__copied'))
        ->toBe($page->script('() => document.querySelector(\'[data-test="invite-code"]\').textContent'));
});

it('DL-37, D-83: kode tidak ada di halaman, URL, history, storage, atau props setelah dialog ditutup dan setelah muat ulang', function () {
    inviteDoctor();

    $page = invitePage();
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka')
        ->press('@submit-invite-button')
        ->assertPresent('@invite-code');
    $code = $page->script('() => document.querySelector(\'[data-test="invite-code"]\').textContent');

    $leak = '() => ({
        html: document.documentElement.outerHTML.includes('.json_encode($code).'),
        url: location.href.includes('.json_encode($code).'),
        history: JSON.stringify(history.state ?? null).includes('.json_encode($code).'),
        local: JSON.stringify({...localStorage}).includes('.json_encode($code).'),
        session: JSON.stringify({...sessionStorage}).includes('.json_encode($code).'),
    })';

    expect($page->script($leak))->toMatchArray(['html' => true, 'url' => false, 'history' => false, 'local' => false, 'session' => false]);

    $page->press('@close-invite-button')
        ->assertMissing('[role="dialog"]')
        ->assertMissing('@invite-code');
    expect($page->script($leak))->toBe(['html' => false, 'url' => false, 'history' => false, 'local' => false, 'session' => false]);

    $page->refresh();
    expect($page->script($leak))->toBe(['html' => false, 'url' => false, 'history' => false, 'local' => false, 'session' => false]);

    $page->click('@create-invite-button')->assertMissing('@invite-code')->assertPresent('@submit-invite-button');
});

it('DL-37: Esc menutup dialog yang menampilkan kode dan membuangnya; membuka lagi menampilkan form baru', function () {
    inviteDoctor();

    $page = invitePage();
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka')
        ->press('@submit-invite-button')
        ->assertPresent('@invite-code')
        ->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'create-invite-button')
        ->assertDontSee('Kode hanya ditampilkan sekali');

    $page->click('@create-invite-button')->assertMissing('@invite-code')->assertValue('#valid_days', '7');
});

it('ACCESS-03, D-83, design/04 §2.1: galat 422 tampil di bawah field dengan aria-describedby dan fokus ke field pertama', function () {
    inviteDoctor();

    $page = invitePage();
    $page->click('@create-invite-button')
        ->fill('#valid_days', '99')
        ->press('@submit-invite-button')
        ->assertSeeIn('#branch_id-error', 'Cabang wajib diisi.')
        ->assertSeeIn('#valid_days-error', 'Masa berlaku tidak boleh lebih dari 30.')
        ->assertAttribute('#branch_id', 'aria-invalid', 'true')
        ->assertAttribute('#branch_id', 'aria-describedby', 'branch_id-error')
        ->assertAttribute('#valid_days', 'aria-invalid', 'true')
        ->assertScript('document.getElementById("valid_days").getAttribute("aria-describedby").split(" ").includes("valid_days-error")', true)
        ->assertScript('document.getElementById("valid_days").getAttribute("aria-describedby").split(" ").includes("valid_days-help")', true)
        ->assertScript('document.activeElement.id', 'branch_id')
        ->assertPresent('[role="dialog"]')
        ->assertMissing('@invite-code')
        ->assertNoJavaScriptErrors();

    expect(DoctorAssistantInvite::query()->count())->toBe(0);

    $page->fill('#valid_days', '0');
    pickBranch($page, 'Cabang Cempaka')
        ->press('@submit-invite-button')
        ->assertSeeIn('#valid_days-error', 'Masa berlaku minimal 1.')
        ->assertMissing('#branch_id-error')
        ->assertScript('document.activeElement.id', 'valid_days');
});

it('design/07 §5: dialog mengurung fokus, fokus masuk ke dialog, Esc menutup, fokus kembali ke tombol Buat undangan', function () {
    inviteDoctor();

    $page = invitePage();
    $page->script('() => document.querySelector(\'[data-test="create-invite-button"]\').focus()');
    $page->keys('@create-invite-button', ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 8; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'create-invite-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('design/07 §5: alur keyboard penuh — pilih cabang dengan papan ketik, Enter membuat kode, Tutup mengembalikan fokus ke pemicu', function () {
    inviteDoctor();

    $page = invitePage();
    $page->click('@create-invite-button')
        ->keys('#branch_id', ['Enter'])
        ->keys('[role="option"]:has-text("Cabang Cempaka")', ['Enter'])
        ->assertSeeIn('#branch_id', 'Cabang Cempaka')
        ->keys('#valid_days', ['Enter'])
        ->assertPresent('@invite-code')
        ->press('@close-invite-button')
        ->assertScript('document.activeElement.dataset.test', 'create-invite-button');

    expect(DoctorAssistantInvite::query()->count())->toBe(1);
});

it('D-83, kontrak CSRF §2.2: POST memakai fetch asal yang sama dengan X-XSRF-TOKEN dari cookie XSRF-TOKEN yang di-decode, tanpa X-Inertia', function () {
    inviteDoctor();

    $page = invitePage();
    // Harness Browser melewati pemeriksaan CSRF server (dicakup Feature test); di sini hanya permintaan klien yang direkam.
    $page->script('() => { const real = window.fetch; window.__calls = []; window.fetch = (url, init) => { window.__calls.push({ url: String(url), init: JSON.parse(JSON.stringify(init)), cookie: decodeURIComponent(document.cookie.split("; ").find((c) => c.startsWith("XSRF-TOKEN=")).slice(11)) }); return real(url, init); }; }');
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka')
        ->press('@submit-invite-button')
        ->assertPresent('@invite-code');

    $call = $page->script('() => window.__calls.find((c) => c.url.endsWith("/staff/assistant-invites"))');
    $branch = Branch::query()->where('name', 'Cabang Cempaka')->sole();

    expect($call['init']['method'])->toBe('POST')
        ->and($call['init']['credentials'])->toBe('same-origin')
        ->and($call['init']['cache'])->toBe('no-store')
        ->and($call['init']['headers']['Accept'])->toBe('application/json')
        ->and($call['init']['headers']['Content-Type'])->toBe('application/json')
        ->and($call['init']['headers']['X-XSRF-TOKEN'])->toBe($call['cookie'])
        ->and($call['init']['headers'])->not->toHaveKey('X-Inertia')
        ->and(json_decode($call['init']['body'], true))->toBe(['branch_id' => $branch->id, 'valid_days' => 7]);
});

it('D-83, kontrak CSRF §2.2: cookie XSRF-TOKEN tidak ada → tanpa POST, toast error sesi, halaman dimuat ulang', function () {
    inviteDoctor();

    $page = invitePage();
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka');
    $page->script('() => { window.__marker = 1; document.cookie = "XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT"; }');
    $page->press('@submit-invite-button')
        ->assertSee('Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.')
        ->assertMissing('@invite-code');

    expect(DoctorAssistantInvite::query()->count())->toBe(0);
});

it('D-83, design/04 §9.4: respons 419 dan galat server/jaringan menampilkan toast error tanpa kode', function (int $status, string $message) {
    inviteDoctor();

    $page = invitePage();
    $page->script("() => { window.fetch = () => Promise.resolve(new Response('{}', { status: {$status}, headers: { 'Content-Type': 'application/json' } })); }");
    pickBranch($page->click('@create-invite-button'), 'Cabang Cempaka')
        ->press('@submit-invite-button')
        ->assertSee($message)
        ->assertMissing('@invite-code')
        ->assertPresent('@submit-invite-button');

    expect(DoctorAssistantInvite::query()->count())->toBe(0);
})->with([
    '419' => [419, 'Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.'],
    '500' => [500, 'Gagal membuat undangan. Periksa koneksi lalu coba lagi.'],
]);

it('NFR-01, design/03 §6, design/04 §1: tanpa scroll horizontal, satu h1, target sentuh sesuai lebar, dialog dan kode muat di layar', function () {
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    $owner = inviteDoctor([$branch]);
    DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'status' => AssignmentStatus::PendingConfiguration,
        'assistant_user_id' => User::factory()->create(['name' => 'Nama Asisten Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar']),
    ]);
    $seededInvite = DoctorAssistantInvite::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'expires_at' => FAR_FUTURE]);

    $page = visit('/staff/assistants');

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga dialog dan kode undangan dari lebar sebelumnya hilang.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';
        $minTarget = $width < 768 ? 44 : 40;

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Asisten')
            ->assertSee('Nama Asisten Yang Sangat Panjang');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="create-invite-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($minTarget, "lebar {$width}");

        $page->click('@create-invite-button')->assertPresent('[role="dialog"]');
        expect($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector("#branch_id").offsetHeight'))->toBeGreaterThanOrEqual($minTarget, "lebar {$width}")
            ->and($page->script('() => document.querySelector("#valid_days").offsetHeight'))->toBeGreaterThanOrEqual($minTarget, "lebar {$width}");

        // design/04 §2.2: tombol utama paling atas di ponsel, paling kanan di desktop.
        expect($page->script('() => { const a = document.querySelector(\'[data-test="submit-invite-button"]\').getBoundingClientRect(); const b = document.querySelector(\'[data-test="cancel-invite-button"]\').getBoundingClientRect(); return window.innerWidth < 640 ? a.top < b.top : a.left > b.left; }'))->toBeTrue("lebar {$width}");

        $page->click('#branch_id')->click('[role="option"]')->press('@submit-invite-button')->assertPresent('@invite-code');
        expect($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="copy-invite-code-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($minTarget, "lebar {$width}")
            ->and($page->script('() => { const a = document.querySelector(\'[data-test="copy-invite-code-button"]\').getBoundingClientRect(); const b = document.querySelector(\'[data-test="close-invite-button"]\').getBoundingClientRect(); return window.innerWidth < 640 ? a.top < b.top : a.left > b.left; }'))->toBeTrue("lebar {$width}")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; }'))->toBeTrue("lebar {$width}");

        // Undangan yang baru dibuat lewat dialog dihapus agar daftar undangan di lebar berikutnya sama seperti kasus asal (satu undangan).
        DoctorAssistantInvite::query()->whereKeyNot($seededInvite->id)->delete();
    }
});

it('NFR-01, design/03 §6: di ponsel tabel menjadi daftar tanpa header terlihat', function () {
    $owner = inviteDoctor();
    $assignment = DoctorAssistantAssignment::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $owner->doctor->branches()->firstOrFail()->id]);

    $page = invitePage(390);

    expect($page->script('() => getComputedStyle(document.querySelector("[data-test=\"assistant-table\"] thead")).position'))->toBe('absolute')
        ->and($page->script("() => document.querySelector('[data-test=\"assistant-{$assignment->id}\"]').getBoundingClientRect().height"))
        ->toBeGreaterThanOrEqual(64);
});

it('ACCESS-03, design/03 §2.1, D-84: grup Dokter berisi Asisten, aktif di halamannya, dan membuka halaman dari dashboard', function () {
    inviteDoctor();

    invitePage()
        // D-262 [lama: judul grup "Dokter" tampil — diubah atas izin D-254 c]: grup berisi satu item tingkat atas tanpa judul.
        ->assertDontSeeIn(ASSISTANT_SIDEBAR, 'Dokter')
        ->assertPresent(ASSISTANT_SIDEBAR.' ul[aria-label="Dokter"]')
        ->assertSeeIn(ASSISTANT_NAV, 'Asisten')
        ->assertCount(ASSISTANT_NAV, 1)
        ->assertAttribute(ASSISTANT_NAV, 'href', '/staff/assistants')
        ->assertAttribute('[data-sidebar="sidebar"] [data-sidebar="menu-button"][data-active="true"]', 'data-test', 'nav-doctor-assistants');

    visit('/dashboard')->resize(1440, 900)->refresh()
        ->click(ASSISTANT_NAV)
        ->assertPathIs('/staff/assistants')
        ->assertNoJavaScriptErrors();
});

/** Warna latar/teks elemen sebagai hex (canvas menormalkan oklch → sRGB), agar token dapat dibandingkan. */
function revokeColorHex(string $selector, string $property): string
{
    return <<<JS
        () => {
            const color = getComputedStyle(document.querySelector('{$selector}')).{$property};
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

            return '#' + [red, green, blue].map((value) => value.toString(16).padStart(2, '0')).join('').toUpperCase();
        }
        JS;
}

/** @return array{0: User, 1: DoctorAssistantAssignment, 2: DoctorAssistantAssignment, 3: DoctorAssistantAssignment} owner, aktif (Sari Asisten), menunggu (Budi Baru), dicabut (Citra Lama) */
function revokeFixture(): array
{
    $branch = Branch::factory()->create(['name' => 'Cabang Cempaka']);
    $owner = inviteDoctor([$branch]);
    $make = fn (string $name, AssignmentStatus $status) => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'status' => $status,
        'assistant_user_id' => User::factory()->create(['name' => $name]),
    ]);

    return [$owner, $make('Sari Asisten', AssignmentStatus::Active), $make('Budi Baru', AssignmentStatus::PendingConfiguration), $make('Citra Lama', AssignmentStatus::Revoked)];
}

it('ACCESS-06, D-87, design/04 §1: tombol Cabut hanya pada baris Aktif dan Perlu Konfigurasi, tidak pada baris Dicabut', function () {
    [, $active, $pending, $revoked] = revokeFixture();

    $page = invitePage();

    $page->assertSeeIn("@revoke-assignment-{$active->id}", 'Cabut')
        ->assertSeeIn("@revoke-assignment-{$pending->id}", 'Cabut')
        ->assertAttribute("@revoke-assignment-{$active->id}", 'aria-label', 'Cabut Sari Asisten')
        ->assertAttribute("@revoke-assignment-{$pending->id}", 'aria-label', 'Cabut Budi Baru')
        ->assertMissing("@revoke-assignment-{$revoked->id}")
        ->assertMissing("@assistant-{$revoked->id} button")
        ->assertCount('[data-test="assistant-table"] tbody button', 2)
        ->assertSeeIn('[data-test="assistant-table"] thead', 'Aksi');
    // design/04 §1: di halaman biasa pemicu berupa outline bertuliskan merah --danger-foreground (#991B1B), bukan tombol merah solid.
    expect($page->script(revokeColorHex("[data-test=\"revoke-assignment-{$active->id}\"]", 'color')))->toBe('#991B1B')
        ->and($page->script(revokeColorHex("[data-test=\"revoke-assignment-{$active->id}\"]", 'backgroundColor')))->toBe('#FFFFFF')
        ->and($page->script("() => getComputedStyle(document.querySelector('[data-test=\"revoke-assignment-{$active->id}\"]')).borderTopWidth"))->toBe('1px');
});

it('ACCESS-06, D-87, design/04 §8.1: dialog konfirmasi menyebut nama asisten dan akibatnya, tombol Kembali + Cabut asisten, fokus awal di Kembali', function () {
    [, $active] = revokeFixture();

    $page = invitePage();
    $page->click("@revoke-assignment-{$active->id}")
        ->assertSeeIn('[role="dialog"] h2', 'Cabut asisten Sari Asisten?')
        ->assertSeeIn('[role="dialog"]', 'Akses Sari Asisten ke data praktik Anda di Cabang Cempaka akan dihentikan, termasuk delegasi ubah data medis.')
        ->assertSeeIn('@cancel-revoke-button', 'Kembali')
        ->assertSeeIn('@confirm-revoke-button', 'Cabut asisten')
        ->assertSeeIn('[role="dialog"] button .sr-only', 'Tutup')
        ->assertScript('document.activeElement.dataset.test', 'cancel-revoke-button')
        ->assertMissing('@revoke-error');
    // Judul bukan "Apakah Anda yakin?" (design/04 §8.1); tombol aksi destructive solid --danger-solid (#DC2626), Kembali outline putih.
    expect($page->script(revokeColorHex('[data-test="confirm-revoke-button"]', 'backgroundColor')))->toBe('#DC2626')
        ->and($page->script(revokeColorHex('[data-test="confirm-revoke-button"]', 'color')))->toBe('#FFFFFF')
        ->and($page->script(revokeColorHex('[data-test="cancel-revoke-button"]', 'backgroundColor')))->toBe('#FFFFFF');
    $page->assertDontSee('Apakah Anda yakin');
});

it('ACCESS-06, D-87: Kembali menutup dialog tanpa mengubah apa pun dan fokus kembali ke tombol Cabut pemicu', function () {
    [, $active, $pending] = revokeFixture();

    $page = invitePage();
    $page->click("@revoke-assignment-{$active->id}")
        ->assertPresent('[role="dialog"]')
        ->press('@cancel-revoke-button')
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "revoke-assignment-{$active->id}")
        ->assertSeeIn("@assistant-{$active->id}-status", 'Aktif')
        ->assertPresent("@revoke-assignment-{$active->id}")
        ->assertSeeIn("@assistant-{$pending->id}-status", 'Perlu Konfigurasi')
        ->assertNoJavaScriptErrors();

    expect($active->refresh()->status)->toBe(AssignmentStatus::Active)->and($active->revoked_at)->toBeNull()
        ->and($pending->refresh()->status)->toBe(AssignmentStatus::PendingConfiguration);
});

it('ACCESS-06, ACCESS-07, D-86, D-87: konfirmasi mencabut — toast server, badge Dicabut, tombol Cabut hilang, dialog tertutup, baris lain tetap', function (string $which) {
    [, $active, $pending] = revokeFixture();
    $target = $which === 'active' ? $active : $pending;
    $other = $which === 'active' ? $pending : $active;
    $name = $which === 'active' ? 'Sari Asisten' : 'Budi Baru';

    $page = invitePage();
    $page->click("@revoke-assignment-{$target->id}")
        ->assertSeeIn('[role="dialog"] h2', "Cabut asisten {$name}?")
        ->press('@confirm-revoke-button')
        ->assertSee('Penugasan asisten berhasil dicabut.')
        ->assertMissing('[role="dialog"]')
        ->assertSeeIn("@assistant-{$target->id}-status", 'Dicabut')
        ->assertMissing("@revoke-assignment-{$target->id}")
        ->assertPresent("@revoke-assignment-{$other->id}")
        ->assertNoJavaScriptErrors();

    // Tombol pemicu hilang → fokus tidak jatuh ke body, melainkan ke judul seksi "Asisten" (D-87).
    $page->assertScript('document.activeElement.dataset.test', 'assistants-heading');
    expect($target->refresh()->status)->toBe(AssignmentStatus::Revoked)->and($target->revoked_at)->not->toBeNull()
        ->and($other->refresh()->status)->not->toBe(AssignmentStatus::Revoked);
    // Badge baris Dicabut netral, berbeda dari baris yang masih berstatus.
    expect($page->script("() => getComputedStyle(document.querySelector('[data-test=\"assistant-{$target->id}-status\"] [data-slot=\"badge\"]')).backgroundColor"))
        ->not->toBe($page->script("() => getComputedStyle(document.querySelector('[data-test=\"assistant-{$other->id}-status\"] [data-slot=\"badge\"]')).backgroundColor"));
})->with(['aktif' => ['active'], 'perlu konfigurasi' => ['pending']]);

it('ACCESS-06, D-87: pencabutan memakai DELETE tanpa body ke endpoint assignment (id = ID assignment), bukan ke asisten/undangan', function () {
    [, $active] = revokeFixture();

    $page = invitePage();
    $page->script('() => { window.__requests = []; const open = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (method, url) { window.__requests.push({ method, url: String(url) }); return open.apply(this, arguments); }; }');
    $page->click("@revoke-assignment-{$active->id}")->press('@confirm-revoke-button')->assertSee('Penugasan asisten berhasil dicabut.');

    $deletes = collect($page->script('() => window.__requests'))->where('method', 'DELETE')->values();
    expect($deletes)->toHaveCount(1)
        ->and(parse_url($deletes[0]['url'], PHP_URL_PATH))->toBe("/staff/assistant-assignments/{$active->id}");
});

it('ACCESS-06, D-87, design/07 §5: alur keyboard — Enter membuka dialog, fokus masuk dan terkurung, Esc menutup dan fokus kembali ke tombol pemicu', function () {
    [, $active] = revokeFixture();

    $page = invitePage();
    $page->script("() => document.querySelector('[data-test=\"revoke-assignment-{$active->id}\"]').focus()");
    $page->keys("@revoke-assignment-{$active->id}", ['Enter'])
        ->assertPresent('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', 'cancel-revoke-button');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    for ($i = 0; $i < 6; $i++) {
        $page->keys('[role="dialog"]', ['Tab']);
        $page->assertScript('document.querySelector(\'[role="dialog"]\').contains(document.activeElement)', true);
    }

    $page->keys('[role="dialog"]', ['Escape'])
        ->assertMissing('[role="dialog"]')
        ->assertScript('document.activeElement.dataset.test', "revoke-assignment-{$active->id}");
    expect($active->refresh()->status)->toBe(AssignmentStatus::Active);
});

it('ACCESS-06, D-87, design/07 §5: konfirmasi lewat papan ketik — Tab ke Cabut asisten lalu Enter mencabut', function () {
    [, $active] = revokeFixture();

    $page = invitePage();
    $page->script("() => document.querySelector('[data-test=\"revoke-assignment-{$active->id}\"]').focus()");
    $page->keys("@revoke-assignment-{$active->id}", ['Enter'])
        ->assertScript('document.activeElement.dataset.test', 'cancel-revoke-button');
    // `keys(selector)` memfokuskan elemennya dulu: tekan Tab dari "Kembali" → tombol berikutnya = "Cabut asisten" (urutan DOM = urutan visual desktop).
    $page->keys('@cancel-revoke-button', ['Tab']);
    $page->assertScript('document.activeElement.dataset.test', 'confirm-revoke-button')
        ->keys('@confirm-revoke-button', ['Enter'])
        ->assertSee('Penugasan asisten berhasil dicabut.')
        ->assertSeeIn("@assistant-{$active->id}-status", 'Dicabut');

    expect($active->refresh()->status)->toBe(AssignmentStatus::Revoked);
});

it('ACCESS-06, D-86, D-87: galat 422 `assignment` (sudah dicabut di tempat lain) tampil di dalam dialog sebagai alert, dialog tetap terbuka, baris menyegarkan ke Dicabut', function () {
    [, $active] = revokeFixture();

    $page = invitePage();
    $page->assertSeeIn("@assistant-{$active->id}-status", 'Aktif');
    // Dicabut di tab lain setelah halaman dimuat → server menjawab 422 key assignment.
    $active->forceFill(['status' => AssignmentStatus::Revoked, 'revoked_at' => now()])->save();

    $page->click("@revoke-assignment-{$active->id}")
        ->press('@confirm-revoke-button')
        ->assertSeeIn('@revoke-error', 'Penugasan asisten ini sudah dicabut.')
        ->assertAttribute('@revoke-error', 'role', 'alert')
        ->assertPresent('[role="dialog"]')
        ->assertDontSee('Penugasan asisten berhasil dicabut.')
        ->assertSeeIn("@assistant-{$active->id}-status", 'Dicabut')
        ->assertNoJavaScriptErrors();

    $page->press('@cancel-revoke-button')
        ->assertMissing('[role="dialog"]')
        ->assertMissing("@revoke-assignment-{$active->id}")
        ->assertScript('document.activeElement.dataset.test', 'assistants-heading');
});

it('NFR-01, design/03 §6, design/04 §1/§8.1, D-87: tombol Cabut dan dialog tanpa scroll horizontal di 390/768/1440; target sentuh dan urutan tombol sesuai lebar', function () {
    $branch = Branch::factory()->create(['name' => 'Cabang Dengan Nama Yang Sangat Panjang Sekali Untuk Menguji Tata Letak']);
    $owner = inviteDoctor([$branch]);
    $assignment = DoctorAssistantAssignment::factory()->create([
        'doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id, 'status' => AssignmentStatus::Active,
        'assistant_user_id' => User::factory()->create(['name' => 'Nama Asisten Yang Sangat Panjang Sekali Untuk Menguji Tata Letak Baris Daftar']),
    ]);

    $page = visit('/staff/assistants');

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga dialog Cabut dari lebar sebelumnya tertutup; dialog dibuka ulang di tiap lebar.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $trigger = "[data-test=\"revoke-assignment-{$assignment->id}\"]";
        $minTrigger = $width < 768 ? 44 : 32; // design/04 §1: tombol di dalam baris tabel desktop boleh 32px
        $minDialog = $width < 768 ? 44 : 40;

        expect($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('{$trigger}').getBoundingClientRect().height)"))->toBeGreaterThanOrEqual($minTrigger, "lebar {$width}")
            ->and($page->script("() => { const b = document.querySelector('{$trigger}').getBoundingClientRect(); return b.left >= 0 && b.right <= window.innerWidth; }"))->toBeTrue("lebar {$width}");

        $page->click("@revoke-assignment-{$assignment->id}")->assertPresent('[role="dialog"]')->assertSee('Cabut asisten Nama Asisten Yang Sangat Panjang');
        expect($page->script(inviteHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="confirm-revoke-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($minDialog, "lebar {$width}")
            ->and($page->script('() => document.querySelector(\'[data-test="cancel-revoke-button"]\').offsetHeight'))->toBeGreaterThanOrEqual($minDialog, "lebar {$width}")
            ->and($page->script('() => { const r = document.querySelector(\'[role="dialog"]\').getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth && r.width <= 480; }'))->toBeTrue("lebar {$width}")
            // design/04 §8.1: kiri Kembali, kanan aksi; ponsel bertumpuk dengan aksi utama di atas (design/04 §2.2).
            ->and($page->script('() => { const a = document.querySelector(\'[data-test="confirm-revoke-button"]\').getBoundingClientRect(); const b = document.querySelector(\'[data-test="cancel-revoke-button"]\').getBoundingClientRect(); return window.innerWidth < 640 ? a.top < b.top : a.left > b.left; }'))->toBeTrue("lebar {$width}");
    }
});

it('NFR-01, design/03 §6, D-87: di ponsel baris asisten tetap daftar dan tombol Cabut berada di dalam baris', function () {
    [, $active] = revokeFixture();

    $page = invitePage(390);

    expect($page->script("() => { const row = document.querySelector('[data-test=\"assistant-{$active->id}\"]').getBoundingClientRect(); const b = document.querySelector('[data-test=\"revoke-assignment-{$active->id}\"]').getBoundingClientRect(); return b.top >= row.top && b.bottom <= row.bottom && b.right <= row.right; }"))->toBeTrue()
        ->and($page->script(inviteHorizontalScroll()))->toBeFalse();
});
