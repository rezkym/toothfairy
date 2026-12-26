<?php

use App\Enums\AppointmentStatus;
use App\Enums\SessionDelayReason;
use App\Models\AppointmentSession;
use Carbon\CarbonImmutable;

require_once __DIR__.'/AssistantCalendarHelpers.php';

beforeEach(fn () => calFreezeClock());

const CAL_WIDTH_TEXTS = [
    '16.00 · 5/5', '09.00–12.00 · 3/5', '09.00–12.00 · 12/20', 'Mundur 40 menit',
    '+4 lainnya', 'Daftarkan', '2 pasien · Belum disetujui', '+4', '40 menit',
    'Melewati jam praktik, 3 pasien belum dilayani', '3 belum dilayani', '3',
    '01.23–04.56 WIB · 78/90', '01.23–04.56 WITA · 78/90', '01.23–04.56 WIT · 78/90',
];

function calWidthTable(): array
{
    return json_decode(file_get_contents(resource_path('js/components/assistant-calendar/text-xs-glyph-px.json')), true, flags: JSON_THROW_ON_ERROR);
}

// Taksiran pada huruf dasar 16 px, seperti `estimateTextPx` di aplikasi.
function calWidthEstimate(array $table, string $text): float
{
    return ceil(array_sum(array_map(fn ($glyph) => $table[$glyph], mb_str_split($text))));
}

/**
 * Lebar tiap huruf (rata-rata 50 kali) dan tiap kalimat sesudah huruf termuat. Kalimat diukur langsung di bingkai kalender
 * (label, penanda) dan di dalam tombol di bingkai (kotak, tombol sesi, ringkasan).
 */
function calWidthMeasure(mixed $page, array $glyphs, array $texts): array
{
    $measure = <<<'JS'
    async () => {
        const glyphs = GLYPHS;
        const texts = TEXTS;
        const frame = document.querySelector('[data-test="calendar-frame"]');
        const addProbe = parent => {
            const span = document.createElement('span');
            span.className = 'text-xs font-medium tabular-nums';
            span.style.cssText = 'position:absolute;white-space:pre;width:max-content';
            parent.append(span);
            return span;
        };
        const probe = addProbe(frame);
        const button = document.createElement('button');
        button.type = 'button';
        frame.append(button);
        const buttonProbe = addProbe(button);
        const width = (text, target = probe) => {
            target.textContent = text;
            return target.getBoundingClientRect().width;
        };
        width('Mundur');
        await document.fonts.ready;
        const family = getComputedStyle(probe).fontFamily.split(',')[0].replaceAll('"','').trim();
        const loaded = [...document.fonts].some(face => face.family.replaceAll('"','') === family && face.status === 'loaded');
        const letters = glyphs.map(glyph => {
            const run = glyph.repeat(50);
            return (glyph === ' ' ? width('0'+run+'0')-width('00') : width(run))/50;
        });
        const sentences = {
            bingkai: texts.map(text => width(text)),
            tombol: texts.map(text => width(text, buttonProbe)),
        };
        probe.remove();
        button.remove();
        return { family, loaded, letters, sentences, root: getComputedStyle(document.documentElement).fontSize };
    }
    JS;

    return $page->script(strtr($measure, ['GLYPHS' => json_encode($glyphs), 'TEXTS' => json_encode($texts)]));
}

/** Berlaku sejak navigasi berikutnya, sebelum React mengukur kolom. */
function calWidthUseRootFont20(mixed $page): void
{
    calPlaywright($page, 'addInitScript', ['source' => <<<'JS'
        const observer = new MutationObserver(() => {
            if (!document.documentElement) return;
            document.documentElement.style.fontSize = '20px';
            observer.disconnect();
        });
        observer.observe(document, {childList:true});
        JS]);
}

// Vitest memeriksa rumus. Browser mengukur huruf asli serta ruang yang tersisa setelah tata letak.
it('D-1160 B1: tabel huruf dan kalimat sesuai Plus Jakarta Sans di kalender', function () {
    calFixture(['Sri Ayu' => AppointmentStatus::Registered]);
    $page = calPage()->assertPresent('@card-name');
    $table = calWidthTable();
    $result = calWidthMeasure($page, array_map('strval', array_keys($table)), CAL_WIDTH_TEXTS);
    expect($result['root'])->toBe('16px')->and($result['family'])->toBe('Plus Jakarta Sans Variable')->and($result['loaded'])->toBeTrue();

    $errors = [];
    foreach (array_keys($table) as $index => $glyph) {
        $actual = $result['letters'][$index];
        // Batas bawah: pembulatan ke atas 0,01 px, ditambah setengah satuan font (0,006 px) karena tabel memuat lebar terbesar dari Mac dan Linux.
        // Lebar browser beresolusi 1/64 px. Setelah dibagi 50, toleransi 0,001 px mencakup dua pembacaan untuk spasi.
        if ($actual > $table[$glyph] + 0.001 || $table[$glyph] - $actual > 0.016001) {
            $errors[] = "Huruf [{$glyph}] terukur {$actual}, tabel {$table[$glyph]}";
        }
    }
    foreach ($result['sentences'] as $place => $widths) {
        foreach (CAL_WIDTH_TEXTS as $index => $text) {
            $estimate = calWidthEstimate($table, $text);
            $actual = $widths[$index];
            if ($estimate < $actual || $estimate - $actual >= 2) {
                $errors[] = "{$text} di {$place} terukur {$actual}, taksiran {$estimate}";
            }
        }
    }
    expect($errors)->toBe([]);
});

// Tanpa `exact-glyphs`, test ini merah hanya di CI Linux: Chromium di sana membulatkan lebar tiap huruf ke piksel utuh, di macOS lebarnya pecahan.
it('D-1160 B1: kalimat pada huruf dasar 20 px tidak lebih lebar dari taksiran yang diskalakan', function () {
    calFixture(['Sri Ayu' => AppointmentStatus::Registered]);
    $page = calPage();
    calWidthUseRootFont20($page);
    $page = calPage(page: $page)->assertPresent('@card-name');
    $table = calWidthTable();
    $result = calWidthMeasure($page, [], CAL_WIDTH_TEXTS);
    expect($result['root'])->toBe('20px')->and($result['family'])->toBe('Plus Jakarta Sans Variable')->and($result['loaded'])->toBeTrue();

    $errors = [];
    foreach ($result['sentences'] as $place => $widths) {
        foreach (CAL_WIDTH_TEXTS as $index => $text) {
            $estimate = calWidthEstimate($table, $text) * 20 / 16;
            $actual = $widths[$index];
            if ($actual > $estimate) {
                $errors[] = "{$text} di {$place} terukur {$actual}, taksiran {$estimate}";
            }
        }
    }
    expect($errors)->toBe([]);
});

it('D-1160 B2: Hari 1440 tiga dokter, label dan penanda sesi beririsan terbaca utuh', function () {
    // Sebelum jam selesai agar penanda lewat jam praktik tidak ikut melipat label.
    $this->travelTo(CarbonImmutable::now('Asia/Jakarta')->setTime(11, 30));
    [$assistant, $doctor, $branch, $session] = calFixture([
        'Sri Ayu' => AppointmentStatus::Registered, 'Budi Santoso' => AppointmentStatus::Registered,
        'Dewi Lestari' => AppointmentStatus::Registered,
    ]);
    $start = CarbonImmutable::now('Asia/Jakarta')->setTime(9, 0)->utc();
    $session->forceFill([
        'starts_at' => $start, 'ends_at' => $start->addHours(3),
        'delay_minutes' => 40, 'delay_reason' => SessionDelayReason::DoctorLate,
        'delay_set_by_user_id' => $assistant->id, 'delay_set_at' => $start,
    ])->save();
    // Irisan disengaja untuk mereproduksi dua lajur pada data kalender lama.
    $other = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $start->addHour(), 'ends_at' => $start->addHours(4),
    ]);
    calAppointment($other, 'Rini Utami', AppointmentStatus::Registered, 1);
    calSecondDoctor($assistant, $branch, $session);
    calSecondDoctor($assistant, $branch, $session)->update(['display_name' => 'drg. Citra Putri']);
    $page = calPage()->assertPresent("@calendar-session-delay-{$session->id}");
    $page->assertMissing("@calendar-session-past-hours-{$session->id}");
    $result = $page->script(<<<JS
        async () => {
            await document.fonts.ready;
            const label = document.querySelector('[data-test="calendar-session-label-{$session->id}"]');
            const mark = document.querySelector('[data-test="calendar-session-delay-{$session->id}"]');
            return [label.textContent, label.scrollWidth <= label.clientWidth, mark.textContent, !!mark.querySelector('svg'), mark.scrollWidth <= mark.clientWidth];
        }
        JS);
    expect($result)->toBe(['09.00 · 3/5', true, '40 menit', true, true]);
});

it('D-1161 B3: huruf dasar 20 px menyisakan ruang nama di Hari dan Minggu', function () {
    [$assistant, $doctor, $branch, $session] = calFixture([
        'Budi Santoso' => AppointmentStatus::Registered, 'Sri Ayu' => AppointmentStatus::Registered,
        'Dewi Lestari' => AppointmentStatus::Registered, 'Rini Utami' => AppointmentStatus::Registered,
        'Rahmat Hidayat' => AppointmentStatus::Registered,
    ], 5, 30);
    calSecondDoctor($assistant, $branch, $session);
    $hour = AppointmentSession::factory()->create([
        'doctor_id' => $doctor->id, 'branch_id' => $branch->id, 'capacity' => 5,
        'starts_at' => $session->ends_at, 'ends_at' => $session->ends_at->addHour(),
    ]);
    $nina = calAppointment($hour, 'Nina Putri', AppointmentStatus::Registered, 1);
    $page = calPage();
    calWidthUseRootFont20($page);
    $errors = [];
    foreach (['/staff/dashboard', '/staff/dashboard?view=week'] as $url) {
        foreach ([390, 768, 1440] as $width) {
            $page = calPage($width, 900, $url, $page)->assertPresent(calCard($nina));
            $result = $page->script(<<<'JS'
                async () => {
                    await document.fonts.ready;
                    const root = document.documentElement;
                    const names = [...document.querySelectorAll('[data-test="card-name"]')].map(el => [el.textContent, el.getBoundingClientRect().width]);
                    return { names, font: getComputedStyle(root).fontSize, overflow: root.scrollWidth > innerWidth };
                }
                JS);
            expect($result['font'])->toBe('20px', "{$width} {$url}");
            if ($result['overflow']) {
                $errors[] = "{$width} {$url} halaman bergulir mendatar";
            }
            foreach ($result['names'] as [$name, $px]) {
                if ($px < 60) {
                    $errors[] = "{$width} {$url} {$name} hanya {$px} px";
                }
            }
        }
    }
    expect($errors)->toBe([]);
});

it('D-1162 D-1163 B4: urut ulang di Minggu 1440 menyorot Budi Santoso tanpa mendesak nama', function () {
    [, , , $session, $appointments] = calFixture([
        'Budi Santoso' => AppointmentStatus::Registered, 'Dewi Lestari' => AppointmentStatus::Registered,
        'Sri Ayu' => AppointmentStatus::Registered,
    ]);
    ['Budi Santoso' => $budi, 'Dewi Lestari' => $dewi, 'Sri Ayu' => $sri] = $appointments;
    $page = calPage(url: '/staff/dashboard?view=week')->assertPresent(calCard($budi));
    // Penjaga: urutan berubah, tetapi posisi dan ukuran setiap tempat di sesi tetap.
    $slots = <<<'JS'
        async () => {
            await document.fonts.ready;
            return [...document.querySelectorAll('[data-test^="calendar-card-"]')].map(el => {
                const r = el.getBoundingClientRect();
                return [r.x+scrollX,r.y+scrollY,r.width,r.height];
            });
        }
        JS;
    $before = $page->script($slots);
    $page->click(calCard($budi))->assertPresent(CAL_DETAIL)
        ->click(CAL_DETAIL.' button:has-text("Pindahkan…")')->assertPresent(CAL_MOVE_DIALOG)
        ->click(CAL_MOVE_DIALOG.' label:has-text("Tetap di sesi ini, ubah urutan")')
        ->click('#move-position')->click('[role="option"]:has-text("Setelah nomor 2 · Dewi Lestari")')
        ->assertScript(CAL_DIALOG_SETTLED, true)->type('#reason', 'Pasien belum siap')
        ->click(CAL_MOVE_DIALOG.' button[type="submit"]')->assertMissing(CAL_MOVE_DIALOG)
        ->assertScript(calBoxOrder($session->id), [$dewi->id, $budi->id, $sri->id]);
    // Urut ulang memuat ulang isi panel tanpa menutupnya (domains/08-assistant-calendar/ui-calendar-grid.md §3.7).
    $page->assertPresent(CAL_DETAIL)->assertScript(calPanelReady(CAL_DETAIL), true)
        ->keys('html > body', ['Escape'])->assertMissing(CAL_DETAIL)
        ->assertScript(CAL_ACTIVE, "calendar-card-{$budi->id}");
    expect($page->script($slots))->toBe($before);
    $result = $page->script(<<<'JS'
        () => {
            const card = document.activeElement;
            const probe = document.createElement('span');
            probe.style.backgroundColor = 'var(--brand-pink-soft)';
            card.append(probe);
            const pink = getComputedStyle(card).backgroundColor === getComputedStyle(probe).backgroundColor;
            probe.remove();
            return [pink, card.querySelector('[data-test="card-new-icon"]')?.getBoundingClientRect().width ?? 0,
                card.querySelector('[data-test="card-name"]').getBoundingClientRect().width >= 48,
                card.getAttribute('aria-label').endsWith(', Baru'), card.title.endsWith(', Baru'), card.textContent.includes('Baru')];
        }
        JS);
    expect($result)->toBe([true, 12, true, true, true, false]);
});
