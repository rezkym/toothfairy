import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { OdontogramDentition } from '@/components/odontogram/dentition';
import {
    odontogramRow,
    staffOdontogram,
} from '@/test-support/odontogram/odontogram-fixture';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import { UNCERTAIN_SAVE_TEXT } from '@/lib/clinical-version';
import type { SavedVersion } from '@/types/ui';

// Harapan: domains/06-clinical-records/spec.md §4.18 (kirim `base_version`, versi yang dibuka), domains/07-odontogram/spec.md
// §4.11 (versi periodontal per gigi), domains/06-clinical-records/backend.md §3.5 (flash `saved_version`),
// domains/07-odontogram/ui.md §5 (satu antrean per panel, pesan per gigi, muat ulang hanya dari klik; D-984, D-985),
// domains/07-odontogram/spec.md §4.11 (gigi yang gagal terkirim; D-987).

type Page = { flash: { saved_version?: SavedVersion } };
type VisitOptions = {
    onStart?: () => void;
    onSuccess?: (page: Page) => void;
    onError?: (errors: Record<string, string>) => void;
    onNetworkError?: () => void;
    onFinish?: () => void;
};
type VisitCall = [string, Record<string, unknown>, VisitOptions];

const { put, post, visit } = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    visit: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({ router: { put, post, visit } }));

beforeEach(() => {
    vi.useFakeTimers();
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    put.mockReset();
    post.mockReset();
    visit.mockReset();
    vi.useRealTimers();
});

const SITES: OdontogramDetail['periodontal']['sites'] = [
    'disto_lingual',
    'mid_lingual',
    'mesio_lingual',
    'disto_buccal',
    'mid_buccal',
    'mesio_buccal',
].map((value) => ({
    value: value as OdontogramDetail['periodontal']['sites'][number]['value'],
    label_upper: value,
    label_lower: value,
}));

function detail(
    versions: { tooth_number: number; version: number }[] = [],
): OdontogramDetail {
    return {
        additional_surfaces: [],
        periodontal: {
            sites: SITES,
            measurements: [],
            limits: {
                probing_depth_max: 12,
                probing_depth_over: 13,
                recession_min: -5,
                recession_max: 12,
            },
            can: { update: true },
            versions,
        },
    };
}

const DENTITION: OdontogramDentition = {
    preference: null,
    suggested: 'permanent',
    age_years: 30,
    can: { update: true },
};

function renderPanel(
    odontogramDetail: OdontogramDetail = detail(),
    odontogram = staffOdontogram(),
) {
    return render(
        <OdontogramPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Makassar"
            odontogram={odontogram}
            detail={odontogramDetail}
            dentition={DENTITION}
            canRequestChange={false}
        />,
    );
}

function probingPanel(): HTMLElement {
    return document.querySelector<HTMLElement>(
        '[data-test="periodontal-probing"]',
    )!;
}

/** Buka panel probing; urutan klinis dimulai dari gigi 18. */
function openProbing() {
    fireEvent.click(
        screen.getByRole('radio', { name: 'Pemeriksaan Periodontal' }),
    );
}

/** Pindah ke gigi berikutnya sampai judul panel menyebut `tooth`. */
function moveTo(tooth: number) {
    for (let step = 0; step < 16; step++) {
        const heading = within(probingPanel()).getByRole('heading').textContent;

        if (heading === `Gigi ${tooth}`) {
            return;
        }

        fireEvent.click(
            within(probingPanel()).getByRole('button', {
                name: /Gigi berikutnya/,
            }),
        );
    }

    throw new Error(`Gigi ${tooth} tidak ditemukan`);
}

/** Isi satu angka kedalaman poket pada situs aktif. */
function pick(value: string) {
    fireEvent.click(
        within(probingPanel()).getByRole('button', { name: value }),
    );
}

function wait(milliseconds = 800) {
    act(() => {
        vi.advanceTimersByTime(milliseconds);
    });
}

const callFor = (index: number) => put.mock.calls[index] as VisitCall;

function periodontalPage(tooth: number, version: number): Page {
    return {
        flash: {
            saved_version: {
                kind: 'periodontal',
                visit_id: 12,
                tooth_number: tooth,
                follow_up_id: null,
                version,
            },
        },
    };
}

/** Jawab sukses kiriman ke-`index` dengan `saved_version` gigi itu. */
function succeed(index: number, page: Page) {
    act(() => {
        callFor(index)[2].onSuccess?.(page);
        callFor(index)[2].onFinish?.();
    });
}

describe('versi periodontal yang dipegang (PK-40)', () => {
    it('versi awal per gigi dari props; gigi yang tidak ada di daftar dikirim 0', () => {
        renderPanel(detail([{ tooth_number: 17, version: 4 }]));
        openProbing();
        pick('3');
        wait();
        succeed(0, periodontalPage(18, 1));
        moveTo(17);
        pick('3');
        wait();

        expect(callFor(0)[0]).toBe('/staff/visits/12/periodontal/18');
        expect(callFor(0)[1]).toMatchObject({ base_version: 0 });
        expect(callFor(1)[0]).toBe('/staff/visits/12/periodontal/17');
        expect(callFor(1)[1]).toMatchObject({ base_version: 4 });
    });

    it('tiga simpan berturut-turut di gigi yang sama memakai versi 0, 1, 2 dari flash', () => {
        renderPanel();
        openProbing();

        for (const version of [1, 2, 3]) {
            pick('3');
            wait();
            succeed(version - 1, periodontalPage(18, version));
        }

        expect(
            put.mock.calls.map((call) => (call as VisitCall)[1].base_version),
        ).toEqual([0, 1, 2]);
    });

    it('saved_version gigi 17 tidak dipakai untuk gigi 16', () => {
        renderPanel(detail([{ tooth_number: 17, version: 4 }]));
        openProbing();
        moveTo(16);
        pick('3');
        wait();
        succeed(0, periodontalPage(17, 9));
        pick('4');
        wait();
        moveTo(15);
        pick('3');
        wait();

        // Jawaban milik gigi lain: gigi 16 belum pasti sehingga tidak dikirim lagi, dan versi 9 tidak dipakai siapa pun.
        expect(put.mock.calls.map((call) => (call as VisitCall)[0])).toEqual([
            '/staff/visits/12/periodontal/16',
            '/staff/visits/12/periodontal/15',
        ]);
        expect(callFor(1)[1]).toMatchObject({ base_version: 0 });
    });
});

const VERSION_CONFLICT =
    'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';

const url = (index: number) => callFor(index)[0];

const PERIODONTAL = '/staff/visits/12/periodontal';

/** Tolak kiriman ke-`index` dengan galat versi. */
function reject(index: number) {
    act(() => {
        callFor(index)[2].onError?.({ base_version: VERSION_CONFLICT });
        callFor(index)[2].onFinish?.();
    });
}

/** Kiriman ke-`index` gagal jaringan. */
function failNetwork(index: number) {
    act(() => {
        callFor(index)[2].onNetworkError?.();
        callFor(index)[2].onFinish?.();
    });
}

function status(): string {
    return within(probingPanel()).getByRole('status').textContent ?? '';
}

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

function closeProbing() {
    fireEvent.click(
        screen.getByRole('button', { name: 'Tutup pemeriksaan periodontal' }),
    );
    wait(400);
}

function odontogramPage(version: number): Page {
    return {
        flash: {
            saved_version: {
                kind: 'odontogram',
                visit_id: 12,
                tooth_number: null,
                follow_up_id: null,
                version,
            },
        },
    };
}

function saveOdontogram() {
    fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
}

const saveButton = () => byTest('save-odontogram-button') as HTMLButtonElement;

describe('satu antrean simpan per panel (PK-40, D-984)', () => {
    it('gigi 17 tidak berangkat sebelum gigi 18 selesai', () => {
        renderPanel();
        openProbing();
        pick('3');
        moveTo(17);
        pick('4');
        wait();

        expect(put).toHaveBeenCalledTimes(1);
        succeed(0, periodontalPage(18, 1));
        expect(put).toHaveBeenCalledTimes(2);
        expect(url(1)).toBe(`${PERIODONTAL}/17`);
    });

    it('beberapa simpanan menunggu untuk gigi yang sama berangkat sekali dengan nilai terbaru; urutan antargigi tetap', () => {
        renderPanel();
        openProbing();
        pick('3');
        moveTo(17);
        pick('1');
        wait();
        moveTo(16);
        pick('5');
        wait();
        fireEvent.click(
            within(probingPanel()).getByRole('button', {
                name: /Gigi sebelumnya/,
            }),
        );
        pick('2');
        wait();

        succeed(0, periodontalPage(18, 1));
        succeed(1, periodontalPage(17, 1));
        succeed(2, periodontalPage(16, 1));

        expect(put.mock.calls.map((call) => (call as VisitCall)[0])).toEqual([
            `${PERIODONTAL}/18`,
            `${PERIODONTAL}/17`,
            `${PERIODONTAL}/16`,
        ]);
        expect(
            (callFor(1)[1].sites as { probing_depth_mm: number }[]).map(
                (site) => site.probing_depth_mm,
            ),
        ).toEqual([2]);
    });

    it('simpan odontogram menunggu periodontal; tombol nonaktif sejak diklik; kiriman yang sempat menunggu tidak memutus navigasi', () => {
        renderPanel();
        openProbing();
        pick('3');
        closeProbing();
        saveOdontogram();

        expect(put).toHaveBeenCalledTimes(1);
        expect(saveButton().disabled).toBe(true);
        succeed(0, periodontalPage(18, 1));
        expect(url(1)).toBe('/staff/visits/12/odontogram');
        expect(callFor(1)[2]).toMatchObject({ async: true });
        succeed(1, odontogramPage(1));
        expect(saveButton().disabled).toBe(false);
    });

    it('periodontal menunggu simpan odontogram', () => {
        renderPanel();
        saveOdontogram();
        openProbing();
        pick('3');
        wait();

        expect(put).toHaveBeenCalledTimes(1);
        expect(callFor(0)[2]).toMatchObject({ async: false });
        succeed(0, odontogramPage(1));
        expect(url(1)).toBe(`${PERIODONTAL}/18`);
    });

    it('jenis gigi ikut antre', () => {
        renderPanel();
        openProbing();
        pick('3');
        fireEvent.click(
            within(
                screen.getByRole('radiogroup', { name: 'Jenis gigi' }),
            ).getByRole('radio', { name: 'Campuran' }),
        );

        expect(put).toHaveBeenCalledTimes(1);
        succeed(0, periodontalPage(18, 1));
        expect(url(1)).toBe('/staff/visits/12/dentition');
    });

    it('kegagalan jaringan tidak menghentikan antrean', () => {
        renderPanel();
        openProbing();
        pick('3');
        moveTo(17);
        pick('4');
        wait();
        failNetwork(0);

        expect(url(1)).toBe(`${PERIODONTAL}/17`);
    });

    it('antrean tetap berjalan sesudah panel dilepas', () => {
        const view = renderPanel();
        openProbing();
        pick('3');
        moveTo(17);
        pick('4');
        wait();
        view.unmount();
        succeed(0, periodontalPage(18, 1));

        expect(url(1)).toBe(`${PERIODONTAL}/17`);
    });

    it('panel dilepas sebelum jeda 700 ms: simpanan langsung berangkat tepat sekali', () => {
        const view = renderPanel();
        openProbing();
        pick('3');
        view.unmount();

        expect(put).toHaveBeenCalledTimes(1);
        wait();
        expect(put).toHaveBeenCalledTimes(1);
    });

    it('gigi 16 diisi, gigi 17 dibuka lewat grafik lalu diisi sebelum jeda 700 ms: keduanya terkirim (domains/07-odontogram/ui.md §3.4)', () => {
        renderPanel();
        openProbing();
        moveTo(16);
        pick('3');
        fireEvent.click(screen.getByRole('button', { name: /^Gigi 17,/ }));
        fireEvent.click(byTest('periodontal-summary')!);
        pick('4');
        wait();

        expect(url(0)).toBe(`${PERIODONTAL}/16`);
        succeed(0, periodontalPage(16, 1));
        expect(url(1)).toBe(`${PERIODONTAL}/17`);
        expect(put).toHaveBeenCalledTimes(2);
    });

    it('galat baris odontogram dipetakan ke entri yang benar-benar dikirim', () => {
        renderPanel(
            detail(),
            staffOdontogram({ entries: [odontogramRow({ tooth_number: 36 })] }),
        );
        openProbing();
        pick('3');
        closeProbing();
        saveOdontogram();
        succeed(0, periodontalPage(18, 1));
        act(() => {
            callFor(1)[2].onError?.({
                'entries.0.tooth_condition_id':
                    'Kondisi gigi yang dipilih tidak tersedia.',
            });
            callFor(1)[2].onFinish?.();
        });

        expect(byTest('odontogram-entry-36-occlusal-error')?.textContent).toBe(
            'Kondisi gigi yang dipilih tidak tersedia.',
        );
    });
});

describe('versi odontogram yang dipegang (PK-40, D-985)', () => {
    it('versi dari props saat dibuka; sukses memakai versi flash; ditolak tetap versi lama', () => {
        renderPanel(detail(), staffOdontogram({ version: 4 }));
        saveOdontogram();
        succeed(0, odontogramPage(5));
        saveOdontogram();
        reject(1);
        saveOdontogram();

        expect(
            put.mock.calls.map((call) => (call as VisitCall)[1].base_version),
        ).toEqual([4, 5, 5]);
    });

    it('ditolak: teks server di tempat alert dengan "Muat ulang", fokus pindah ke pesan', () => {
        renderPanel();
        saveOdontogram();
        reject(0);

        const alert = byTest('odontogram-error')!;

        expect(alert.textContent).toContain(VERSION_CONFLICT);
        expect(alert.getAttribute('role')).toBe('alert');
        expect(document.activeElement).toBe(alert);
        expect(
            within(alert).getByRole('button', { name: 'Muat ulang' }),
        ).not.toBeNull();
    });

    it('sukses tanpa saved_version yang cocok: belum pasti', () => {
        renderPanel();
        saveOdontogram();
        succeed(0, { flash: {} });

        expect(byTest('odontogram-error')?.textContent).toContain(
            UNCERTAIN_SAVE_TEXT,
        );
    });
});

describe('gigi periodontal yang ditolak atau belum pasti (PK-40, D-985)', () => {
    it('gigi 18 ditolak: pesan bertahan saat pindah gigi, gigi 17 tetap tersimpan, gigi 18 tidak dikirim lagi', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        reject(0);

        expect(status()).toBe(`Gigi 18: ${VERSION_CONFLICT}Muat ulang`);
        moveTo(17);
        expect(status()).toBe(
            `Tersimpan otomatis saat angka diisi.Gigi 18: ${VERSION_CONFLICT}Muat ulang`,
        );
        pick('4');
        wait();
        succeed(1, periodontalPage(17, 1));
        fireEvent.click(
            within(probingPanel()).getByRole('button', {
                name: /Gigi sebelumnya/,
            }),
        );
        pick('2');
        wait();

        expect(put).toHaveBeenCalledTimes(2);
        expect(status()).not.toContain('Tersimpan');
    });

    it('sukses tanpa saved_version yang cocok: belum pasti, tidak menyatakan tersimpan', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        succeed(0, periodontalPage(17, 1));

        expect(status()).toBe(`Gigi 18: ${UNCERTAIN_SAVE_TEXT}Muat ulang`);
    });

    it('banyak gigi: teks sama digabung, teks berbeda jadi baris terpisah', () => {
        renderPanel();
        openProbing();

        for (const [index, tooth] of [18, 17, 16].entries()) {
            moveTo(tooth);
            pick('3');
            wait();
            reject(index);
        }

        moveTo(15);
        pick('3');
        wait();
        succeed(3, { flash: {} });

        expect(status()).toBe(
            `Gigi 15: ${UNCERTAIN_SAVE_TEXT}Gigi 16, 17, dan 18: ${VERSION_CONFLICT}Muat ulang`,
        );
        closeProbing();
        expect(byTest('periodontal-conflict')?.textContent).toContain(
            `Gigi 16, 17, dan 18: ${VERSION_CONFLICT}`,
        );
    });

    it('panel tertutup: pesan yang sama di atas grafik, fokus pindah ke sana', () => {
        renderPanel();
        openProbing();
        pick('3');
        moveTo(17);
        pick('4');
        wait();
        reject(0);
        reject(1);
        closeProbing();

        const alert = byTest('periodontal-conflict')!;

        expect(alert.textContent).toContain(
            `Gigi 17 dan 18: ${VERSION_CONFLICT}`,
        );
        expect(document.activeElement).toBe(alert);
    });
});

describe('"Muat ulang" di panel odontogram (PK-40, D-985)', () => {
    function reloadFromStatus() {
        fireEvent.click(
            within(probingPanel()).getByRole('button', { name: 'Muat ulang' }),
        );
    }

    function rejectTooth18() {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        reject(0);
        moveTo(17);
        pick('4');
    }

    it('simpanan gigi lain yang tertunda dikirim dulu, baru halaman dimuat ulang dan fokus ke tab aktif', () => {
        rejectTooth18();
        reloadFromStatus();

        expect(url(1)).toBe(`${PERIODONTAL}/17`);
        expect(visit).not.toHaveBeenCalled();
        succeed(1, periodontalPage(17, 1));
        expect(visit).toHaveBeenCalledWith(
            window.location.href,
            expect.objectContaining({
                preserveState: false,
                preserveScroll: true,
                replace: true,
            }),
        );

        document.body.insertAdjacentHTML(
            'beforeend',
            '<nav data-test="visit-tabs"><a href="#" aria-current="page">Odontogram</a></nav>',
        );
        act(() => {
            visit.mock.calls[0][1].onSuccess();
            vi.advanceTimersByTime(50);
        });
        expect(document.activeElement?.textContent).toBe('Odontogram');
        document.querySelector('[data-test="visit-tabs"]')?.remove();
    });

    it('kiriman yang ditunggu gagal: muat ulang dibatalkan sekali, klik berikutnya memuat ulang', () => {
        rejectTooth18();
        reloadFromStatus();
        failNetwork(1);

        expect(visit).not.toHaveBeenCalled();
        expect(status()).toContain(
            'Belum tersimpan. Periksa koneksi lalu coba lagi.',
        );
        reloadFromStatus();
        expect(visit).toHaveBeenCalledTimes(1);
    });
});

describe('gigi periodontal yang gagal terkirim (D-987)', () => {
    const NOT_SAVED = 'Belum tersimpan. Periksa koneksi lalu coba lagi.';

    function retry() {
        fireEvent.click(
            within(probingPanel()).getByRole('button', { name: 'Coba lagi' }),
        );
    }

    function reloadFromStatus() {
        fireEvent.click(
            within(probingPanel()).getByRole('button', { name: 'Muat ulang' }),
        );
    }

    /** Kedalaman poket pada body kiriman ke-`index`, terurut. */
    function depths(index: number): number[] {
        return (callFor(index)[1].sites as { probing_depth_mm: number }[])
            .map((site) => site.probing_depth_mm)
            .sort((first, second) => first - second);
    }

    /** Gigi 18 lalu 17 sama-sama gagal jaringan; panel berada di gigi 17. */
    function failTwoTeeth() {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        failNetwork(0);
        moveTo(17);
        pick('4');
        wait();
        failNetwork(1);
    }

    it('16 gagal lalu 17 berhasil: status tetap "Belum tersimpan", "Coba lagi" mengirim gigi 16 dengan nilai terbaru', () => {
        renderPanel();
        openProbing();
        moveTo(16);
        pick('3');
        wait();
        pick('4');
        failNetwork(0);
        fireEvent.click(
            within(probingPanel()).getByRole('button', {
                name: /Gigi sebelumnya/,
            }),
        );
        failNetwork(1);
        pick('5');
        wait();
        succeed(2, periodontalPage(17, 1));

        expect(status()).toBe(`${NOT_SAVED}Coba lagi`);
        closeProbing();
        openProbing();
        expect(status()).toBe(`${NOT_SAVED}Coba lagi`);

        retry();
        expect(put).toHaveBeenCalledTimes(4);
        expect(url(3)).toBe(`${PERIODONTAL}/16`);
        expect(callFor(3)[1]).toMatchObject({ base_version: 0 });
        expect(depths(3)).toEqual([3, 4]);
        succeed(3, periodontalPage(16, 1));
        expect(status()).toBe('Tersimpan.');
    });

    it('dua gigi gagal: "Coba lagi" mengirim keduanya bergantian lewat antrean', () => {
        failTwoTeeth();
        retry();

        expect(put).toHaveBeenCalledTimes(3);
        expect(url(2)).toBe(`${PERIODONTAL}/18`);
        succeed(2, periodontalPage(18, 1));
        expect(url(3)).toBe(`${PERIODONTAL}/17`);
        expect(status()).toBe(`${NOT_SAVED}Coba lagi`);
        succeed(3, periodontalPage(17, 1));
        expect(status()).toBe('Tersimpan.');
    });

    it('"Coba lagi" gagal lagi: gigi tetap dikirim pada klik berikutnya', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        failNetwork(0);
        moveTo(17);
        retry();
        failNetwork(1);

        expect(status()).toBe(`${NOT_SAVED}Coba lagi`);
        retry();
        expect(url(2)).toBe(`${PERIODONTAL}/18`);
    });

    it('jawaban HTTP yang bukan halaman Inertia (hanya `onStart` lalu `onFinish`): status tidak macet di "Menyimpan…"', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        act(() => callFor(0)[2].onStart?.());
        expect(status()).toBe('Menyimpan…');
        act(() => callFor(0)[2].onFinish?.());

        expect(status()).toBe(`${NOT_SAVED}Coba lagi`);
        retry();
        expect(url(1)).toBe(`${PERIODONTAL}/18`);
    });

    it('gigi gagal yang lalu ditolak atau belum pasti keluar dari daftar: pesan giginya yang mengambil alih', () => {
        failTwoTeeth();
        moveTo(16);
        retry();
        reject(2);
        succeed(3, { flash: {} });

        expect(status()).toBe(
            `Tersimpan otomatis saat angka diisi.Gigi 17: ${UNCERTAIN_SAVE_TEXT}Gigi 18: ${VERSION_CONFLICT}Muat ulang`,
        );
    });

    it('gigi gagal yang diubah lalu tersimpan otomatis keluar dari daftar', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        failNetwork(0);
        pick('4');
        wait();
        succeed(1, periodontalPage(18, 1));

        expect(status()).toBe('Tersimpan.');
    });

    it('"Coba lagi" tidak membuang angka gigi lain yang belum terkirim', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        failNetwork(0);
        moveTo(17);
        pick('4');
        retry();
        wait();
        succeed(1, periodontalPage(18, 1));

        expect(url(2)).toBe(`${PERIODONTAL}/17`);
        expect(depths(2)).toEqual([4]);
    });

    it('"Muat ulang" mengirim gigi yang gagal lebih dulu, lalu yang tertunda, baru memuat ulang', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        reject(0);
        moveTo(17);
        pick('4');
        wait();
        failNetwork(1);
        moveTo(16);
        pick('5');
        reloadFromStatus();

        expect(url(2)).toBe(`${PERIODONTAL}/17`);
        succeed(2, periodontalPage(17, 1));
        expect(url(3)).toBe(`${PERIODONTAL}/16`);
        expect(visit).not.toHaveBeenCalled();
        succeed(3, periodontalPage(16, 1));
        expect(visit).toHaveBeenCalledTimes(1);
    });

    it('"Muat ulang" dengan gigi yang gagal lagi: dibatalkan sekali dan statusnya terlihat; klik kedua langsung memuat ulang tanpa mengirim ulang', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        reject(0);
        moveTo(17);
        pick('4');
        wait();
        failNetwork(1);
        reloadFromStatus();
        expect(put).toHaveBeenCalledTimes(3);
        failNetwork(2);

        expect(visit).not.toHaveBeenCalled();
        expect(status()).toBe(
            `${NOT_SAVED}Coba lagiGigi 18: ${VERSION_CONFLICT}Muat ulang`,
        );
        reloadFromStatus();
        expect(visit).toHaveBeenCalledTimes(1);
        expect(put).toHaveBeenCalledTimes(3);
    });

    it('"Muat ulang" dari panel tertutup yang dibatalkan: status dan "Coba lagi" ada saat panel dibuka lagi', () => {
        renderPanel();
        openProbing();
        pick('3');
        wait();
        failNetwork(0);
        moveTo(17);
        pick('4');
        wait();
        reject(1);
        closeProbing();
        fireEvent.click(
            within(byTest('periodontal-conflict')!).getByRole('button', {
                name: 'Muat ulang',
            }),
        );
        expect(url(2)).toBe(`${PERIODONTAL}/18`);
        failNetwork(2);
        expect(visit).not.toHaveBeenCalled();

        openProbing();
        expect(status()).toContain(`${NOT_SAVED}Coba lagi`);
    });
});
