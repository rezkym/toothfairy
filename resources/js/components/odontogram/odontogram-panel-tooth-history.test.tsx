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

import {
    odontogramRow,
    staffOdontogram,
} from '@/test-support/odontogram/odontogram-fixture';
import type { StaffOdontogram } from '@/components/odontogram/odontogram-options';
import { OdontogramPanel } from '@/components/odontogram/odontogram-panel';

// Tab "Riwayat" di panel kanan layar detail gigi: domains/07-odontogram/spec.md §4.12 (ODONTO-04),
// backend.md §5.6 (bentuk jawaban), ui.md §3.3 dan §4 (teks dan keadaan), design/03-layout-navigation-tab.md §7.

const { put, post, visit } = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    visit: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({ router: { put, post, visit } }));

type Reply = { ok?: boolean; status?: number; body?: unknown };
type Pending = {
    url: string;
    init: RequestInit;
    reply: (reply: Reply) => Promise<void>;
};

let requests: Pending[] = [];

beforeEach(() => {
    requests = [];
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    vi.stubGlobal('fetch', (url: string, init: RequestInit) => {
        let resolve: (response: Response) => void = () => {};
        const promise = new Promise<Response>((done) => {
            resolve = done;
        });
        requests.push({
            url,
            init,
            reply: async ({ ok = true, status = 200, body }) => {
                await act(async () => {
                    resolve({
                        ok,
                        status,
                        json: async () => {
                            if (typeof body === 'string') {
                                return JSON.parse(body);
                            }

                            return body;
                        },
                    } as Response);
                    await new Promise((done) => setTimeout(done, 0));
                });
            },
        });

        return promise;
    });
});

afterEach(() => {
    cleanup();
    put.mockReset();
    post.mockReset();
    visit.mockReset();
    vi.unstubAllGlobals();
});

type VisitRow = {
    id: number;
    started_at: string;
    branch_timezone: string;
    doctor_name: string;
    is_current: boolean;
    unchanged: boolean;
    entries: {
        surface: string | null;
        surface_label: string;
        tooth_condition_id: number;
        condition_label: string;
        note: string | null;
    }[];
};

function visitRow(overrides: Partial<VisitRow> = {}): VisitRow {
    return {
        id: 3,
        started_at: '2026-12-12T03:00:00.000000Z',
        branch_timezone: 'Asia/Jakarta',
        doctor_name: 'drg. Sari',
        is_current: false,
        unchanged: false,
        entries: [
            {
                surface: 'occlusal',
                surface_label: 'Oklusal/Insisal',
                tooth_condition_id: 3,
                condition_label: 'Tambalan',
                note: null,
            },
        ],
        ...overrides,
    };
}

/** Contoh: kunjungan ini (tambalan), "Tidak berubah", lalu karies bercatatan. */
const EXAMPLE: VisitRow[] = [
    visitRow({ id: 3, is_current: true }),
    visitRow({
        id: 2,
        started_at: '2026-09-20T03:00:00.000000Z',
        unchanged: true,
        entries: [],
    }),
    visitRow({
        id: 1,
        // 16.30 UTC = 3 Agu 00.30 di Makassar (WITA), tetapi masih 2 Agu 23.30 di Jakarta (WIB).
        started_at: '2026-08-02T16:30:00.000000Z',
        branch_timezone: 'Asia/Makassar',
        doctor_name: 'drg. Andi',
        entries: [
            {
                surface: 'occlusal',
                surface_label: 'Oklusal/Insisal',
                tooth_condition_id: 2,
                condition_label: 'Karies (berlubang)',
                note: 'Ngilu saat minum dingin',
            },
        ],
    }),
];

const page = (
    visits: VisitRow[],
    nextBefore: number | null = null,
    toothNumber = 16,
) => ({ tooth_number: toothNumber, visits, next_before: nextBefore });

function panel(odontogram: StaffOdontogram) {
    return (
        <OdontogramPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Jakarta"
            odontogram={odontogram}
            canRequestChange={false}
        />
    );
}

const openTooth = (number: number) =>
    fireEvent.click(
        screen.getByRole('button', { name: new RegExp(`^Gigi ${number},`) }),
    );

function openDetail(odontogram = staffOdontogram(), tooth = 16) {
    const view = render(panel(odontogram));
    openTooth(tooth);

    return view;
}

const tab = (name: 'Kondisi' | 'Riwayat') => screen.getByRole('tab', { name });

/** Satu klik sungguhan: Radix mengaktifkan tab pada mousedown dan fokus. */
function selectTab(name: 'Kondisi' | 'Riwayat') {
    const element = tab(name);
    fireEvent.mouseDown(element, { button: 0 });
    act(() => element.focus());
    fireEvent.click(element);
}

const switchTooth = (number: number) =>
    fireEvent.click(
        document.querySelector(`[data-test="tooth-scale-${number}"]`)!,
    );

const inspector = () =>
    within(
        document.querySelector<HTMLElement>('[data-test="tooth-inspector"]')!,
    );

const visitCards = () =>
    Array.from(
        document.querySelectorAll<HTMLElement>(
            '[data-test="tooth-history-visit"]',
        ),
    );

const historyUrl = (tooth: number, before?: number) =>
    `/staff/visits/12/odontogram/${tooth}/history${before === undefined ? '' : `?before=${before}`}`;

describe('tab panel kanan', () => {
    it('"Kondisi" aktif saat dibuka tanpa permintaan; klik "Riwayat" = tepat satu permintaan ke gigi itu', () => {
        openDetail();

        expect(tab('Kondisi').getAttribute('aria-selected')).toBe('true');
        expect(tab('Riwayat').getAttribute('aria-selected')).toBe('false');
        expect(
            screen.getByRole('tablist', { name: 'Bagian gigi 16' }),
        ).not.toBeNull();
        fireEvent.mouseEnter(tab('Riwayat'));
        fireEvent.mouseOver(tab('Riwayat'));
        expect(requests).toHaveLength(0);

        selectTab('Riwayat');

        expect(requests).toHaveLength(1);
        expect(requests[0]!.url).toBe(historyUrl(16));
        expect(requests[0]!.init.credentials).toBe('same-origin');
        expect(requests[0]!.init.cache).toBe('no-store');
        expect(requests[0]!.init.headers).toEqual({
            Accept: 'application/json',
        });
    });

    it('isi yang tidak aktif benar-benar tersembunyi dan nama wilayah mengikuti judul yang terlihat', () => {
        openDetail();
        expect(screen.getByRole('region', { name: 'Gigi 16' })).not.toBeNull();

        selectTab('Riwayat');

        expect(screen.queryByRole('heading', { name: 'Gigi 16' })).toBeNull();
        expect(screen.queryByRole('button', { name: /^Patologi/ })).toBeNull();
        expect(
            screen.getByRole('heading', { name: 'Riwayat gigi 16' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('region', { name: 'Riwayat gigi 16' }),
        ).not.toBeNull();
        expect(screen.queryByRole('region', { name: 'Gigi 16' })).toBeNull();
        expect(
            document.querySelectorAll('#tooth-inspector-title'),
        ).toHaveLength(1);
        expect(document.querySelectorAll('#tooth-history-title')).toHaveLength(
            1,
        );
        expect(screen.getByRole('tabpanel').tabIndex).toBe(0);
        expect(screen.getByRole('tabpanel').textContent).toContain(
            'Molar pertama kanan atas',
        );
    });

    it('layar detail ditutup lalu dibuka lagi → kembali ke "Kondisi"', () => {
        openDetail();
        selectTab('Riwayat');

        fireEvent.click(screen.getByRole('button', { name: 'Grafik' }));
        openTooth(16);

        expect(tab('Kondisi').getAttribute('aria-selected')).toBe('true');
        expect(requests).toHaveLength(1);
    });

    it('panah di skala nomor gigi tidak memindah tab, dan Esc dari panel Riwayat menutup layar detail', () => {
        openDetail();
        selectTab('Riwayat');

        fireEvent.keyDown(
            document.querySelector('[data-test="tooth-scale-16"]')!,
            { key: 'ArrowRight' },
        );
        expect(tab('Riwayat').getAttribute('aria-selected')).toBe('true');

        fireEvent.keyDown(screen.getByRole('tabpanel'), { key: 'Escape' });
        expect(document.querySelector('[data-test="tooth-detail"]')).toBeNull();
    });

    it('layar hanya-baca: kedua tab ada dan Riwayat tanpa tombol ubah', async () => {
        openDetail(
            staffOdontogram({
                can: { update: false },
                entries: [odontogramRow({ tooth_number: 16 })],
            }),
        );

        expect(
            screen.getAllByRole('tab').map((item) => item.textContent),
        ).toEqual(['Kondisi', 'Riwayat']);

        selectTab('Riwayat');
        await requests[0]!.reply({ body: page(EXAMPLE) });

        for (const name of ['Ubah', 'Hapus entri', 'Terapkan']) {
            expect(screen.queryByRole('button', { name })).toBeNull();
        }
    });
});

describe('keadaan Riwayat', () => {
    it('memuat pertama: tiga kerangka kartu, aria-busy, teks tersembunyi', () => {
        openDetail();
        selectTab('Riwayat');

        const busy = document.querySelector('[aria-busy="true"]')!;
        expect(busy.textContent).toBe('Memuat riwayat gigi 16');
        expect(busy.querySelectorAll('[data-slot="skeleton"]')).toHaveLength(3);
    });

    it('kosong', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page([]) });

        expect(
            screen.getByText('Belum ada riwayat untuk gigi 16.'),
        ).not.toBeNull();
        expect(document.querySelector('[aria-busy="true"]')).toBeNull();
    });

    it('gagal: pesan alert dan "Coba lagi" meminta lagi', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ ok: false, status: 500 });

        expect(screen.getByRole('alert').textContent).toContain(
            'Gagal memuat riwayat gigi.',
        );
        expect(requests).toHaveLength(1);

        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
        expect(requests).toHaveLength(2);
        expect(requests[1]!.url).toBe(historyUrl(16));
        expect(screen.queryByRole('alert')).toBeNull();

        await requests[1]!.reply({ body: page(EXAMPLE) });
        expect(visitCards()).toHaveLength(3);
    });

    it('jawaban bukan JSON (mis. redirect ke halaman HTML) = gagal, bukan daftar kosong', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: '<!doctype html><html></html>' });

        expect(screen.getByRole('alert').textContent).toContain(
            'Gagal memuat riwayat gigi.',
        );
        expect(screen.queryByText(/Belum ada riwayat/)).toBeNull();
    });

    it('isi: urutan, tanggal per zona cabang, "Kunjungan ini", "Tidak berubah", catatan', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page(EXAMPLE) });

        const [current, unchanged, oldest] = visitCards();
        expect(visitCards()).toHaveLength(3);
        expect(current!.textContent).toContain('12 Des 2026');
        expect(current!.textContent).toContain('drg. Sari');
        expect(current!.textContent).toContain('Kunjungan ini');
        expect(current!.textContent).toContain('Tambalan · Oklusal/Insisal');
        expect(current!.textContent).toContain('TMB');

        expect(unchanged!.textContent).toContain('20 Sep 2026');
        expect(unchanged!.textContent).toContain('Tidak berubah');
        expect(unchanged!.textContent).not.toContain('Kunjungan ini');

        expect(oldest!.textContent).toContain('3 Agu 2026');
        expect(oldest!.textContent).toContain('drg. Andi');
        expect(oldest!.textContent).toContain(
            'Karies (berlubang) · Oklusal/Insisal',
        );
        expect(oldest!.textContent).toContain('Ngilu saat minum dingin');
        expect(oldest!.closest('ol')).not.toBeNull();
    });

    it('kunjungan tanpa kondisi (bukan "Tidak berubah") dan kondisi yang sudah tidak tersedia', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({
            body: page([
                visitRow({ id: 2, entries: [] }),
                visitRow({
                    id: 1,
                    entries: [
                        {
                            surface: null,
                            surface_label: 'Seluruh gigi',
                            tooth_condition_id: 99,
                            condition_label: 'Kondisi lama',
                            note: null,
                        },
                    ],
                }),
            ]),
        });

        const [empty, old] = visitCards();
        expect(empty!.textContent).toContain(
            'Tidak ada kondisi gigi yang dicatat.',
        );
        expect(empty!.textContent).not.toContain('Tidak berubah');
        expect(old!.textContent).toContain('Kondisi lama · Seluruh gigi');
    });
});

describe('pindah gigi dan isian', () => {
    it('tab tetap Riwayat; jawaban gigi 16 yang terlambat tidak tampil di gigi 17', async () => {
        openDetail();
        selectTab('Riwayat');
        switchTooth(17);

        expect(tab('Riwayat').getAttribute('aria-selected')).toBe('true');
        expect(requests.map((request) => request.url)).toEqual([
            historyUrl(16),
            historyUrl(17),
        ]);
        expect(document.querySelector('[aria-busy="true"]')!.textContent).toBe(
            'Memuat riwayat gigi 17',
        );

        await requests[0]!.reply({ body: page(EXAMPLE) });
        expect(visitCards()).toHaveLength(0);
        expect(
            screen.getByRole('heading', { name: 'Riwayat gigi 17' }),
        ).not.toBeNull();
        expect(document.querySelector('[aria-busy="true"]')).not.toBeNull();
    });

    it('jawaban "bagian berikutnya" gigi 16 yang terlambat tidak tampil di gigi 17', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page([visitRow({ id: 9 })], 9) });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Tampilkan kunjungan sebelumnya',
            }),
        );
        switchTooth(17);
        await requests[2]!.reply({ body: page([], null, 17) });
        await requests[1]!.reply({ body: page(EXAMPLE) });

        expect(visitCards()).toHaveLength(0);
        expect(
            screen.getByText('Belum ada riwayat untuk gigi 17.'),
        ).not.toBeNull();
    });

    it('isian yang belum diterapkan utuh sesudah Kondisi → Riwayat → Kondisi', () => {
        openDetail();
        fireEvent.click(screen.getByRole('button', { name: /^Patologi/ }));
        fireEvent.click(screen.getByRole('radio', { name: /Karies/ }));
        fireEvent.click(screen.getByRole('checkbox', { name: /Oklusal/ }));
        fireEvent.change(screen.getByRole('textbox', { name: 'Catatan' }), {
            target: { value: 'Ngilu' },
        });

        selectTab('Riwayat');
        expect(screen.queryByRole('textbox')).toBeNull();
        selectTab('Kondisi');

        expect(
            screen.getByRole('heading', { name: 'Karies (berlubang)' }),
        ).not.toBeNull();
        expect(
            screen.getByRole<HTMLInputElement>('checkbox', { name: /Oklusal/ })
                .checked,
        ).toBe(true);
        expect(
            screen.getByRole<HTMLTextAreaElement>('textbox', {
                name: 'Catatan',
            }).value,
        ).toBe('Ngilu');
        expect(screen.getByRole('button', { name: 'Terapkan' })).not.toBeNull();
    });
});

/** Terapkan karies oklusal pada gigi 16 di draf (belum disimpan). */
function applyCaries() {
    fireEvent.click(screen.getByRole('button', { name: /^Patologi/ }));
    fireEvent.click(screen.getByRole('radio', { name: /Karies/ }));
    fireEvent.click(screen.getByRole('checkbox', { name: /Oklusal/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));
}

describe('simpan dan versi', () => {
    it('versi berubah saat Riwayat terbuka = ambil ulang sekali; daftar lama tetap tampil', async () => {
        const view = openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page(EXAMPLE) });

        view.rerender(panel(staffOdontogram({ version: 1 })));

        expect(requests).toHaveLength(2);
        expect(visitCards()).toHaveLength(3);
        expect(document.querySelector('[aria-busy="true"]')).toBeNull();

        await requests[1]!.reply({ body: page(EXAMPLE.slice(0, 1)) });
        expect(visitCards()).toHaveLength(1);
    });

    it('gagal saat ambil ulang: daftar lama tetap tampil bersama pesan gagal', async () => {
        const view = openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page(EXAMPLE) });
        view.rerender(panel(staffOdontogram({ version: 1 })));
        await requests[1]!.reply({ ok: false, status: 500 });

        expect(screen.getByRole('alert').textContent).toContain(
            'Gagal memuat riwayat gigi.',
        );
        expect(visitCards()).toHaveLength(3);
        expect(requests).toHaveLength(2);

        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
        await requests[2]!.reply({ body: page(EXAMPLE.slice(0, 2)) });
        expect(screen.queryByRole('alert')).toBeNull();
        expect(visitCards()).toHaveLength(2);
    });

    it('versi berubah saat Riwayat tertutup dan "Terapkan" tidak memicu permintaan', () => {
        const view = openDetail();
        applyCaries();
        view.rerender(panel(staffOdontogram({ version: 1 })));

        expect(requests).toHaveLength(0);
    });

    it('simpan yang sedang berjalan tidak terganggu oleh pindah tab', () => {
        openDetail();
        applyCaries();
        fireEvent.click(screen.getByRole('button', { name: 'Grafik' }));
        fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
        openTooth(16);
        selectTab('Riwayat');
        selectTab('Kondisi');

        expect(put).toHaveBeenCalledTimes(1);
        expect(visit).not.toHaveBeenCalled();
        expect(tab('Kondisi').getAttribute('aria-selected')).toBe('true');
    });
});

describe('bagian berikutnya', () => {
    const older = visitRow({
        id: 8,
        started_at: '2026-07-01T03:00:00.000000Z',
    });

    async function openWithMore() {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page([visitRow({ id: 9 })], 9) });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Tampilkan kunjungan sebelumnya',
            }),
        );
    }

    it('menempel di bawah tanpa ganda, tombol nonaktif saat memuat, fokus ke kunjungan baru', async () => {
        await openWithMore();

        expect(requests[1]!.url).toBe(historyUrl(16, 9));
        const button = screen.getByRole<HTMLButtonElement>('button', {
            name: /Tampilkan kunjungan sebelumnya/,
        });
        expect(button.disabled).toBe(true);
        expect(within(button).getByRole('status')).not.toBeNull();

        await requests[1]!.reply({
            body: page([visitRow({ id: 9 }), older]),
        });

        expect(visitCards()).toHaveLength(2);
        expect(visitCards()[1]!.textContent).toContain('1 Jul 2026');
        expect(document.activeElement).toBe(visitCards()[1]);
        expect(
            screen.queryByRole('button', {
                name: /Tampilkan kunjungan sebelumnya/,
            }),
        ).toBeNull();
    });

    it('gagal: daftar tetap, "Coba lagi" memuat bagian yang sama dan berhasil', async () => {
        await openWithMore();
        await requests[1]!.reply({ ok: false, status: 500 });

        expect(screen.getByRole('alert').textContent).toContain(
            'Gagal memuat kunjungan sebelumnya.',
        );
        expect(visitCards()).toHaveLength(1);

        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));
        expect(requests[2]!.url).toBe(historyUrl(16, 9));
        await requests[2]!.reply({ body: page([older]) });

        expect(screen.queryByRole('alert')).toBeNull();
        expect(visitCards()).toHaveLength(2);
        expect(document.activeElement).toBe(visitCards()[1]);
    });

    it('versi berubah saat memuat bagian berikutnya: jawaban lama dibuang', async () => {
        const rendered = openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page([visitRow({ id: 9 })], 9) });
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Tampilkan kunjungan sebelumnya',
            }),
        );
        rendered.rerender(panel(staffOdontogram({ version: 1 })));
        await requests[2]!.reply({ body: page([visitRow({ id: 10 })], 10) });
        await requests[1]!.reply({ body: page([older]) });

        expect(visitCards()).toHaveLength(1);
        expect(inspector().queryByText('1 Jul 2026')).toBeNull();
    });
});

// ui.md §5.5: tombol yang hilang atau nonaktif tidak boleh membawa fokus keluar layar detail, agar Esc tetap menutupnya.
describe('fokus sesudah tombol muat ditekan', () => {
    const detail = () => document.querySelector('[data-test="tooth-detail"]');
    const heading = () =>
        screen.getByRole('heading', { name: 'Riwayat gigi 16' });

    /** Tekan seperti dari keyboard: fokus dulu, lalu aktifkan. */
    function press(name: string) {
        const button = screen.getByRole('button', { name });
        act(() => button.focus());
        fireEvent.click(button);
    }

    function expectEscClosesFromFocus() {
        expect(detail()!.contains(document.activeElement)).toBe(true);
        fireEvent.keyDown(document.activeElement!, { key: 'Escape' });
        expect(detail()).toBeNull();
    }

    async function openWithMore() {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page([visitRow({ id: 9 })], 9) });
    }

    it('"Coba lagi" bagian pertama: fokus ke judul Riwayat', async () => {
        openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ ok: false, status: 500 });

        press('Coba lagi');

        expect(document.activeElement).toBe(heading());
        expectEscClosesFromFocus();
    });

    it('"Tampilkan kunjungan sebelumnya": selama memuat fokus di judul, gagal = fokus ke "Coba lagi"', async () => {
        await openWithMore();

        press('Tampilkan kunjungan sebelumnya');
        expect(document.activeElement).toBe(heading());

        await requests[1]!.reply({ ok: false, status: 500 });
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Coba lagi' }),
        );
        expectEscClosesFromFocus();
    });

    it('"Coba lagi" bagian berikutnya: selama memuat fokus di judul, gagal lagi = fokus ke "Coba lagi"', async () => {
        await openWithMore();
        press('Tampilkan kunjungan sebelumnya');
        await requests[1]!.reply({ ok: false, status: 500 });

        press('Coba lagi');
        expect(document.activeElement).toBe(heading());

        await requests[2]!.reply({ ok: false, status: 500 });
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Coba lagi' }),
        );
        expectEscClosesFromFocus();
    });

    it('gagal sesudah pengguna berpindah: fokus tidak ditarik kembali', async () => {
        await openWithMore();
        press('Tampilkan kunjungan sebelumnya');
        act(() => tab('Riwayat').focus());

        await requests[1]!.reply({ ok: false, status: 500 });

        expect(document.activeElement).toBe(tab('Riwayat'));
    });

    it('ambil ulang sesudah simpan tidak memindah fokus, berhasil maupun gagal', async () => {
        const view = openDetail();
        selectTab('Riwayat');
        await requests[0]!.reply({ body: page(EXAMPLE) });
        const focused = document.activeElement;

        view.rerender(panel(staffOdontogram({ version: 1 })));
        await requests[1]!.reply({ ok: false, status: 500 });
        expect(document.activeElement).toBe(focused);

        view.rerender(panel(staffOdontogram({ version: 2 })));
        await requests[2]!.reply({ body: page(EXAMPLE) });
        expect(document.activeElement).toBe(focused);
    });
});
