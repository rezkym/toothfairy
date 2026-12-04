<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\DoctorBranch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;

/**
 * D-340, D-341, D-342, D-343, D-344 (design/03 §7, design/06 §4): `staff/patients/show` dua kolom ≥1280px (D-343, dulu
 * 1024px) — panel kiri satu Card (profil, menu tegak bagian, blok Identitas dan Kontak & akun, garis seksi selebar
 * kartu), kolom kanan isi bagian; Ringkasan = kartu "Pendaftaran mendatang" + "Kunjungan terakhir". Di bawah 1280px satu
 * kolom: panel di atas, menu bagian menjadi baris geser dan pil aktif digulir ke tampilan (D-344 butir 3).
 * Kontrak props sudah dibuktikan `tests/Feature/Patients/StaffPatientSummaryTest.php`, elemen per komponen di Vitest
 * (`patient-profile-panel`, `patient-info-list`, `patient-summary`, `patient-tabs`); di sini hanya yang butuh peramban:
 * posisi kolom, orientasi menu, target sentuh, scroll horizontal, urutan fokus, dan tautan antarhalaman.
 */

/**
 * Dokter Cabang Utama (login sebagai asistennya, D-266): pasien "Siti Aminah" punya satu pendaftaran mendatang (Terdaftar) dan empat
 * kunjungan lampau (tiga terbaru tampil di Ringkasan).
 *
 * @return array{0: User, 1: Patient, 2: array<int, Visit>}
 */
function profileLayoutFixture(): array
{
    $staff = User::factory()->doctor()->withCurrentConsent()->create(['name' => 'Rina Wijaya']);
    $staff->doctor->update(['display_name' => 'drg. Rina']);
    $branch = Branch::factory()->create(['name' => 'Cabang Utama']);
    DoctorBranch::factory()->create(['doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id]);
    $owner = User::factory()->create(['name' => 'Budi Pemilik Akun', 'phone' => '6281399990000']);
    $patient = Patient::factory()->create([
        'name' => 'Siti Aminah', 'phone' => '6281234567890', 'medical_record_number' => 'RM-2036-00001', 'nik' => '1234567890123456',
        'birth_date' => '1990-01-02', 'gender' => 'female', 'address' => 'Jalan Fiktif 1', 'account_user_id' => $owner->id,
    ]);

    $upcoming = AppointmentSession::factory()->create([
        'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
        'starts_at' => '2036-12-20 01:00:00', 'ends_at' => '2036-12-20 05:00:00',
    ]);
    Appointment::factory()->create([
        'patient_id' => $patient->id, 'appointment_session_id' => $upcoming->id, 'status' => AppointmentStatus::Registered,
    ]);

    $visits = [];
    foreach (['2036-08-10 03:00:00', '2036-09-10 03:00:00', '2036-10-10 03:00:00', '2036-11-10 03:00:00'] as $startedAt) {
        $session = AppointmentSession::factory()->create([
            'doctor_id' => $staff->doctor->id, 'branch_id' => $branch->id,
            'starts_at' => $startedAt, 'ends_at' => CarbonImmutable::parse($startedAt)->addHour(),
        ]);
        $appointment = Appointment::factory()->create([
            'patient_id' => $patient->id, 'appointment_session_id' => $session->id, 'status' => AppointmentStatus::Completed,
        ]);
        $visits[] = Visit::factory()->create(['appointment_id' => $appointment->id, 'started_at' => $startedAt]);
    }

    // D-266: tombol "Daftarkan ke sesi" hanya untuk yang boleh walk-in; dokter tidak, jadi login sebagai asisten dokter itu.
    test()->actingAs(User::factory()->assistantOf($staff->doctor, $branch)->withCurrentConsent()->create(['name' => 'Asisten Rina']));

    return [$staff, $patient, $visits];
}

/**
 * Halaman profil `$patient` di `$width`. Pola K1 (08 §3 [D-111] butir 2): loop lebar memanggilnya dengan `$page = null` pada
 * lebar pertama (satu `visit`), lalu menyerahkan `$page` itu kembali pada lebar berikutnya (`resize` + `navigate`).
 */
function profileLayoutPage(Patient $patient, int $width = 1440, mixed $page = null): mixed
{
    $page = $page === null
        ? visit("/staff/patients/{$patient->id}")->resize($width, 900)->refresh()
        : $page->resize($width, 900)->navigate("/staff/patients/{$patient->id}");

    return $page->assertNoJavaScriptErrors();
}

/** Kotak (kiri, kanan, atas, bawah, lebar, tinggi) elemen `data-test`, dibulatkan agar tahan selisih subpiksel. */
function profileBox(mixed $page, string $selector): array
{
    return $page->script(<<<JS
        () => {
            const r = document.querySelector('{$selector}').getBoundingClientRect();

            return {left: Math.round(r.left), right: Math.round(r.right), top: Math.round(r.top), bottom: Math.round(r.bottom), width: Math.round(r.width), height: Math.round(r.height)};
        }
        JS);
}

it('D-343, design/03 §7a: ≥1280px (1440 dan 1280) panel kiri dan isi kanan berdampingan, sejajar di atas; panel 320px, bukan separuh layar', function () {
    [, $patient] = profileLayoutFixture();

    $page = null;
    foreach ([1440, 1280] as $width) {
        $page = profileLayoutPage($patient, $width, $page)->assertPresent('@patient-profile-panel')->assertPresent('@patient-content');
        $panel = profileBox($page, '[data-test="patient-profile-panel"]');
        $content = profileBox($page, '[data-test="patient-content"]');

        expect($panel['right'])->toBeLessThanOrEqual($content['left'], "lebar {$width}: panel di kiri isi")
            ->and(abs($panel['top'] - $content['top']))->toBeLessThanOrEqual(2, "lebar {$width}: atas sejajar")
            ->and($panel['width'])->toBe(320, "lebar {$width}")
            ->and($panel['width'])->toBeLessThanOrEqual((int) ($width * 0.4), "lebar {$width}")
            ->and($content['width'])->toBeGreaterThan($panel['width'], "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('D-343, design/03 §7a: <1280px (1024, 768, dan 390) satu kolom — panel di atas isi, selebar kolom yang sama, tanpa scroll horizontal', function () {
    [, $patient] = profileLayoutFixture();

    $page = null;
    foreach ([1024, 768, 390] as $width) {
        $page = profileLayoutPage($patient, $width, $page)->assertPresent('@patient-profile-panel');
        $panel = profileBox($page, '[data-test="patient-profile-panel"]');
        $content = profileBox($page, '[data-test="patient-content"]');

        expect($panel['bottom'])->toBeLessThanOrEqual($content['top'] + 1, "lebar {$width}: panel di atas isi")
            ->and($panel['left'])->toBe($content['left'], "lebar {$width}")
            ->and($panel['width'])->toBe($content['width'], "lebar {$width}")
            ->and($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}");
    }
});

it('D-343, design/03 §7a, design/07 §5: menu bagian tegak di ≥1280px (kiri sama, atas bertambah) dan satu baris geser di <1280px (pita pil tanpa chevron); target sentuh 44px ponsel / 40px mulai 768px', function () {
    [, $patient] = profileLayoutFixture();
    $links = <<<'JS'
        () => [...document.querySelectorAll('[data-test="patient-tabs"] a')].map((a) => {
            const r = a.getBoundingClientRect();

            return {
                left: Math.round(r.left), top: Math.round(r.top), height: Math.round(r.height),
                chevron: getComputedStyle(a.querySelector('svg:last-child')).display,
                shadow: getComputedStyle(a).boxShadow,
            };
        })
        JS;

    $page = null;
    foreach ([1440, 1280, 1024, 768, 390] as $width) {
        $page = profileLayoutPage($patient, $width, $page);
        $boxes = $page->script($links);

        expect($boxes)->toHaveCount(4, "lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll(\'[data-test="patient-tabs"] a\')].map((a) => a.textContent.trim()).join("|")'))
            ->toBe('Ringkasan|Kunjungan|Lampiran|Kontrol', "lebar {$width}");

        if ($width < 1280) {
            expect($boxes[0]['shadow'])->not->toBe($boxes[1]['shadow']);
        } else {
            $shadowless = $page->script('() => getComputedStyle(document.querySelector(\'[data-test="patient-profile-panel"]\')).boxShadow');
            expect($boxes[0]['shadow'])->toBe($shadowless);
        }

        foreach ($boxes as $index => $box) {
            expect($box['height'])->toBeGreaterThanOrEqual($width < 768 ? 44 : 40, "lebar {$width} tautan {$index}");

            if ($width >= 1280) {
                expect($box['chevron'])->toBe('block');
                expect($box['left'])->toBe($boxes[0]['left'], "lebar {$width} tautan {$index}: tegak lurus")
                    ->and($box['top'])->toBeGreaterThanOrEqual($index === 0 ? 0 : $boxes[$index - 1]['top'] + 40, "lebar {$width} tautan {$index}");
            } else {
                expect($box['chevron'])->toBe('none');
                expect($box['top'])->toBe($boxes[0]['top'], "lebar {$width} tautan {$index}: satu baris");
            }
        }
    }
});

it('D-340, D-341, D-343: panel memuat nama (h1 ≥1024px, D-46), badge No. RM, meta "umur · jenis kelamin", blok Identitas dan Kontak & akun yang tidak bisa dilipat', function () {
    [, $patient] = profileLayoutFixture();
    $age = CarbonImmutable::parse('1990-01-02', 'Asia/Jakarta')->age;

    $page = profileLayoutPage($patient)
        ->assertScript("document.querySelector('main h1').textContent", 'Siti Aminah')
        ->assertSeeIn('@patient-rm-badge', 'RM-2036-00001')
        ->assertSeeIn('@patient-meta', "{$age} th · Perempuan")
        ->assertDontSeeIn('@patient-meta', 'Akun')
        ->assertSeeIn('[data-test="patient-info-identity"] h2', 'Identitas')
        ->assertSeeIn('[data-test="patient-info-contact"] h2', 'Kontak & akun')
        ->assertSeeIn('@patient-info-value-nik', '1234567890123456')
        ->assertSeeIn('@patient-info-value-phone', '0812 3456 7890')
        ->assertSeeIn('@patient-info-value-account', 'Budi Pemilik Akun')
        ->assertMissing('[data-test="patient-profile-panel"] details, [data-test="patient-info-identity"] [aria-expanded], [data-test="patient-info-contact"] [aria-expanded]')
        ->assertSeeIn('@register-session-button', 'Daftarkan ke sesi');

    expect($page->script('() => document.querySelectorAll(\'[data-test="patient-profile-panel"] [data-slot="card"]\').length'))->toBe(0)
        ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1);
});

it('D-341, D-342: Ringkasan = "Pendaftaran mendatang" lalu "Kunjungan terakhir" (3 terbaru); "Lihat semua kunjungan" membuka tab Kunjungan', function () {
    [, $patient, $visits] = profileLayoutFixture();

    $page = profileLayoutPage($patient)
        ->assertSeeIn('[data-test="patient-upcoming"] h2', 'Pendaftaran mendatang')
        ->assertSeeIn('@patient-upcoming', 'drg. Rina')
        ->assertSeeIn('@patient-upcoming', 'Cabang Utama')
        ->assertSeeIn('@patient-upcoming', 'Terdaftar')
        ->assertSeeIn('[data-test="patient-recent-visits"] h2', 'Kunjungan terakhir');

    expect($page->script('() => [...document.querySelectorAll(\'[data-test^="patient-recent-visit-"]\')].map((row) => row.dataset.test)'))
        ->toBe(["patient-recent-visit-{$visits[3]->id}", "patient-recent-visit-{$visits[2]->id}", "patient-recent-visit-{$visits[1]->id}"])
        ->and($page->script('() => document.querySelector(\'[data-test="patient-upcoming"]\').compareDocumentPosition(document.querySelector(\'[data-test="patient-recent-visits"]\')) & Node.DOCUMENT_POSITION_FOLLOWING ? true : false'))->toBeTrue();

    $page->click('Lihat semua kunjungan')
        ->assertScript('window.location.search', '?tab=visits')
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kunjungan')
        ->assertMissing('@patient-upcoming');
});

it('D-341: baris pendaftaran mendatang membuka detail pendaftaran, baris kunjungan terakhir membuka staff/visits/show', function () {
    [, $patient, $visits] = profileLayoutFixture();

    $page = profileLayoutPage($patient)->click("[data-test=\"patient-recent-visit-{$visits[3]->id}\"] a")
        ->assertPathIs("/staff/visits/{$visits[3]->id}");

    $appointmentId = Appointment::query()->where('patient_id', $patient->id)->where('status', AppointmentStatus::Registered)->value('id');
    $page = profileLayoutPage($patient)->click("[data-test=\"patient-upcoming-{$appointmentId}\"] a")
        ->assertPathIs("/staff/appointments/{$appointmentId}");
});

it('08-testing §5A, design/07 §5, D-114, D-340: urutan Tab = urutan visual — "Lainnya", "Daftarkan ke sesi", lalu menu bagian; fokus terlihat', function () {
    [, $patient] = profileLayoutFixture();

    $page = profileLayoutPage($patient);

    $page->script("() => document.querySelector('[data-test=\"patient-menu\"]').focus()");
    $page->keys('@patient-menu', ['Tab'])
        ->assertScript('document.activeElement.dataset.test', 'register-session-button')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('@register-session-button', ['Tab'])
        ->assertScript('document.activeElement.textContent.trim()', 'Ringkasan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
    $page->keys('[data-test="patient-tabs"] a[aria-current="page"]', ['Tab'])
        ->assertScript('document.activeElement.textContent.trim()', 'Kunjungan')
        ->assertScript(activeElementFocusRing(), DESIGN_FOCUS_RING);
});

it('D-340 NFR-01, D-343, D-46: Ringkasan tanpa scroll horizontal di 390/768/1024/1280/1440 dan tepat satu h1 terlihat di tiap lebar (top bar <1024px, panel ≥1024px)', function () {
    [, $patient] = profileLayoutFixture();

    $page = null;
    foreach ([390, 768, 1024, 1280, 1440] as $width) {
        $page = profileLayoutPage($patient, $width, $page)->assertPresent('@patient-recent-visits');

        expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse("lebar {$width}")
            ->and($page->script('() => [...document.querySelectorAll("h1")].filter((h) => h.offsetParent !== null).length'))->toBe(1, "lebar {$width}");
    }
});

it('D-343, D-340 butir (1), design/03 §6 (temuan W4 W-1): di 1024px tabel Kunjungan muat di bingkainya dan "Lihat kunjungan" terlihat penuh di dalam layar', function () {
    [, $patient] = profileLayoutFixture();

    $page = visit("/staff/patients/{$patient->id}?tab=visits")->resize(1024, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertPresent('[data-test^="patient-visit-history-"]');
    $frame = $page->script('() => { const f = document.querySelector(\'[data-slot="table-frame"]\'); return {scroll: f.scrollWidth, client: f.clientWidth}; }');
    $links = $page->script(<<<'JS'
        () => [...document.querySelectorAll('[data-test^="patient-visit-history-"] a')].map((a) => {
            const r = a.getBoundingClientRect();

            return {text: a.textContent.trim(), left: Math.round(r.left), right: Math.round(r.right), viewport: window.innerWidth};
        })
        JS);

    expect($frame['scroll'])->toBeLessThanOrEqual($frame['client'], 'tabel tidak terpotong di bingkainya')
        ->and($links)->not->toBeEmpty();

    foreach ($links as $link) {
        expect($link['text'])->toContain('Lihat kunjungan')
            ->and($link['left'])->toBeGreaterThanOrEqual(0)
            ->and($link['right'])->toBeLessThanOrEqual($link['viewport']);
    }

    expect($page->script('() => document.documentElement.scrollWidth > window.innerWidth'))->toBeFalse();
});

it('D-344 butir 1 (temuan W4 S-1): di 1440 dan 1280 garis seksi panel menyentuh tepi dalam kartu (selebar kartu), tiga seksi bergaris penuh', function () {
    [, $patient] = profileLayoutFixture();
    $lines = <<<'JS'
        () => {
            const card = document.querySelector('[data-test="patient-profile-panel"]');
            const cardInner = card.clientWidth;
            const cardLeft = card.getBoundingClientRect().left + card.clientLeft;
            const withLine = (element) => {
                const r = element.getBoundingClientRect();

                return {width: Math.round(r.width), offsetLeft: Math.round(r.left - cardLeft), top: getComputedStyle(element).borderTopWidth};
            };

            return {
                cardInner,
                sections: [...card.children].map(withLine),
                contactBlock: withLine(document.querySelector('[data-test="patient-info-contact"]')),
            };
        }
        JS;

    $page = null;
    foreach ([1440, 1280] as $width) {
        $page = profileLayoutPage($patient, $width, $page);
        $result = $page->script($lines);
        // Seksi 1 = profil + aksi (tanpa garis atas); seksi 2 = menu, seksi 3 = blok informasi, keduanya bergaris dan selebar kartu.
        [$profile, $menu, $info] = $result['sections'];

        expect($result['sections'])->toHaveCount(3, "lebar {$width}")
            ->and($profile['top'])->toBe('0px')
            ->and($menu['top'])->toBe('1px')
            ->and($info['top'])->toBe('1px')
            ->and($result['contactBlock']['top'])->toBe('1px', "lebar {$width}: blok kedua bergaris saat bertumpuk");

        foreach ([$menu, $info, $result['contactBlock']] as $line) {
            expect(abs($line['width'] - $result['cardInner']))->toBeLessThanOrEqual(1, "lebar {$width}: garis selebar kartu")
                ->and($line['offsetLeft'])->toBeLessThanOrEqual(1, "lebar {$width}: garis menyentuh tepi kiri kartu");
        }
    }
});

it('D-344 butir 1: di 768px garis blok informasi ada di wadah grid (utuh selebar kartu), bukan per blok', function () {
    [, $patient] = profileLayoutFixture();

    $result = profileLayoutPage($patient, 768)->script(<<<'JS'
        () => {
            const card = document.querySelector('[data-test="patient-profile-panel"]');
            const grid = document.querySelector('[data-test="patient-info-identity"]').parentElement;

            return {
                cardInner: card.clientWidth, gridWidth: Math.round(grid.getBoundingClientRect().width), gridTop: getComputedStyle(grid).borderTopWidth,
                identityTop: getComputedStyle(document.querySelector('[data-test="patient-info-identity"]')).borderTopWidth,
                contactTop: getComputedStyle(document.querySelector('[data-test="patient-info-contact"]')).borderTopWidth,
            };
        }
        JS);

    expect($result['gridTop'])->toBe('1px')
        ->and(abs($result['gridWidth'] - $result['cardInner']))->toBeLessThanOrEqual(1)
        ->and($result['identityTop'])->toBe('0px')
        ->and($result['contactTop'])->toBe('0px');
});

it('D-344 butir 2 (temuan W4 S-2): di 1440 dan 1280 avatar ditumpuk di atas nama, dan nama panjang tidak pecah di tengah kata', function () {
    [, $patient] = profileLayoutFixture();
    $patient->update(['name' => 'Dewi Kusumaningrum Pratiwi']);

    $page = null;
    foreach ([1440, 1280] as $width) {
        $page = profileLayoutPage($patient, $width, $page);
        $avatar = profileBox($page, '[data-test="patient-avatar"]');
        $heading = profileBox($page, '[data-test="patient-profile-panel"] h1');
        $lineHeight = $page->script('() => parseFloat(getComputedStyle(document.querySelector(\'[data-test="patient-profile-panel"] h1\')).lineHeight)');

        expect($avatar['bottom'])->toBeLessThanOrEqual($heading['top'], "lebar {$width}: avatar di atas nama")
            // Tiga kata → paling banyak tiga baris; pecah di tengah kata akan menambah baris.
            ->and($heading['height'])->toBeLessThanOrEqual((int) round($lineHeight * 3) + 2, "lebar {$width}: nama tidak pecah di tengah kata");
    }
});

it('D-344 butir 2: di <1280px (1024 dan 390) avatar tetap di samping nama (satu baris profil)', function () {
    [, $patient] = profileLayoutFixture();

    // 1024px: h1 panel terlihat (D-46); 390px: h1 di top bar, jadi bandingkan dengan badge No. RM di kolom teks.
    $page = profileLayoutPage($patient, 1024);
    $avatar = profileBox($page, '[data-test="patient-avatar"]');
    $heading = profileBox($page, '[data-test="patient-profile-panel"] h1');

    expect($heading['left'])->toBeGreaterThanOrEqual($avatar['right'], '1024: nama di kanan avatar')
        ->and($heading['top'])->toBeLessThan($avatar['bottom'], '1024: sebaris dengan avatar');

    $page = profileLayoutPage($patient, 390);
    $avatar = profileBox($page, '[data-test="patient-avatar"]');
    $badge = profileBox($page, '[data-test="patient-rm-badge"]');

    expect($badge['left'])->toBeGreaterThanOrEqual($avatar['right'], '390: badge di kanan avatar');
});

it('D-392 (S4), D-46: di bawah 1024px (390, 768) nama lengkap juga tampil di kotak profil di samping avatar, utuh dan boleh turun baris, h1 hanya di top bar; mulai 1024px (1024, 1440) salinan tersembunyi dan h1 panel tampil', function () {
    [, $patient] = profileLayoutFixture();
    $name = 'Dewi Kusumaningrum Pratiwi Ramadhani Sulastri';
    $patient->update(['name' => $name]);

    $page = null;
    foreach ([390, 768, 1024, 1440] as $width) {
        $page = profileLayoutPage($patient, $width, $page);
        $state = $page->script(<<<'JS'
            () => {
                const copy = document.querySelector('[data-test="patient-name-compact"]');
                const heading = document.querySelector('[data-test="patient-profile-panel"] h1');
                const rect = (el) => { const r = el.getBoundingClientRect(); return {left: Math.round(r.left), right: Math.round(r.right), top: Math.round(r.top), bottom: Math.round(r.bottom), height: Math.round(r.height)}; };

                return {
                    exists: copy !== null,
                    tag: copy?.tagName,
                    ariaHidden: copy?.getAttribute('aria-hidden'),
                    text: copy?.textContent,
                    copyVisible: copy !== null && copy.offsetParent !== null,
                    headingVisible: heading.offsetParent !== null,
                    visibleHeadings: [...document.querySelectorAll('h1')].filter((h) => h.offsetParent !== null).length,
                    copyBox: copy !== null && copy.offsetParent !== null ? rect(copy) : null,
                    avatarBox: rect(document.querySelector('[data-test="patient-avatar"]')),
                    panelBox: rect(document.querySelector('[data-test="patient-profile-panel"]')),
                    lineHeight: copy === null ? 0 : parseFloat(getComputedStyle(copy).lineHeight),
                    clipped: copy === null ? null : copy.scrollWidth > copy.clientWidth + 1 || getComputedStyle(copy).textOverflow === 'ellipsis' || getComputedStyle(copy).overflow !== 'visible',
                    horizontalScroll: document.documentElement.scrollWidth > window.innerWidth,
                };
            }
            JS);

        expect($state['exists'])->toBeTrue("lebar {$width}: paragraf nama ada di DOM")
            ->and($state['tag'])->toBe('P', "lebar {$width}: bukan heading")
            ->and($state['ariaHidden'])->toBe('true', "lebar {$width}: salinan aria-hidden (h1 top bar sudah membacanya)")
            ->and($state['text'])->toBe($name, "lebar {$width}: nama lengkap")
            ->and($state['horizontalScroll'])->toBeFalse("lebar {$width}: tanpa scroll horizontal");

        if ($width < 1024) {
            $copy = $state['copyBox'];

            expect($state['copyVisible'])->toBeTrue("lebar {$width}: nama di kotak profil terlihat")
                ->and($state['headingVisible'])->toBeFalse("lebar {$width}: h1 panel tersembunyi (D-46)")
                ->and($state['visibleHeadings'])->toBe(1, "lebar {$width}: satu h1 terlihat, di top bar")
                ->and($state['clipped'])->toBeFalse("lebar {$width}: nama tidak terpotong")
                ->and($copy['left'])->toBeGreaterThanOrEqual($state['avatarBox']['right'], "lebar {$width}: nama di kanan avatar")
                ->and($copy['top'])->toBeLessThan($state['avatarBox']['bottom'], "lebar {$width}: sebaris dengan avatar")
                ->and($copy['right'])->toBeLessThanOrEqual($state['panelBox']['right'], "lebar {$width}: nama di dalam kartu panel");

            if ($width === 390) {
                expect($copy['height'])->toBeGreaterThan((int) round($state['lineHeight'] * 1.5), 'lebar 390: nama panjang turun baris');
            }
        } else {
            expect($state['copyVisible'])->toBeFalse("lebar {$width}: salinan tersembunyi")
                ->and($state['headingVisible'])->toBeTrue("lebar {$width}: h1 panel tampil")
                ->and($state['visibleHeadings'])->toBe(1, "lebar {$width}: satu h1 terlihat");
        }
    }
});

it('D-344 butir 3 (temuan W4 S-3): di 390px saat membuka ?tab=follow-ups pil aktif digulir masuk ke dalam pita; halaman tidak ikut bergulir', function () {
    [, $patient] = profileLayoutFixture();

    $page = visit("/staff/patients/{$patient->id}?tab=follow-ups")->resize(390, 900)->refresh()->assertNoJavaScriptErrors()
        ->assertSeeIn('[data-test="patient-tabs"] a[aria-current="page"]', 'Kontrol');
    $result = $page->script(<<<'JS'
        () => {
            const strip = document.querySelector('[data-test="patient-tabs"]').getBoundingClientRect();
            const active = document.querySelector('[data-test="patient-tabs"] a[aria-current="page"]').getBoundingClientRect();

            return {
                stripLeft: Math.round(strip.left), stripRight: Math.round(strip.right),
                activeLeft: Math.round(active.left), activeRight: Math.round(active.right),
                scrollLeft: document.querySelector('[data-test="patient-tabs"]').scrollLeft, scrollY: window.scrollY,
            };
        }
        JS);

    expect($result['activeLeft'])->toBeGreaterThanOrEqual($result['stripLeft'])
        ->and($result['activeRight'])->toBeLessThanOrEqual($result['stripRight'])
        ->and($result['scrollLeft'])->toBeGreaterThan(0)
        ->and($result['scrollY'])->toBe(0);
});

it('D-344 butir 3: Ringkasan di 390px tidak menggulir pita (pil pertama tetap di kiri) dan di ≥1280px tidak ada efek gulir', function () {
    [, $patient] = profileLayoutFixture();

    $page = null;
    foreach ([390, 1440] as $width) {
        $page = profileLayoutPage($patient, $width, $page)->assertPresent('@patient-tabs');

        expect($page->script('() => document.querySelector(\'[data-test="patient-tabs"]\').scrollLeft'))->toBe(0, "lebar {$width}");
    }
});
