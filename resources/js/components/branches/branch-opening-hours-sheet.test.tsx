import {
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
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

import { BranchOpeningHoursSheet } from '@/components/branches/branch-opening-hours-sheet';
import type { OpeningHoursData } from '@/components/branches/opening-hours-types';

const router = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({ router }));

// PK-15, D-621 (domains/02-access-organization/ui.md §2.7, design/04-components/05-overlays-feedback.md §2, §8): sheet "Jam buka {cabang}" di admin/branches —
// tujuh hari Senin–Minggu dengan kotak centang buka/tutup dan dua isian jam yang aktif hanya saat hari buka, "Jam buka belum diatur.", daftar baris pengecualian
// urut tanggal (Ubah dan menu titik tiga berisi Hapus hanya untuk tanggal yang belum lewat), simpan lewat tombol di footer SheetActions: PUT admin/branches/{id}/opening-hours.
const DAY_NAMES = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];

function day(dayOfWeek: number, open: [string, string] | null) {
    return {
        day_of_week: dayOfWeek,
        is_open: open !== null,
        opens_at: open?.[0] ?? null,
        closes_at: open?.[1] ?? null,
    };
}

const CONFIGURED: OpeningHoursData = {
    timezone: 'Asia/Makassar',
    configured: true,
    days: [
        day(1, ['08:00', '16:00']),
        day(2, ['08:00', '16:00']),
        day(3, null),
        day(4, null),
        day(5, null),
        day(6, ['09:00', '13:30']),
        day(7, null),
    ],
    exceptions: [
        {
            id: 11,
            date: '2026-12-13',
            is_closed: true,
            opens_at: null,
            closes_at: null,
            reason: 'Sudah dipakai',
            is_past: true,
        },
        {
            id: 12,
            date: '2026-12-25',
            is_closed: true,
            opens_at: null,
            closes_at: null,
            reason: 'Natal',
            is_past: false,
        },
        {
            id: 13,
            date: '2026-12-30',
            is_closed: false,
            opens_at: '07:00',
            closes_at: '20:00',
            reason: null,
            is_past: false,
        },
    ],
};

const EMPTY: OpeningHoursData = {
    timezone: 'Asia/Makassar',
    configured: false,
    days: [1, 2, 3, 4, 5, 6, 7].map((dayOfWeek) => day(dayOfWeek, null)),
    exceptions: [],
};

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

function exceptionRows(): HTMLElement[] {
    return [
        ...document.querySelectorAll<HTMLElement>(
            '[data-test^="opening-exception-"]',
        ),
    ].filter((row) => /^opening-exception-\d+$/.test(row.dataset.test ?? ''));
}

const fetchMock = vi.fn();
const onOpenChange = vi.fn();

function json(body: unknown, status = 200) {
    return Promise.resolve(
        new Response(JSON.stringify(body), {
            status,
            headers: { 'Content-Type': 'application/json' },
        }),
    );
}

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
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
    fetchMock.mockReset();
    onOpenChange.mockReset();
    Object.values(router).forEach((mock) => mock.mockReset());
    vi.unstubAllGlobals();
});

function renderSheet() {
    return render(
        <BranchOpeningHoursSheet
            branch={{ id: 4, name: 'Cabang Alpha', timezone: 'Asia/Makassar' }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('BranchOpeningHoursSheet (D-621)', () => {
    it('judul memuat nama cabang, deskripsi zona waktu cabang, dan memuat JSON dari endpoint show dengan state memuat', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();

        expect(screen.getByText('Jam buka Cabang Alpha')).not.toBeNull();
        expect(screen.getByText(/WITA/)).not.toBeNull();
        expect(screen.getByText('Memuat jam buka')).not.toBeNull();
        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
        expect(fetchMock.mock.calls[0][0]).toBe(
            '/admin/branches/4/opening-hours',
        );
        expect(fetchMock.mock.calls[0][1].headers.Accept).toBe(
            'application/json',
        );
    });

    it('galat memuat: pesan di dalam blok dan "Coba lagi" yang memuat ulang', async () => {
        fetchMock
            .mockReturnValueOnce(json({}, 500))
            .mockReturnValue(json(CONFIGURED));
        renderSheet();

        expect(
            await screen.findByText('Gagal memuat jam buka.'),
        ).not.toBeNull();
        expect(screen.getByRole('alert').textContent).toContain(
            'Gagal memuat jam buka.',
        );
        expect(
            screen.queryByRole('button', { name: 'Simpan jam buka' }),
        ).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));

        expect(await screen.findByLabelText('Senin')).not.toBeNull();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('tujuh baris Senin sampai Minggu, masing-masing punya kotak centang hari dan isian Jam buka dan Jam tutup', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        DAY_NAMES.forEach((name) =>
            expect(screen.getByLabelText(name)).not.toBeNull(),
        );
        expect(screen.getAllByLabelText('Jam buka')).toHaveLength(7);
        expect(screen.getAllByLabelText('Jam tutup')).toHaveLength(7);
        expect(
            screen.getAllByLabelText('Jam buka')[0].getAttribute('type'),
        ).toBe('text');
    });

    // PK-65b, D-766, design/04-components/01-buttons-forms.md §9: empat belas isian jam memakai `TimeInput` bersama (ikon jam, teks numerik 24 jam, tanpa tampilan bawaan peramban).
    it('PK-65b, D-766: semua isian Jam buka dan Jam tutup berikon Clock, teks numerik 24 jam, tanpa tampilan bawaan peramban', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');
        const inputs = [
            ...screen.getAllByLabelText('Jam buka'),
            ...screen.getAllByLabelText('Jam tutup'),
        ] as HTMLInputElement[];

        expect(inputs).toHaveLength(14);
        inputs.forEach((input) => {
            expect(input.type).toBe('text');
            expect(input.getAttribute('inputmode')).toBe('numeric');
            expect(input.hasAttribute('step')).toBe(false);
            expect(input.className).toContain('tabular-nums');
            expect(
                input
                    .parentElement!.querySelector('svg')
                    ?.getAttribute('class'),
            ).toContain('lucide-clock');
        });
    });

    // design/04-components/01-buttons-forms.md §6: nilai yang baru tersimpan lewat tombol memakai kotak centang, bukan saklar.
    it('buka/tutup per hari adalah kotak centang dengan label nama hari, dan tanpa saklar', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        expect(screen.getAllByRole('checkbox')).toHaveLength(7);
        expect(screen.queryAllByRole('switch')).toHaveLength(0);
        expect(
            screen
                .getByRole('checkbox', { name: 'Senin' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('checkbox', { name: 'Rabu' })
                .getAttribute('aria-checked'),
        ).toBe('false');
    });

    // design/04-components/01-buttons-forms.md §11 (SheetActions): tombol utama dan "Kembali" di footer, hanya setelah data termuat.
    it('footer SheetActions: "Simpan jam buka" (submit) dan "Kembali" (menutup sheet) hanya setelah data termuat', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();

        expect(byTest('save-opening-hours-button')).toBeNull();
        expect(byTest('cancel-opening-hours-button')).toBeNull();

        await screen.findByLabelText('Senin');

        const save = byTest('save-opening-hours-button')!;
        expect(save.getAttribute('type')).toBe('submit');
        expect(save.textContent).toBe('Simpan jam buka');
        expect(save.closest('form')).not.toBeNull();
        expect(byTest('cancel-opening-hours-button')?.textContent).toBe(
            'Kembali',
        );

        fireEvent.click(byTest('cancel-opening-hours-button')!);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    // design/06-accessibility.md §Nama aksesibel: tujuh pasang isian sama-sama berlabel "Jam buka" dan "Jam tutup", jadi tiap hari adalah grup bernama hari itu.
    it('tiap baris hari adalah grup bernama hari itu yang memuat kotak centang dan kedua isian jamnya', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        expect(screen.getAllByRole('group')).toHaveLength(7);
        DAY_NAMES.forEach((name, index) => {
            const group = screen.getByRole('group', {
                name: `Jam buka ${name}`,
            });

            expect(
                byTest(`opening-day-row-${index + 1}`)?.contains(group),
            ).toBe(true);
            expect(within(group).getByLabelText(name)).not.toBeNull();
            expect(within(group).getByLabelText('Jam buka')).not.toBeNull();
            expect(within(group).getByLabelText('Jam tutup')).not.toBeNull();
        });
    });

    it('hari buka terisi jam dari server; isian jam nonaktif untuk hari tutup dan aktif setelah dibuka', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');
        const opens = screen.getAllByLabelText(
            'Jam buka',
        ) as HTMLInputElement[];
        const closes = screen.getAllByLabelText(
            'Jam tutup',
        ) as HTMLInputElement[];

        expect(opens[0].value).toBe('08.00');
        expect(closes[5].value).toBe('13.30');
        expect(opens[0].disabled).toBe(false);
        expect(opens[2].disabled).toBe(true);
        expect(closes[2].disabled).toBe(true);

        fireEvent.click(screen.getByLabelText('Rabu'));

        expect(opens[2].disabled).toBe(false);
        expect(closes[2].disabled).toBe(false);
    });

    it('"Jam buka belum diatur." tampil di atas bagian mingguan hanya bila cabang belum punya jam buka', async () => {
        fetchMock.mockReturnValueOnce(json(EMPTY));
        const { unmount } = renderSheet();

        expect(
            await screen.findByText('Jam buka belum diatur.'),
        ).not.toBeNull();
        unmount();

        fetchMock.mockReturnValueOnce(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');
        expect(screen.queryByText('Jam buka belum diatur.')).toBeNull();
    });

    it('satu tombol utama "Simpan jam buka" mengirim PUT dengan tujuh hari; hari tutup berjam null', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        fireEvent.change(screen.getAllByLabelText('Jam tutup')[0], {
            target: { value: '17:00' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan jam buka' }),
        );

        expect(router.put).toHaveBeenCalledTimes(1);
        const [url, data] = router.put.mock.calls[0];
        expect(url).toBe('/admin/branches/4/opening-hours');
        expect(data.days).toHaveLength(7);
        expect(data.days[0]).toEqual({
            day_of_week: 1,
            is_open: true,
            opens_at: '08:00',
            closes_at: '17:00',
        });
        expect(data.days[2]).toEqual({
            day_of_week: 3,
            is_open: false,
            opens_at: null,
            closes_at: null,
        });
    });

    it('galat validasi server tampil di bawah isian hari yang bersangkutan dengan aria-invalid dan fokus ke isian itu', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan jam buka' }),
        );

        router.put.mock.calls[0][2].onError({
            'days.1.closes_at': 'Jam tutup harus setelah jam buka.',
        });

        const message = await screen.findByText(
            'Jam tutup harus setelah jam buka.',
        );
        const closes = screen.getAllByLabelText('Jam tutup')[1];
        expect(closes.getAttribute('aria-invalid')).toBe('true');
        expect(closes.getAttribute('aria-describedby')).toBe(
            message.closest('[id]')?.id,
        );
        await waitFor(() => expect(document.activeElement).toBe(closes));
    });

    it('sukses simpan memuat ulang data tanpa menutup sheet', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan jam buka' }),
        );

        router.put.mock.calls[0][2].onSuccess();

        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
        expect(onOpenChange).not.toHaveBeenCalledWith(false);
    });
});

describe('Bagian "Pengecualian tanggal" (D-621, D-622)', () => {
    it('daftar urut seperti dari server dengan tanggal ringkas, jenis (Tutup atau Buka HH.MM–HH.MM), dan keterangan', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        const rows = exceptionRows();
        expect(rows.map((row) => row.getAttribute('data-test'))).toEqual([
            'opening-exception-11',
            'opening-exception-12',
            'opening-exception-13',
        ]);
        expect(within(rows[1]).getByText('25 Des 2026')).not.toBeNull();
        expect(within(rows[1]).getByText('Tutup')).not.toBeNull();
        expect(within(rows[1]).getByText('Natal')).not.toBeNull();
        expect(within(rows[2]).getByText('Buka 07.00–20.00')).not.toBeNull();
    });

    it('Ubah dan Hapus hanya untuk tanggal yang belum lewat; tanggal lewat tampil tanpa aksi', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        expect(byTest('edit-opening-exception-11')).toBeNull();
        expect(byTest('opening-exception-11-menu')).toBeNull();
        expect(
            within(byTest('opening-exception-11')!).getByText('Sudah lewat'),
        ).not.toBeNull();
        expect(byTest('edit-opening-exception-12')).not.toBeNull();
        expect(byTest('opening-exception-13-menu')).not.toBeNull();
    });

    // design/04-components/03-tables-lists.md §Daftar baris dan §Aksi baris: daftar baris di dalam sheet (bukan tabel), satu aksi utama dan sisanya di menu titik tiga.
    it('daftar pengecualian adalah daftar baris tanpa tabel; Hapus ada di menu "Menu pengecualian {tanggal}"', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        expect(document.querySelector('table')).toBeNull();
        expect(byTest('opening-exception-12')?.tagName).toBe('LI');
        expect(byTest('delete-opening-exception-12')).toBeNull();

        fireEvent.keyDown(
            screen.getByRole('button', {
                name: 'Menu pengecualian 25 Des 2026',
            }),
            { key: 'Enter' },
        );

        expect(screen.getByRole('menuitem', { name: 'Hapus' })).not.toBeNull();
    });

    it('tanpa pengecualian: keadaan kosong bertulisan dan tombol "Tambah pengecualian" tetap ada', async () => {
        fetchMock.mockReturnValue(json(EMPTY));
        renderSheet();

        expect(
            await screen.findByText('Belum ada pengecualian tanggal.'),
        ).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Tambah pengecualian' }),
        ).not.toBeNull();
    });

    it('"Tambah pengecualian" membuka dialog; Hapus membuka dialog konfirmasi bernama tanggal', async () => {
        fetchMock.mockReturnValue(json(CONFIGURED));
        renderSheet();
        await screen.findByLabelText('Senin');

        fireEvent.click(
            screen.getByRole('button', { name: 'Tambah pengecualian' }),
        );
        expect(
            await screen.findByRole('dialog', { name: 'Tambah pengecualian' }),
        ).not.toBeNull();
        fireEvent.click(
            within(
                screen.getByRole('dialog', { name: 'Tambah pengecualian' }),
            ).getByRole('button', { name: 'Kembali' }),
        );

        await waitFor(() =>
            expect(byTest('opening-exception-12-menu')).not.toBeNull(),
        );
        fireEvent.keyDown(byTest('opening-exception-12-menu')!, {
            key: 'Enter',
        });
        fireEvent.click(screen.getByRole('menuitem', { name: 'Hapus' }));
        expect(
            await screen.findByText('Hapus pengecualian 25 Des 2026?'),
        ).not.toBeNull();
    });
});
