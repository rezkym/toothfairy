<?php

use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Patient;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

const WAQ_URL = 'http://whatsapp.test:3001';
const WAQ_OTP = 'f1000000-0000-4000-8000-000000000001';
const WAQ_APPROVED = 'f1000000-0000-4000-8000-000000000002';
const WAQ_REJECTED = 'f1000000-0000-4000-8000-000000000003';
const WAQ_FAILED = 'f1000000-0000-4000-8000-000000000004';
const WAQ_DISCONNECTED_ID = 'f1000000-0000-4000-8000-000000000005';
const WAQ_WAITING_TABLE = '[data-test="whatsapp-queue-table"]';
const WAQ_FAILED_TABLE = '[data-test="whatsapp-failed-table"]';
const WAQ_SEND_NOW = '[aria-label="Kirim sekarang pesan Budi Santoso"]';
const WAQ_RESEND = 'whatsapp-resend-'.WAQ_FAILED;
const WAQ_DIALOG = '[role="dialog"]';
const WAQ_DIALOG_SETTLED = <<<'JS'
() => {
    const dialog = document.querySelector('[role="dialog"][data-state="open"]');
    return Boolean(dialog && dialog.getAnimations({subtree:true}).every(a => a.playState !== 'running'));
}
JS;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2036-11-10 10:00:00', 'UTC'));
    config([
        'clinic.timezone' => 'Asia/Jakarta',
        'services.whatsapp.url' => WAQ_URL,
        'services.whatsapp.secret' => 'rahasia-uji-browser-antrean',
    ]);
    Queue::fake();
    Http::preventStrayRequests();

    $scenario = WhatsappScenario::make();
    $scenario->appointment->update(['status' => 'rejected']);
    $failed = $scenario->link([
        'request_id' => WAQ_FAILED,
        'sender' => 'main',
        'reason' => 'Dokter berhalangan',
    ]);
    WhatsappDeliveryAttempt::factory()->create([
        'kind' => 'notification',
        'otp_challenge_id' => null,
        'request_id' => $failed->request_id,
        'attempt_number' => 3,
        'delivery_state' => 'failed',
        'created_at' => now()->subMinutes(5),
    ]);

    $solok = AppointmentWhatsappMessage::factory()->create([
        'request_id' => WAQ_APPROVED,
        'type' => 'approved',
        'sender' => 'main',
    ]);
    $solok->session->branch->update(['name' => 'Cabang Solok']);
    $solok->appointment->patient->update(['name' => 'Budi Santoso']);

    $branchSender = 'branch:'.$scenario->branch->id;
    $siti = Patient::factory()->create(['name' => 'Siti']);
    $rejected = Appointment::factory()->create([
        'patient_id' => $siti->id,
        'appointment_session_id' => $scenario->session->id,
        'status' => 'rejected',
    ]);
    $scenario->link([
        'request_id' => WAQ_REJECTED,
        'appointment_id' => $rejected->id,
        'appointment_status' => $rejected->status,
        'sender' => $branchSender,
    ]);

    $this->waqUnavailable = false;
    $this->waqApprovedState = 'queued';
    Http::fake([
        WAQ_URL.'/internal/sessions' => fn () => $this->waqUnavailable
            ? Http::failedConnection()
            : whatsappSessionsResponse([
                ['key' => 'main', 'connection' => 'connected', 'account' => ['phone' => '6289876543210', 'name' => 'Klinik Edrizal'], 'last_connected_at' => '2036-11-10T09:00:00.000Z'],
                ['key' => $branchSender, 'connection' => 'disconnected', 'account' => null, 'last_connected_at' => null],
            ]),
        WAQ_URL.'/internal/queue?sender=main' => fn () => Http::response([
            'messages' => [waqRow(WAQ_OTP, 'main'), waqRow(WAQ_APPROVED, 'main', 1, $this->waqApprovedState)],
        ]),
        WAQ_URL.'/internal/queue?sender='.rawurlencode($branchSender) => Http::response([
            'messages' => [waqRow(WAQ_REJECTED, $branchSender)],
        ]),
        WAQ_URL.'/internal/messages/'.WAQ_APPROVED.'/send-now' => Http::response([
            'request_id' => WAQ_APPROVED,
            'state' => 'queued',
            'scheduled_at' => '2036-11-10T10:00:00.000Z',
        ]),
    ]);
    $this->waqBranch = $scenario->branch;
    $this->waqScenario = $scenario;
    $this->actingAs(User::factory()->withCurrentConsent()->create(['name' => 'Andi'])->assignRole('superadmin'));
});

function waqRow(string $id, string $sender, int $attempt = 0, string $state = 'queued'): array
{
    return [
        'request_id' => $id,
        'kind' => $id === WAQ_OTP ? 'otp' : 'notification',
        'sender' => $sender,
        'state' => $state,
        'attempt' => $attempt,
        'scheduled_at' => '2036-11-10T10:00:12.000Z',
    ];
}

it('D-907, D-913: Superadmin membuka tiga baris antrean dari WhatsApp dan menu tetap aktif', function () {
    $page = visit('/admin/whatsapp')->resize(1440, 900)->refresh()
        ->assertPresent('@whatsapp-queue-link')->click('@whatsapp-queue-link')
        ->assertPathIs('/admin/whatsapp/queue')
        ->assertAttribute('@nav-admin-whatsapp', 'data-active', 'true')
        ->assertScript('() => {
            const heading = document.querySelector("main h1");
            return heading?.offsetParent ? heading.textContent : null;
        }', 'Antrean pesan WhatsApp')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(1)', 'Kode OTP')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(1)', 'Dalam antrean')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(1)', 'ke-1')
        ->assertMissing(WAQ_WAITING_TABLE.' tbody tr:nth-child(1) button')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(2)', 'Budi Santoso')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(2)', '0812••••7890')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(2)', 'Cabang Solok')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(3)', 'Siti')
        ->assertSeeIn(WAQ_WAITING_TABLE.' tbody tr:nth-child(3)', 'menunggu WhatsApp tersambung')
        ->assertPresent('[aria-label="Kirim sekarang pesan Siti"]')
        ->assertNoJavaScriptErrors();
    expect($page->script('() => document.querySelectorAll('.json_encode(WAQ_WAITING_TABLE.' tbody tr').').length'))->toBe(3);
});

it('D-913: Kirim sekarang memajukan pesan dan menampilkan toast server', function () {
    visit('/admin/whatsapp/queue')
        ->assertPresent(WAQ_SEND_NOW)
        ->click(WAQ_SEND_NOW)
        ->assertSee('Pesan WhatsApp untuk Budi Santoso dimajukan ke depan antrean.')
        ->assertPathIs('/admin/whatsapp/queue')
        ->assertNoJavaScriptErrors();
});

it('D-913: Kirim ulang lewat keyboard, Esc memulihkan fokus dan kirim menampilkan toast server', function () {
    $page = visit('/admin/whatsapp/queue')->resize(390, 900)->refresh()
        ->assertPresent('@'.WAQ_RESEND);
    tabUntilFocused($page, WAQ_RESEND);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertScript(WAQ_DIALOG_SETTLED, true)
        ->assertSeeIn(WAQ_DIALOG, 'Kirim ulang pesan ke Budi Santoso?')
        ->assertScript('document.activeElement.textContent', 'Kembali')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Escape'])
        ->assertMissing(WAQ_DIALOG)
        ->assertScript('document.activeElement.dataset.test', WAQ_RESEND)
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING)
        ->keys('html > body', ['Enter'])
        ->assertScript(WAQ_DIALOG_SETTLED, true)
        ->click(WAQ_DIALOG.' button[data-variant="default"]')
        ->assertSee('Pesan WhatsApp untuk Budi Santoso disusun ulang dan dimasukkan ke antrean.')
        ->assertMissing(WAQ_DIALOG)
        ->assertNoJavaScriptErrors();
});

it('D-902, D-907: Admin cabang Padang membuka antrean tanpa OTP dan Cabang Solok', function () {
    $this->actingAs(User::factory()->withCurrentConsent()->adminOf($this->waqBranch)->create(['name' => 'Rina']));
    visit('/admin/whatsapp')->assertPresent('@whatsapp-queue-link')->click('@whatsapp-queue-link')
        ->assertPathIs('/admin/whatsapp/queue')
        ->assertSeeIn(WAQ_WAITING_TABLE, 'Cabang Padang')
        ->assertSeeIn(WAQ_FAILED_TABLE, 'Cabang Padang')
        ->assertDontSee('Kode OTP')
        ->assertDontSee('Cabang Solok')
        ->assertNoJavaScriptErrors();
});

it('D-907, D-913, NFR-01: empat lebar tanpa gulir halaman dan target aksi 44 px di ponsel', function () {
    $page = visit('/admin/whatsapp/queue');
    foreach ([390, 768, 1024, 1440] as $width) {
        $page->resize($width, 900)->refresh()
            ->assertPresent(WAQ_WAITING_TABLE)
            ->assertPresent(WAQ_FAILED_TABLE)
            ->assertScript('document.fonts.status', 'loaded')
            ->assertNoJavaScriptErrors();
        expect($page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'))
            ->toBeTrue("lebar {$width}");

        $heights = $page->script(<<<'JS'
() => [...document.querySelectorAll('[data-test="whatsapp-queue-table"] tbody button, [data-test="whatsapp-failed-table"] tbody button')]
    .map(button => Math.round(button.getBoundingClientRect().height))
JS);
        expect($heights)->toBe(array_fill(0, 3, $width < 768 ? 44 : 32), "lebar {$width}");
    }
});

it('D-911: layanan gagal menyisakan tabel gagal dan jalan muat ulang', function () {
    $this->waqUnavailable = true;
    visit('/admin/whatsapp/queue')
        ->assertSeeIn('main [role="alert"]', 'Layanan WhatsApp tidak dapat dihubungi.')
        ->assertMissing(WAQ_WAITING_TABLE)
        ->assertSeeIn(WAQ_FAILED_TABLE, 'Budi Santoso')
        ->assertPresent('@whatsapp-queue-reload')
        ->assertNoJavaScriptErrors();
});

it('D-907, D-914: tombol baris terlihat utuh di dalam bingkai tabel tanpa gulir pada 768, 1024, 1280, dan 1440', function (string $role) {
    $this->waqBranch->update(['name' => 'Tangerang Selatan']);
    if ($role === 'admin') {
        $this->actingAs(User::factory()->withCurrentConsent()->adminOf($this->waqBranch)->create(['name' => 'Rina']));
    }
    $page = visit('/admin/whatsapp/queue');
    foreach ([768, 1024, 1280, 1440] as $width) {
        $page->resize($width, 900)->refresh()
            ->assertPresent(WAQ_WAITING_TABLE)
            ->assertPresent(WAQ_FAILED_TABLE)
            ->assertScript('document.fonts.status', 'loaded')
            ->assertNoJavaScriptErrors();

        $frames = $page->script(<<<'JS'
() => ['whatsapp-queue-table', 'whatsapp-failed-table'].map(id => {
    const table = document.querySelector(`[data-test="${id}"]`);
    const frame = table.closest('[data-slot="table-frame"]') ?? table.parentElement.closest('[data-slot="table-frame"]');
    const right = frame.getBoundingClientRect().right;
    const buttons = [...table.querySelectorAll('tbody button')];
    return {
        id,
        buttons: buttons.length,
        outside: buttons.filter(button => button.getBoundingClientRect().right > right + 0.5).length,
        scrollLeft: frame.scrollLeft,
        overflow: frame.scrollWidth - frame.clientWidth,
    };
})
JS);
        foreach ($frames as $frame) {
            expect($frame['buttons'])->toBeGreaterThan(0, "{$role} {$frame['id']} lebar {$width}");
            expect($frame['outside'])->toBe(0, "{$role} {$frame['id']} tombol di luar bingkai, lebar {$width}");
            expect($frame['scrollLeft'])->toBe(0, "{$role} {$frame['id']} scrollLeft, lebar {$width}");
            expect($frame['overflow'])->toBeLessThanOrEqual(0, "{$role} {$frame['id']} scrollWidth > clientWidth, lebar {$width}");
        }
    }
})->with(['superadmin', 'admin']);

const WAQ_LONG_NAME = 'Muhammad Rizky Pratama Saputra';
const WAQ_DISCONNECTED = 'WhatsApp terputus';
const WAQ_PHONE_LINES = <<<'JS'
() => ['whatsapp-queue-table', 'whatsapp-failed-table'].map(id => {
    const table = document.querySelector(`[data-test="${id}"]`);
    const overlap = (a, b) => a.left < b.right - 0.5 && b.left < a.right - 0.5 && a.top < b.bottom - 0.5 && b.top < a.bottom - 0.5;
    return {
        id,
        lines: [...table.querySelectorAll('tbody tr p')]
            .filter(p => p.textContent.startsWith('Nomor'))
            .map(p => {
                const [label, value] = p.querySelectorAll('span');
                const a = label.getBoundingClientRect();
                const b = value.getBoundingClientRect();
                const row = p.closest('tr');
                const cell = p.closest('td').getBoundingClientRect();
                return {
                    state: row.querySelector('[data-tone]').textContent.trim(),
                    label: label.textContent.trim(),
                    value: value.textContent.trim(),
                    sameLine: Math.abs(a.top - b.top) < a.height / 2,
                    outside: Math.max(a.right, b.right) > row.getBoundingClientRect().right + 0.5,
                    outsideCell: b.right > cell.right + 0.5 || value.scrollWidth > value.clientWidth + 0.5,
                    overlapsBadge: overlap(b, row.querySelector('[data-tone]').getBoundingClientRect()),
                };
            }),
    };
})
JS;

function waqLongNamesWithWidestBadges(object $test): void
{
    Patient::query()->update(['name' => WAQ_LONG_NAME]);
    // Daftar menunggu: "Sedang dikirim" (attempted). Daftar gagal: baris "Gagal" dan baris "WhatsApp terputus", dua state yang lolos scope failedFinalNotifications.
    $test->waqApprovedState = 'attempted';
    $patient = Patient::factory()->create(['name' => WAQ_LONG_NAME]);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_session_id' => $test->waqScenario->session->id,
        'status' => 'rejected',
    ]);
    $disconnected = $test->waqScenario->link([
        'request_id' => WAQ_DISCONNECTED_ID,
        'appointment_id' => $appointment->id,
        'appointment_status' => $appointment->status,
        'sender' => 'main',
    ]);
    WhatsappDeliveryAttempt::factory()->create([
        'kind' => 'notification',
        'otp_challenge_id' => null,
        'request_id' => $disconnected->request_id,
        'attempt_number' => 2,
        'delivery_state' => 'connection_disconnected',
        'created_at' => now()->subMinutes(6),
    ]);
}

it('D-914: di 390 px label "Nomor:" dan nilainya satu baris, kecuali baris "WhatsApp terputus" yang tetap utuh', function () {
    waqLongNamesWithWidestBadges($this);
    $page = visit('/admin/whatsapp/queue')->resize(390, 900)->refresh()
        ->assertPresent(WAQ_WAITING_TABLE)
        ->assertPresent(WAQ_FAILED_TABLE)
        ->assertSeeIn(WAQ_WAITING_TABLE, 'Sedang dikirim')
        ->assertSeeIn(WAQ_FAILED_TABLE, WAQ_DISCONNECTED)
        ->assertScript('document.fonts.status', 'loaded')
        ->assertNoJavaScriptErrors();
    expect($page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'))->toBeTrue('halaman tidak bergulir mendatar di 390 px');

    $states = [];
    foreach ($page->script(WAQ_PHONE_LINES) as $table) {
        expect($table['lines'])->not->toBeEmpty("{$table['id']} ada nomor");
        foreach ($table['lines'] as $line) {
            $states[$table['id']][] = $line['state'];
            expect($line['label'])->toBe('Nomor:', "{$table['id']} label");
            expect($line['value'])->toBe('0812••••7890', "{$table['id']} nilai");
            expect($line['outsideCell'])->toBeFalse("{$table['id']} {$line['state']} nilai utuh di dalam sel");
            expect($line['overlapsBadge'])->toBeFalse("{$table['id']} {$line['state']} nilai tidak menimpa badge");
            if ($line['state'] !== WAQ_DISCONNECTED) {
                expect($line['sameLine'])->toBeTrue("{$table['id']} {$line['state']} label dan nilai satu baris di 390 px");
            }
        }
    }
    expect($states['whatsapp-queue-table'])->toContain('Sedang dikirim');
    expect($states['whatsapp-failed-table'])->toContain('Gagal')->toContain(WAQ_DISCONNECTED);
});

it('D-914: di 320 px halaman tidak bergulir mendatar dan nomor tidak keluar dari kartu', function () {
    waqLongNamesWithWidestBadges($this);
    $page = visit('/admin/whatsapp/queue')->resize(320, 900)->refresh()
        ->assertPresent(WAQ_WAITING_TABLE)
        ->assertPresent(WAQ_FAILED_TABLE)
        ->assertScript('document.fonts.status', 'loaded')
        ->assertNoJavaScriptErrors();

    expect($page->script('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth'))->toBeTrue('halaman tidak bergulir mendatar di 320 px');
    foreach ($page->script(WAQ_PHONE_LINES) as $table) {
        expect($table['lines'])->not->toBeEmpty("{$table['id']} ada nomor");
        foreach ($table['lines'] as $line) {
            expect($line['value'])->toBe('0812••••7890', "{$table['id']} nilai tidak terpotong");
            expect($line['outside'])->toBeFalse("{$table['id']} nomor di dalam kartu di 320 px");
        }
    }
});

const WAQ_NOT_SENT_SAME = 'f1000000-0000-4000-8000-000000000006';
const WAQ_NOT_SENT_PHONE = 'f1000000-0000-4000-8000-000000000007';
const WAQ_REASON_SAME = 'Jadwal mundur sudah berubah';
const WAQ_REASON_PHONE = 'Nomor tujuan sudah berubah';

/**
 * Satu pesan pemberitahuan yang ditutup layanan karena jawaban "tidak boleh" (D-969), untuk pasien dan pendaftaran sendiri.
 * Sesinya baru dan belum selesai (11.00 UTC), supaya jenis Disetujui tidak ditolak `session_passed` dan baris lama tidak berubah.
 */
function waqNotSentMessage(object $test, string $requestId, string $patientName, string $type, string $status, string $code): void
{
    $session = $test->waqLaterSession ??= AppointmentSession::factory()->create([
        'doctor_id' => $test->waqScenario->doctor->id,
        'branch_id' => $test->waqScenario->branch->id,
        'starts_at' => '2036-11-10 11:00:00',
        'ends_at' => '2036-11-10 11:30:00',
    ]);
    $patient = Patient::factory()->create(['name' => $patientName]);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'appointment_session_id' => $session->id,
        'status' => $status,
    ]);
    $link = $test->waqScenario->link([
        'request_id' => $requestId,
        'appointment_id' => $appointment->id,
        'appointment_session_id' => $session->id,
        'session_starts_at' => $session->starts_at,
        'session_ends_at' => $session->ends_at,
        'appointment_status' => $appointment->status,
        'type' => $type,
        'sender' => 'main',
    ]);
    WhatsappDeliveryAttempt::factory()->create([
        'kind' => 'notification',
        'otp_challenge_id' => null,
        'request_id' => $link->request_id,
        'attempt_number' => 0,
        'delivery_state' => 'failed',
        'error_code' => $code,
        'created_at' => now()->subMinutes(3),
    ]);
}

function waqNotSentRows(object $test): void
{
    waqNotSentMessage($test, WAQ_NOT_SENT_SAME, 'Dewi Lestari', 'session_delayed', 'late', 'delay_changed');
    waqNotSentMessage($test, WAQ_NOT_SENT_PHONE, 'Joko Widodo', 'approved', 'registered', 'recipient_changed');
}

// Alasan tampil dua kali di DOM (catatan di bawah badge mulai md, baris rincian di ponsel); assertSeeIn menolak teks ganda.
// Membuktikan di lebar yang sedang dibuka: kedua salinan ada, dan tepat satu terlihat (salinan `display:none` tidak ikut dihitung).
function waqReasonVisibleOnce(string $text): string
{
    return '() => {
        const copies = [...document.querySelectorAll(\'[data-test="whatsapp-failed-table"] tbody tr *\')]
            .filter(el => el.children.length === 0 && el.textContent.trim() === '.json_encode($text).');
        return copies.length === 2 && copies.filter(el => el.getClientRects().length > 0).length === 1;
    }';
}

const WAQ_NOT_SENT_LAYOUT = <<<'JS'
() => {
    const table = document.querySelector('[data-test="whatsapp-failed-table"]');
    const frame = table.closest('[data-slot="table-frame"]') ?? table.parentElement.closest('[data-slot="table-frame"]');
    const frameRight = frame.getBoundingClientRect().right;
    const labels = [...table.querySelectorAll('tbody span.md\\:hidden')].filter(span => span.textContent.trim() === 'Alasan:');
    return {
        labels: labels.length,
        visible: labels.filter(span => getComputedStyle(span).display !== 'none').length,
        pageScroll: document.documentElement.scrollWidth > document.documentElement.clientWidth,
        frameOverflow: frame.scrollWidth - frame.clientWidth,
        outside: [...table.querySelectorAll('tbody td *')].filter(el => el.getClientRects().length > 0 && el.getBoundingClientRect().right > frameRight + 0.5).length,
        tones: Object.fromEntries([...table.querySelectorAll('tbody [data-tone]')].map(badge => [badge.closest('tr').textContent.includes('Dewi') ? 'dewi' : (badge.closest('tr').textContent.includes('Joko') ? 'joko' : 'budi'), badge.dataset.tone])),
    };
}
JS;

it('D-969, D-972: baris "Tidak dikirim" menampilkan alasan, "Alasan:" hanya di ponsel, dan sel tetap di dalam bingkai di empat lebar', function () {
    waqNotSentRows($this);
    $page = visit('/admin/whatsapp/queue');
    foreach ([390, 768, 1024, 1440] as $width) {
        $page->resize($width, 900)->refresh()
            ->assertPresent(WAQ_FAILED_TABLE)
            ->assertScript(waqReasonVisibleOnce(WAQ_REASON_SAME), true)
            ->assertScript(waqReasonVisibleOnce(WAQ_REASON_PHONE), true)
            ->assertScript('document.fonts.status', 'loaded')
            ->assertNoJavaScriptErrors();

        $layout = $page->script(WAQ_NOT_SENT_LAYOUT);
        expect($layout['labels'])->toBe(2, "lebar {$width} dua label Alasan:");
        expect($layout['visible'])->toBe($width < 768 ? 2 : 0, "lebar {$width} label Alasan: terlihat hanya di ponsel");
        expect($layout['pageScroll'])->toBeFalse("lebar {$width} halaman tidak bergulir mendatar");
        expect($layout['frameOverflow'])->toBeLessThanOrEqual(0, "lebar {$width} bingkai tabel tidak bergulir");
        expect($layout['outside'])->toBe(0, "lebar {$width} sel di dalam bingkai tabel");
        ksort($layout['tones']);
        expect($layout['tones'])->toBe(['budi' => 'danger', 'dewi' => 'neutral', 'joko' => 'neutral'], "lebar {$width} nada badge");

        $actions = $page->script(<<<'JS'
() => [...document.querySelectorAll('[data-test="whatsapp-failed-table"] tbody tr')].map(row => ({
    patient: ['Dewi', 'Joko', 'Budi'].find(name => row.textContent.includes(name)),
    buttons: row.querySelectorAll('button').length,
    action: row.querySelector('td:last-child').textContent.trim(),
}))
JS);
        $byPatient = array_column($actions, null, 'patient');
        expect($byPatient['Dewi'])->toMatchArray(['buttons' => 0, 'action' => '—'], "lebar {$width} Aksi Dewi");
        expect($byPatient['Joko']['buttons'])->toBe(1, "lebar {$width} Kirim ulang Joko");
        expect($byPatient['Budi']['buttons'])->toBe(1, "lebar {$width} Kirim ulang Budi");
    }
});

it('D-969: keyboard melewati baris "Tidak dikirim" tanpa berhenti di "—" dan berhenti di Kirim ulang baris lain', function () {
    waqNotSentRows($this);
    $page = visit('/admin/whatsapp/queue')->resize(1440, 900)->refresh()
        ->assertPresent(WAQ_FAILED_TABLE)
        ->assertScript(waqReasonVisibleOnce(WAQ_REASON_SAME), true);
    tabUntilFocused($page, 'whatsapp-resend-'.WAQ_NOT_SENT_PHONE);
    $page->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);

    $stops = [];
    $page->script('() => document.activeElement.blur()');
    for ($presses = 0; $presses < 60; $presses++) {
        $page->keys('html > body', ['Tab']);
        $stops[] = $page->script(<<<'JS'
() => {
    const row = document.activeElement.closest('[data-test="whatsapp-failed-table"] tbody tr');
    return row ? { row: ['Dewi', 'Joko', 'Budi'].find(name => row.textContent.includes(name)), test: document.activeElement.dataset.test ?? null } : null;
}
JS);
    }
    $inFailedTable = array_values(array_filter($stops));
    expect(in_array('Dewi', array_column($inFailedTable, 'row'), true))->toBeFalse('fokus tidak berhenti di baris tanpa aksi');
    expect(array_column($inFailedTable, 'test'))->toContain('whatsapp-resend-'.WAQ_NOT_SENT_PHONE)->toContain(WAQ_RESEND);
});

const WAQ_NOT_SENT_PHONE_LAYOUT = <<<'JS'
() => [...document.querySelectorAll('[data-test="whatsapp-failed-table"] tbody tr')]
    .filter(row => row.querySelector('[data-tone]').textContent.trim() === 'Tidak dikirim')
    .map(row => {
        const phone = [...row.querySelectorAll('p')].find(p => p.textContent.startsWith('Nomor'));
        const name = phone.previousElementSibling;
        const [label, value] = phone.querySelectorAll('span');
        const a = label.getBoundingClientRect();
        const b = value.getBoundingClientRect();
        const reasonLabel = [...row.querySelectorAll('span')].find(span => span.textContent.trim() === 'Alasan:' && getComputedStyle(span).display !== 'none');
        const reason = reasonLabel.closest('p');
        const card = row.getBoundingClientRect();
        const cabang = [...row.querySelectorAll('td')].find(td => td.textContent.startsWith('Cabang:')).getBoundingClientRect();
        const lineHeight = parseFloat(getComputedStyle(name).lineHeight);
        return {
            name: name.textContent.trim(),
            nameLines: Math.round(name.getBoundingClientRect().height / lineHeight),
            phoneSameLine: Math.abs(a.top - b.top) < a.height / 2,
            valueLines: Math.round(b.height / parseFloat(getComputedStyle(value).lineHeight)),
            reasonBelowDetails: reason.getBoundingClientRect().top >= cabang.bottom - 0.5,
            reasonWide: reason.getBoundingClientRect().width >= card.width * 0.8,
            reasonInsideCard: reason.getBoundingClientRect().right <= card.right + 0.5,
            statusCellHasReason: row.querySelector('[data-tone]').closest('td').textContent.includes('Alasan'),
        };
    })
JS;

it('D-973: di 390 px baris "Tidak dikirim" menjaga nama dan nomor satu baris dan menaruh "Alasan:" sebagai baris rincian di bawahnya', function () {
    waqNotSentRows($this);
    $page = visit('/admin/whatsapp/queue')->resize(390, 900)->refresh()
        ->assertPresent(WAQ_FAILED_TABLE)
        ->assertScript(waqReasonVisibleOnce(WAQ_REASON_SAME), true)
        ->assertScript('document.fonts.status', 'loaded')
        ->assertNoJavaScriptErrors();

    $rows = $page->script(WAQ_NOT_SENT_PHONE_LAYOUT);
    expect($rows)->toHaveCount(2);
    foreach ($rows as $row) {
        expect($row['nameLines'])->toBe(1, "{$row['name']} satu baris");
        expect($row['phoneSameLine'])->toBeTrue("{$row['name']} label dan nilai Nomor: satu baris");
        expect($row['valueLines'])->toBe(1, "{$row['name']} nilai Nomor: tidak pecah");
        expect($row['reasonBelowDetails'])->toBeTrue("{$row['name']} Alasan: di bawah rincian");
        expect($row['reasonWide'])->toBeTrue("{$row['name']} Alasan: selebar kartu");
        expect($row['reasonInsideCard'])->toBeTrue("{$row['name']} Alasan: di dalam kartu");
        expect($row['statusCellHasReason'])->toBeFalse("{$row['name']} sel Status ponsel hanya badge");
    }
});
