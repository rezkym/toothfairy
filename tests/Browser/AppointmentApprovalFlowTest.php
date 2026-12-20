<?php

use App\Enums\AppointmentStatus;
use App\Enums\FamilyRelationship;
use App\Enums\SessionState;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

/**
 * BOOK-14, BOOK-16, BOOK-17; halaman `staff/approvals/index` (domains/04-booking/ui.md §2.5, teks & pola D-122): filter dokter/cabang/tanggal,
 * grup "Sesi hari ini/berjalan" + alert warning (design/04-components/02-cards-alerts-badges.md §3), tabel design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + daftar dua baris ponsel (design/03-layout-navigation.md §6),
 * sheet detail design/04-components/05-overlays-feedback.md §2, dialog tolak design/04-components/05-overlays-feedback.md §1 + design/05-ux-writing.md §8, toast D-120, badge sidebar "Persetujuan N"
 * design/03-layout-navigation-sidebar.md §2.1; kontrak D-120/D-121 (domains/04-booking/backend.md §1 dan §5). Waktu nyata: browser tidak memakai travelTo.
 */
const APPROVAL_SHEET = '[data-test="approval-sheet"]';
const REJECT_DIALOG = '[data-test="reject-dialog"]';
// Dialog setujui berisi pilihan Kirim WhatsApp (D-847): terbuka, animasi selesai, dan pratinjau penerima sudah dimuat.
const APPROVAL_WHATSAPP_DIALOG_SETTLED = '() => { const dialogs = document.querySelectorAll(\'[data-test="whatsapp-send-dialog"]\'); if (dialogs.length !== 1) { return false; } const dialog = dialogs[0]; return dialog.dataset.state === "open" && dialog.querySelector(\'[data-test="whatsapp-recipients-loading"]\') === null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';
// D-291, D-294: rentang "1–10 dari N" di baris bawah tabel; tombol paginasi di `approval-pagination`.
const APPROVAL_RANGE = '[data-test="approval-pagination"] [data-slot="pagination-range"]';

/** Dokter pemilik praktik di satu cabang WIB. */
function approvalDoctor(string $branchName = 'Cabang Cempaka'): User
{
    $owner = User::factory()->doctor()->withCurrentConsent()->create();
    $owner->doctor->update(['display_name' => 'drg. Heidi Mariska']);
    $branch = Branch::factory()->create(['name' => $branchName, 'timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $owner->doctor->id, 'branch_id' => $branch->id]);
    test()->actingAs($owner);

    return $owner;
}

/** Sesi pada praktik pertama pemilik; jam UTC (WIB = UTC+7). */
function approvalSession(User $owner, string $startsAt = '2036-11-10 01:00:00', string $endsAt = '2036-11-10 01:30:00', array $attributes = []): AppointmentSession
{
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->firstOrFail();

    return AppointmentSession::factory()->create([
        'doctor_id' => $practice->doctor_id, 'branch_id' => $practice->branch_id,
        'starts_at' => $startsAt, 'ends_at' => $endsAt, 'capacity' => 5, ...$attributes,
    ]);
}

/** Sesi yang sedang berjalan (is_priority, boleh disetujui). */
function runningApprovalSession(User $owner): AppointmentSession
{
    $now = CarbonImmutable::now('UTC');

    return approvalSession($owner, $now->subMinutes(10)->format('Y-m-d H:i:s'), $now->addMinutes(50)->format('Y-m-d H:i:s'));
}

/** Pendaftaran PendingApproval atas nama pasien; created_at tetap agar kolom "Diajukan" pasti. */
function pendingApproval(AppointmentSession $session, string $name, string $rm, string $createdAt = '2036-11-01 02:15:00'): Appointment
{
    $appointment = Appointment::factory()->create([
        'patient_id' => Patient::factory()->create(['name' => $name, 'medical_record_number' => $rm])->id,
        'appointment_session_id' => $session->id,
    ]);
    $appointment->forceFill(['created_at' => $createdAt])->save();

    return $appointment;
}

function approvalPage(string $query = '', int $width = 1440): mixed
{
    return visit('/staff/approvals'.$query)->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
}

function approvalHorizontalScroll(): string
{
    return '() => document.documentElement.scrollWidth > window.innerWidth';
}

it('D-121, D-122, D-291, D-292: filter dokter, cabang, dan tanggal (popover kalender) langsung diterapkan lewat URL; "Hapus tanggal" kembali ke semua', function () {
    $owner = approvalDoctor();
    $practice = DoctorBranch::query()->where('doctor_id', $owner->doctor->id)->sole();
    $kept = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00001');
    $other = pendingApproval(approvalSession($owner, '2036-11-12 01:00:00', '2036-11-12 01:30:00'), 'Budi Santoso', 'RM-2036-00002');

    // D-292: kalender popover dibuka pada bulan tanggal yang berlaku, jadi halaman dibuka dengan tanggal di bulan fixture.
    $page = approvalPage('?date=2036-11-12')
        ->assertSeeIn('#filter-date', 'Tanggal: 12 Nov 2036')
        ->assertPresent("@approval-{$other->id}")
        ->assertMissing("@approval-{$kept->id}")
        ->click('#filter-doctor')
        ->click('[role="option"]:has-text("drg. Heidi Mariska")')
        ->assertQueryStringHas('doctor_id', (string) $owner->doctor->id)
        ->assertSeeIn('#filter-doctor', 'Dokter: drg. Heidi Mariska')
        ->click('#filter-branch')
        ->click('[role="option"]:has-text("Cabang Cempaka")')
        ->assertQueryStringHas('branch_id', (string) $practice->branch_id)
        ->assertQueryStringHas('date', '2036-11-12')
        ->click('#filter-date')
        ->click('[data-test="approval-filter-date-popover"] td[data-day="2036-11-10"] button')
        ->assertQueryStringHas('date', '2036-11-10')
        ->assertQueryStringHas('doctor_id', (string) $owner->doctor->id)
        ->assertSeeIn('#filter-date', 'Tanggal: 10 Nov 2036')
        ->assertSeeIn(APPROVAL_RANGE, '1–1 dari 1')
        ->assertPresent("@approval-{$kept->id}")
        ->assertMissing("@approval-{$other->id}");

    $page->click('#filter-date')
        ->click('[data-test="approval-filter-date-popover"] button:has-text("Hapus tanggal")')
        ->assertQueryStringMissing('date')
        ->assertQueryStringHas('branch_id', (string) $practice->branch_id)
        ->assertSeeIn('#filter-date', 'Tanggal: Semua tanggal')
        ->assertSeeIn(APPROVAL_RANGE, '1–2 dari 2');
});

it('BOOK-14, D-122: klik baris membuka sheet detail dan tautan "Lihat detail" membuka detail pendaftaran', function () {
    $owner = approvalDoctor();
    $session = approvalSession($owner);
    $appointment = pendingApproval($session, 'Siti Aminah', 'RM-2036-00007');
    Appointment::factory()->registered()->create(['appointment_session_id' => $session->id]);
    AppointmentEvent::factory()->create(['appointment_id' => $appointment->id, 'occurred_at' => '2036-11-01 02:15:00']);

    // Isi sheet (pasien, sesi, sisa kuota, riwayat, aksi, href tautan) dibuktikan Vitest `approval-sheet.test.tsx` [D-402].
    approvalPage()
        ->click("[data-test=\"approval-{$appointment->id}\"] td:nth-child(3)")
        ->assertPresent(APPROVAL_SHEET)
        ->assertSeeIn(APPROVAL_SHEET.' h2', 'Siti Aminah')
        // MT-T4.6-03 [D-142 butir 6]: tautan "Lihat detail" ke detail pendaftaran petugas.
        ->click('@approval-sheet-detail-link')
        ->assertPathIs("/staff/appointments/{$appointment->id}")
        ->assertScript("document.querySelector('main h1').textContent", 'Pendaftaran '.$appointment->reference_number);
});

it('BOOK-14, D-120, D-122: Setujui di sheet menyimpan, toast menyebut nama dan nomor antrean, daftar dan badge diperbarui', function () {
    $owner = approvalDoctor();
    $session = runningApprovalSession($owner);
    $appointment = pendingApproval($session, 'Siti Aminah', 'RM-2036-00007');
    $remaining = pendingApproval($session, 'Budi Santoso', 'RM-2036-00008');

    $page = approvalPage()
        ->assertSeeIn('@nav-approvals-badge', '2')
        ->click("@view-approval-{$appointment->id}")
        ->assertPresent(APPROVAL_SHEET)
        ->click('@sheet-approve-button')
        // D-847: Setujui membuka dialog Kirim WhatsApp lebih dulu; bawaan Kirim.
        ->assertScript(APPROVAL_WHATSAPP_DIALOG_SETTLED)
        ->click('@whatsapp-send-confirm')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Siti Aminah disetujui. Nomor antrean 1.')
        ->assertMissing(APPROVAL_SHEET)
        ->assertMissing("@approval-{$appointment->id}")
        ->assertPresent("@approval-{$remaining->id}")
        ->assertSeeIn('@nav-approvals-badge', '1');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Registered)
        ->and($appointment->fresh()->queue_number)->toBe(1);
});

it('BOOK-14, D-120, D-122, design/04-components/05-overlays-feedback.md §1: Tolak membuka dialog alasan wajib; galat di bawah field; sukses toast dan tersimpan', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00007');

    $page = approvalPage()->click("@view-approval-{$appointment->id}")->assertPresent(APPROVAL_SHEET);

    // Warna terhitung "Tolak" = token --danger-foreground (bukan nama kelas) dan berbeda dari "Setujui" [D-404].
    $page->assertScript(textColorIsDangerForeground('[data-test="sheet-reject-button"]'), true);
    expect($page->script('() => getComputedStyle(document.querySelector(\'[data-test="sheet-reject-button"]\')).color'))
        ->not->toBe($page->script('() => getComputedStyle(document.querySelector(\'[data-test="sheet-approve-button"]\')).color'));

    $page->click('@sheet-reject-button')
        ->assertPresent(REJECT_DIALOG)
        ->assertSeeIn(REJECT_DIALOG, 'Tolak pendaftaran Siti Aminah?')
        ->assertSeeIn(REJECT_DIALOG, 'Pasien akan menerima notifikasi beserta alasannya.')
        ->assertSeeIn('label[for="rejection_reason"]', 'Alasan penolakan')
        ->assertAttribute('#rejection_reason', 'maxlength', '255')
        ->assertSeeIn('@cancel-reject-button', 'Kembali')
        ->assertSeeIn('@confirm-reject-button', 'Tolak')
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-button')
        // D-847: "Jangan kirim" agar kolom alasan tanpa petunjuk WhatsApp (D-845); jalur Kirim diuji di test pop-up di bawah.
        ->click('@whatsapp-skip')
        ->click('@confirm-reject-button')
        ->assertSeeIn('#rejection_reason-error', 'Alasan penolakan wajib diisi.')
        ->assertAttribute('#rejection_reason', 'aria-invalid', 'true')
        ->assertAttribute('#rejection_reason', 'aria-describedby', 'rejection_reason-error')
        ->assertScript('document.activeElement.id', 'rejection_reason')
        ->assertMissing('[data-sonner-toast]');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::PendingApproval);

    $page->fill('#rejection_reason', 'Dokter berhalangan')
        ->click('@confirm-reject-button')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Siti Aminah ditolak.')
        ->assertMissing(REJECT_DIALOG)
        ->assertMissing(APPROVAL_SHEET)
        ->assertSeeIn('@approval-empty', 'Tidak ada pendaftaran yang menunggu persetujuan.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($appointment->fresh()->rejection_reason)->toBe('Dokter berhalangan');
});

it('D-120, D-122, design/04-components/01-buttons-forms.md §1: sesi ditutup — Setujui nonaktif di baris dan sheet dengan alasan terlihat; Tolak tetap ada', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner, attributes: ['state' => SessionState::Closed]), 'Siti Aminah', 'RM-2036-00007');

    approvalPage()
        ->assertAttribute("@approve-approval-{$appointment->id}", 'disabled', '')
        ->click("@view-approval-{$appointment->id}")
        ->assertPresent(APPROVAL_SHEET)
        ->assertAttribute('@sheet-approve-button', 'disabled', '')
        ->assertSeeIn('@sheet-approve-hint', 'Sesi sudah ditutup atau selesai. Pendaftaran ini hanya dapat ditolak.')
        ->assertSeeIn('@approval-sheet-session', 'Ditutup')
        ->assertPresent('@sheet-reject-button');
});

it('06-testing-pola-browser.md §Keyboard saja, D-114, design/04-components/05-overlays-feedback.md §1: keyboard — fokus terlihat, Enter membuka sheet, fokus terkurung, Esc kembali; dialog tolak fokus awal Kembali dan Esc kembali ke Tolak', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah', 'RM-2036-00007');

    $page = approvalPage();
    $page->script("() => document.querySelector('[data-test=\"view-approval-{$appointment->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->script("() => document.querySelector('[data-test=\"approve-approval-{$appointment->id}\"]').focus()");
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $page->keys("@view-approval-{$appointment->id}", ['Enter'])
        ->assertPresent(APPROVAL_SHEET)
        ->assertScript('document.querySelector(\'[data-test="approval-sheet"]\').contains(document.activeElement)', true);

    for ($i = 0; $i < 8; $i++) {
        $page->keys(APPROVAL_SHEET, ['Tab']);
        $page->assertScript('document.querySelector(\'[data-test="approval-sheet"]\').contains(document.activeElement)', true);
    }

    $page->script('() => document.querySelector(\'[data-test="sheet-reject-button"]\').focus()');
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@sheet-reject-button', ['Enter'])
        ->assertPresent(REJECT_DIALOG)
        ->assertScript('document.activeElement.dataset.test', 'cancel-reject-button')
        // Escape yang ditekan saat dialog masih beranimasi tidak menutupnya (D-111 b): tunggu animasi selesai.
        ->assertScript('document.querySelector(\'[data-test="reject-dialog"]\').getAnimations().length === 0', true)
        ->keys(REJECT_DIALOG, ['Escape'])
        ->assertMissing(REJECT_DIALOG)
        ->assertPresent(APPROVAL_SHEET)
        ->assertScript('document.activeElement.dataset.test', 'sheet-reject-button')
        ->assertScript('document.querySelector(\'[data-test="approval-sheet"]\').getAnimations().length === 0', true)
        ->keys(APPROVAL_SHEET, ['Escape'])
        ->assertMissing(APPROVAL_SHEET)
        ->assertScript('document.activeElement.dataset.test', "view-approval-{$appointment->id}");
});

it('design/04-components/03-tables-lists.md §Aksi baris, NFR-01: nama pasien panjang yang patah baris tidak menimpa No. RM di sel Pasien (390/768/1024/1440)', function () {
    $owner = approvalDoctor();
    $appointment = pendingApproval(approvalSession($owner), 'Siti Aminah Binti Abdullah Rahman', 'RM-2036-00007');

    $page = visit('/staff/approvals');

    foreach ([390, 768, 1024, 1440] as $width) {
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors()->assertPresent("@view-approval-{$appointment->id}");

        // Teks nama berada di dalam kotak tombolnya, dan kotak anak-anak sel Pasien tidak saling menimpa.
        expect($page->script("() => { const button = document.querySelector('[data-test=\"view-approval-{$appointment->id}\"]'); const text = document.createRange(); text.selectNodeContents(button); return Math.round(text.getBoundingClientRect().bottom) <= Math.round(button.getBoundingClientRect().bottom); }"))
            ->toBeTrue("lebar {$width}: teks nama di dalam tombol")
            ->and($page->script("() => { const cell = document.querySelector('[data-test=\"view-approval-{$appointment->id}\"]').closest('td'); const boxes = [...cell.children].map((child) => child.getBoundingClientRect()).sort((a, b) => a.top - b.top); return boxes.every((box, index) => index === 0 || Math.round(boxes[index - 1].bottom) <= Math.round(box.top)); }"))
            ->toBeTrue("lebar {$width}: anak sel Pasien tidak saling menimpa");
    }
});

it('NFR-01, design/03-layout-navigation.md §6, design/04-components/01-buttons-forms.md §1: tanpa scroll horizontal, satu h1, target sentuh, daftar dua baris di ponsel, sheet tanpa scroll horizontal', function () {
    $owner = approvalDoctor('Cabang Dengan Nama Yang Cukup Panjang Sekali Untuk Menguji Tata Letak');
    $running = pendingApproval(runningApprovalSession($owner), 'Siti Aminah Binti Abdullah Rahman', 'RM-2036-00007');
    $later = pendingApproval(approvalSession($owner), 'Budi Santoso', 'RM-2036-00008');

    $page = visit('/staff/approvals');

    foreach ([390, 768, 1440] as $width) {
        // refresh() memuat ulang halaman sehingga sheet yang terbuka di lebar sebelumnya tertutup lagi.
        $page->resize($width, 900)->refresh()->assertNoJavaScriptErrors();
        $heading = $width >= 1024 ? 'main h1' : '[data-test="app-top-bar"] h1';

        $page->assertScript("document.querySelector('{$heading}').textContent", 'Persetujuan pendaftaran')
            ->assertSeeIn("@approval-{$running->id}", 'Siti Aminah Binti Abdullah Rahman');
        expect($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}")
            ->and($page->script(approvalHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("filter-date").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script('() => Math.round(document.getElementById("filter-doctor").getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}")
            ->and($page->script("() => Math.round(document.querySelector('[data-test=\"approve-approval-{$later->id}\"]').getBoundingClientRect().height)"))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 32, "lebar {$width}")
            // Kolom aksi tidak terpotong lembar konten (design/04-components/03-tables-lists.md §Aksi baris: posisi tetap paling kanan).
            ->and($page->script("() => document.querySelector('[data-test=\"approve-approval-{$later->id}\"]').getBoundingClientRect().right <= document.querySelector('[data-test=\"approval-table\"]').parentElement.getBoundingClientRect().right"))
            ->toBeTrue("lebar {$width}")
            ->and($page->script('() => getComputedStyle(document.querySelector(\'[data-test="approval-table"] thead\')).position'))
            ->toBe($width < 768 ? 'absolute' : 'static', "lebar {$width}");

        if ($width < 768) {
            expect($page->script("() => document.querySelector('[data-test=\"approval-{$later->id}\"]').getBoundingClientRect().height"))
                ->toBeGreaterThanOrEqual(64, "lebar {$width}");
        }

        $page->click("@view-approval-{$running->id}")->assertPresent(APPROVAL_SHEET);
        expect($page->script(approvalHorizontalScroll()))->toBeFalse("lebar {$width}")
            ->and($page->script('() => Math.round(document.querySelector(\'[data-test="sheet-approve-button"]\').getBoundingClientRect().height)'))
            ->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width}");
    }
});

/** Pendaftaran menunggu milik anggota keluarga ber-HP dari akun Siti Aminah (contoh 1 spec pop-up, D-848). */
function pendingFamilyApproval(AppointmentSession $session, string $name, string $rm, string $memberPhone): Appointment
{
    $account = User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(['name' => 'Siti Aminah', 'phone' => '6281299990000']);
    $appointment = Appointment::factory()->create([
        'patient_id' => Patient::factory()->create([
            'name' => $name, 'medical_record_number' => $rm, 'phone' => $memberPhone,
            'account_user_id' => $account->id, 'relationship_to_account' => FamilyRelationship::Child,
        ])->id,
        'appointment_session_id' => $session->id,
    ]);
    $appointment->forceFill(['created_at' => '2036-11-01 02:15:00'])->save();

    return $appointment;
}

// Dialog tolak terbuka, animasi selesai, dan daftar penerima WhatsApp sudah dimuat (D-847).
const REJECT_WHATSAPP_SETTLED = '() => { const dialog = document.querySelector(\'[data-test="reject-dialog"]\'); return dialog !== null && dialog.dataset.state === "open" && dialog.querySelector(\'[data-test="whatsapp-recipients"]\') !== null && dialog.getAnimations({ subtree: true }).every((animation) => animation.playState !== "running"); }';

it('D-845, D-847, D-848, domains/09-notifications/ui.md §3.3: Tolak dengan Kirim — penerima anggota dan akun induk bernomor lokal utuh, petunjuk WhatsApp di bawah Alasan, pesan diantrekan ke dua nomor; tanpa gulir mendatar di 390/768/1440', function () {
    Queue::fake();
    $owner = approvalDoctor();
    $session = approvalSession($owner);
    $appointment = pendingFamilyApproval($session, 'Budi Santoso', 'RM-2036-00007', '6281234567890');
    $page = approvalPage();

    foreach ([390, 768, 1440] as $width) {
        $page->resize($width, 900)->click("@view-approval-{$appointment->id}")->assertPresent(APPROVAL_SHEET)
            ->click('@sheet-reject-button')
            ->assertScript(REJECT_WHATSAPP_SETTLED)
            ->assertSeeIn(REJECT_DIALOG.' legend', 'Pesan WhatsApp ke pasien')
            ->assertAttribute('@whatsapp-send', 'data-state', 'on')
            ->assertSeeIn("@whatsapp-recipient-{$appointment->id}", 'Budi Santoso · 0812 3456 7890 (anggota) · 0812 9999 0000 (akun Siti Aminah)')
            ->assertSeeIn("@whatsapp-recipient-{$appointment->id}", 'Penerima untuk Budi Santoso')
            ->assertSeeIn("[data-test=\"whatsapp-recipient-{$appointment->id}\"] [aria-checked=\"true\"]", 'Anggota dan akun induk')
            ->assertSeeIn('@whatsapp-reason-hint', 'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.')
            ->assertAttribute('#rejection_reason', 'aria-describedby', 'rejection_reason-whatsapp-hint')
            ->assertScript('document.activeElement.dataset.test', 'cancel-reject-button');
        expect($page->script(approvalHorizontalScroll()))->toBeFalse("dialog tolak, lebar {$width}");
        $page->keys(REJECT_DIALOG, ['Escape'])->assertMissing(REJECT_DIALOG)->keys(APPROVAL_SHEET, ['Escape'])->assertMissing(APPROVAL_SHEET);
    }

    $page->click("@view-approval-{$appointment->id}")->click('@sheet-reject-button')->assertScript(REJECT_WHATSAPP_SETTLED)
        ->fill('#rejection_reason', 'Dokter berhalangan')
        ->click('@confirm-reject-button')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Budi Santoso ditolak.');

    $messages = AppointmentWhatsappMessage::query()->where('appointment_id', $appointment->id)->orderBy('id')->get();
    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and($messages->pluck('recipient_role')->map->value->all())->toBe(['patient', 'account'])
        ->and($messages->pluck('reason')->unique()->all())->toBe(['Dokter berhalangan']);
});

it('D-845, D-847, D-856: Tolak dengan "Jangan kirim" — pilihan penerima dan petunjuk WhatsApp hilang, tidak ada pesan diantrekan', function () {
    Queue::fake();
    $owner = approvalDoctor();
    $appointment = pendingFamilyApproval(approvalSession($owner), 'Budi Santoso', 'RM-2036-00007', '6281234567890');

    approvalPage(width: 390)->click("@view-approval-{$appointment->id}")->click('@sheet-reject-button')
        ->assertScript(REJECT_WHATSAPP_SETTLED)
        ->assertPresent('@whatsapp-reason-hint')
        ->click('@whatsapp-skip')
        ->assertAttribute('@whatsapp-skip', 'data-state', 'on')
        ->assertMissing('@whatsapp-reason-hint')
        ->assertDontSeeIn(REJECT_DIALOG, 'Penerima untuk Budi Santoso')
        ->assertAttributeMissing('#rejection_reason', 'aria-describedby')
        ->fill('#rejection_reason', 'Dokter berhalangan')
        ->click('@confirm-reject-button')
        ->assertSeeIn('[data-sonner-toast]', 'Pendaftaran Budi Santoso ditolak.');

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Rejected)
        ->and(AppointmentWhatsappMessage::query()->where('appointment_id', $appointment->id)->exists())->toBeFalse();
    Queue::assertNothingPushed();
});
