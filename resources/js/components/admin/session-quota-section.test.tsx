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

import { SessionQuotaSection } from '@/components/admin/session-quota-section';
import type { SessionQuotaRow } from '@/components/admin/session-quota-types';

const router = vi.hoisted(() => ({ get: vi.fn(), patch: vi.fn() }));

// `useDataTable` membaca `usePage().url` (pola ToothConditionTable); `router.patch` dipakai dialog simpan.
vi.mock('@inertiajs/react', () => ({
    router,
    usePage: () => ({
        url: '/admin/settings',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeEach(() => {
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
    router.get.mockReset();
    router.patch.mockReset();
    vi.unstubAllGlobals();
});

// PK-29, D-624, D-625 (domains/11-admin-settings/ui.md §1.B, §2.B; design/04-components/01-buttons-forms.md §5, design/06-accessibility.md §Nama
// aksesibel, field, dan perubahan dinamis): seksi "Kuota per cabang" — Data Table penuh tanpa cari dan paginasi, kolom Cabang, Kuota awal,
// Batas maksimal, Aksi (judul hanya untuk pembaca layar) dengan keterangan perubahan di bawah nama cabang (D-760); tombol "Terapkan ke semua cabang" hanya bila diizinkan;
// dialog Ubah/Terapkan dengan galat lalu bantuan di aria-describedby.
const ROWS: SessionQuotaRow[] = [
    {
        branch_id: 4,
        branch_name: 'Cabang Alpha',
        timezone: 'Asia/Makassar',
        initial_capacity: 5,
        max_capacity: 10,
        updated_by_name: null,
        updated_at: null,
    },
    {
        branch_id: 7,
        branch_name: 'Cabang Beta',
        timezone: 'Asia/Jakarta',
        initial_capacity: 7,
        max_capacity: 12,
        updated_by_name: 'Admin Beta',
        updated_at: '2026-12-14T03:00:00.000000Z',
    },
];
const DEFAULTS = { initial_capacity: 5, max_capacity: 10 };

function renderSection(canApplyToAll = true, rows = ROWS) {
    return render(
        <SessionQuotaSection
            rows={rows}
            defaults={DEFAULTS}
            canApplyToAll={canApplyToAll}
        />,
    );
}

/** Keterangan perubahan di bawah nama cabang (D-760), dicari lewat `data-test`; teksnya dicocokkan penuh terhadap textContent. */
function updatedCell(branchId: number): HTMLElement {
    return document.querySelector(
        `[data-test="session-quota-updated-${branchId}"]`,
    ) as HTMLElement;
}

function updatedCellText(branchId: number): string | null {
    return updatedCell(branchId).textContent;
}

function dialog(name: string): HTMLElement {
    return screen.getByRole('dialog', { name });
}

describe('SessionQuotaSection: tampilan (D-624)', () => {
    it('seksi "Kuota per cabang" dengan deskripsi baku dan panel berisi tabel', () => {
        renderSection();

        const section = document.querySelector(
            '[data-test="settings-section-session-quota"]',
        );
        expect(section?.querySelector('h2')?.textContent).toBe(
            'Kuota per cabang',
        );
        expect(
            section?.querySelector('[data-test="settings-section-label"]')
                ?.textContent,
        ).toContain(
            'Kuota awal terisi otomatis di form sesi, jadwal praktik, dan onboarding. Batas maksimal adalah kuota terbesar untuk satu sesi. Mengubah nilai tidak mengubah sesi dan jadwal yang sudah ada.',
        );
        expect(
            section?.querySelector('[data-test="session-quota-table"]'),
        ).not.toBeNull();
    });

    it('D-760, domains/11-admin-settings/ui.md §2: kepala kolom hanya Cabang, Kuota awal, Batas maksimal, dan "Aksi" untuk pembaca layar', () => {
        renderSection();

        const heads = within(screen.getByRole('table'))
            .getAllByRole('columnheader')
            .map((head) => [
                head.textContent,
                head.querySelector('.sr-only') !== null,
            ]);

        expect(heads).toEqual([
            ['Cabang', false],
            ['Kuota awal', false],
            ['Batas maksimal', false],
            ['Aksi', true],
        ]);
    });

    it('satu baris per cabang urut prop; angka rata kanan tabular; tanpa kolom cari dan paginasi', () => {
        renderSection();

        const rows = [
            ...document.querySelectorAll<HTMLElement>(
                '[data-test^="session-quota-row-"]',
            ),
        ];
        expect(rows.map((row) => row.dataset.test)).toEqual([
            'session-quota-row-4',
            'session-quota-row-7',
        ]);
        expect(within(rows[0]).getByText('Cabang Alpha')).not.toBeNull();
        const initial = within(rows[1]).getByText('7');
        const max = within(rows[1]).getByText('12');
        for (const number of [initial, max]) {
            expect(number.closest('td')?.className).toContain('tabular-nums');
            expect(number.closest('td')?.className).toContain('text-right');
        }
        expect(screen.queryByRole('searchbox')).toBeNull();
        expect(document.querySelector('[data-slot="pagination"]')).toBeNull();
    });

    // design/04-components/04-data-table.md §Layout container (D-330): panel Pengaturan sistem berbagi baris dengan label, jadi bentuk tabel mengikuti lebar
    // panel (@container 35rem), bukan lebar layar; judul kolom angka tidak terlipat.
    it('tata letak kontainer: pembungkus @container, sel dan judul memakai varian @table (bukan md:), judul kolom angka satu baris', () => {
        renderSection();

        const table = screen.getByRole('table');

        expect(table.closest('.\\@container')).not.toBeNull();
        table
            .querySelectorAll<HTMLElement>('th, td')
            .forEach((cell) => expect(cell.className).not.toContain('md:'));

        ['Kuota awal', 'Batas maksimal'].forEach((name) => {
            const head = within(table).getByRole('columnheader', { name });

            expect(head.className).toContain('whitespace-nowrap');
            expect(head.className).toContain('@table:text-right');
        });
    });

    it('D-760, domains/11-admin-settings/ui.md §2: keterangan perubahan di sel yang sama dengan nama cabang, sesudah nama: "Diubah {nama}, {tanggal jam}" di zona cabang', () => {
        renderSection();

        const note = updatedCell(7);
        const cell = note.closest('td')!;
        const name = within(cell).getByText('Cabang Beta');

        expect(updatedCellText(7)).toBe(
            'Diubah Admin Beta, 14 Des 2026, 10.00',
        );
        expect(cell.contains(name)).toBe(true);
        expect(
            name.compareDocumentPosition(note) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('D-760: "Belum pernah diubah" di sel yang sama dengan nama cabang', () => {
        renderSection();

        const cell = updatedCell(4).closest('td')!;

        expect(updatedCellText(4)).toBe('Belum pernah diubah');
        expect(within(cell).getByText('Cabang Alpha')).not.toBeNull();
    });

    it('D-760: teks keterangan perubahan muncul tepat satu kali per baris', () => {
        renderSection();

        const row = document.querySelector(
            '[data-test="session-quota-row-7"]',
        )!;

        expect(
            row.querySelectorAll('[data-test^="session-quota-updated-"]'),
        ).toHaveLength(1);
        expect(row.textContent!.match(/Diubah Admin Beta/g)).toHaveLength(1);
    });

    it('D-760: tanpa nama pengubah tetapi waktu terisi tampil "Belum pernah diubah"', () => {
        renderSection(true, [
            {
                ...ROWS[0],
                updated_by_name: null,
                updated_at: '2026-12-14T03:00:00.000000Z',
            },
        ]);

        expect(updatedCellText(4)).toBe('Belum pernah diubah');
    });

    it('T7, D-760, domains/11-admin-settings/ui.md §2: tanggal dan jam di keterangan di bawah nama cabang satu elemen utuh terpisah dari nama (tidak terlipat dijaga Browser)', () => {
        renderSection();

        const cell = updatedCell(7);
        const date = [...cell.querySelectorAll('span')].find(
            (span) => span.textContent === '14 Des 2026, 10.00',
        );
        expect(date).toBeDefined();
        expect(date!.textContent).toBe('14 Des 2026, 10.00');
        expect(cell.contains(date!)).toBe(true);
        expect(date!.textContent).not.toContain('Admin Beta');
    });

    it('zona cabang dipakai untuk jam: cabang WITA menampilkan jam lokalnya', () => {
        renderSection(true, [
            {
                ...ROWS[0],
                updated_by_name: 'Admin Alpha',
                updated_at: '2026-12-14T03:00:00.000000Z',
            },
        ]);

        expect(updatedCellText(4)).toBe(
            'Diubah Admin Alpha, 14 Des 2026, 11.00',
        );
    });

    it('tombol baris "Ubah" bernama aksesibel "Ubah kuota {cabang}"', () => {
        renderSection();

        const button = screen.getByRole('button', {
            name: 'Ubah kuota Cabang Alpha',
        });
        expect(button.textContent).toBe('Ubah');
        expect(button.className).toContain('h-11');
        expect(button.className).toContain('md:h-8');
        expect(
            screen.getByRole('button', { name: 'Ubah kuota Cabang Beta' }),
        ).not.toBeNull();
    });

    it('tombol "Terapkan ke semua cabang" (outline) ada bila diizinkan dan tidak ada bila tidak', () => {
        renderSection(true);
        const apply = screen.getByRole('button', {
            name: 'Terapkan ke semua cabang',
        });
        expect(apply.getAttribute('data-variant')).toBe('outline');
        expect(
            apply.compareDocumentPosition(screen.getByRole('table')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        cleanup();
        renderSection(false);
        expect(
            screen.queryByRole('button', { name: 'Terapkan ke semua cabang' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Ubah kuota Cabang Alpha' }),
        ).not.toBeNull();
    });

    it('tanpa baris tabel tetap tampil dengan keadaan kosong', () => {
        renderSection(false, []);

        expect(screen.getByRole('table')).not.toBeNull();
        expect(screen.getByText('Belum ada cabang.')).not.toBeNull();
    });
});

describe('SessionQuotaSection: dialog Ubah kuota (D-625)', () => {
    function openEdit(name = 'Cabang Beta') {
        renderSection();
        fireEvent.click(
            screen.getByRole('button', { name: `Ubah kuota ${name}` }),
        );

        return dialog(`Ubah kuota ${name}`);
    }

    it('judul "Ubah kuota {cabang}", dua isian terisi dari baris, bantuan baku, tombol Kembali dan Simpan kuota', () => {
        const ui = within(openEdit());

        expect(
            (ui.getByLabelText('Kuota awal') as HTMLInputElement).value,
        ).toBe('7');
        expect(
            (ui.getByLabelText('Batas maksimal') as HTMLInputElement).value,
        ).toBe('12');
        expect(
            document.querySelector('#initial_capacity-help')?.textContent,
        ).toBe(
            'Terisi otomatis di form sesi dan jadwal baru. Tidak boleh melebihi batas maksimal.',
        );
        expect(document.querySelector('#max_capacity-help')?.textContent).toBe(
            'Kuota terbesar untuk satu sesi.',
        );
        expect(ui.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(ui.getByRole('button', { name: 'Simpan kuota' })).not.toBeNull();
        expect(
            ui.queryByText(/Sesi dan jadwal yang sudah ada tidak berubah\./),
        ).toBeNull();
    });

    it('isian numerik, aria-describedby menunjuk bantuan saja bila tanpa galat', () => {
        openEdit();

        for (const field of ['initial_capacity', 'max_capacity']) {
            const element = document.querySelector(`#${field}`);
            expect(element?.getAttribute('inputmode')).toBe('numeric');
            expect(element?.getAttribute('aria-invalid')).toBeNull();
            expect(element?.getAttribute('aria-describedby')).toBe(
                `${field}-help`,
            );
        }
    });

    it('simpan: PATCH admin/settings/session-quotas/{id} dengan dua nilai', () => {
        const ui = within(openEdit('Cabang Alpha'));

        fireEvent.change(ui.getByLabelText('Kuota awal'), {
            target: { value: '6' },
        });
        fireEvent.change(ui.getByLabelText('Batas maksimal'), {
            target: { value: '14' },
        });
        fireEvent.click(ui.getByRole('button', { name: 'Simpan kuota' }));

        expect(router.patch).toHaveBeenCalledTimes(1);
        const [url, data] = router.patch.mock.calls[0];
        expect(url).toBe('/admin/settings/session-quotas/4');
        expect(data).toEqual({ initial_capacity: '6', max_capacity: '14' });
    });

    it('galat server tampil di bawah isiannya dengan aria-invalid, aria-describedby galat lalu bantuan, dan fokus ke isian pertama bergalat', async () => {
        const ui = within(openEdit());
        fireEvent.click(ui.getByRole('button', { name: 'Simpan kuota' }));
        const options = router.patch.mock.calls[0][2];

        await act(async () =>
            options.onError({
                initial_capacity:
                    'Kuota awal tidak boleh melebihi batas maksimal.',
                max_capacity: 'Batas maksimal minimal 1.',
            }),
        );

        const initial = document.querySelector('#initial_capacity');
        const max = document.querySelector('#max_capacity');
        expect(
            document.querySelector('#initial_capacity-error')?.textContent,
        ).toBe('Kuota awal tidak boleh melebihi batas maksimal.');
        expect(document.querySelector('#max_capacity-error')?.textContent).toBe(
            'Batas maksimal minimal 1.',
        );
        expect(initial?.getAttribute('aria-invalid')).toBe('true');
        expect(initial?.getAttribute('aria-describedby')).toBe(
            'initial_capacity-error initial_capacity-help',
        );
        expect(max?.getAttribute('aria-describedby')).toBe(
            'max_capacity-error max_capacity-help',
        );
        expect(document.activeElement).toBe(initial);
    });

    it('berhasil: dialog menutup dan tidak menyimpan galat lama saat dibuka lagi', async () => {
        const ui = within(openEdit());
        fireEvent.click(ui.getByRole('button', { name: 'Simpan kuota' }));
        const options = router.patch.mock.calls[0][2];
        await act(async () =>
            options.onError({ initial_capacity: 'Isi kuota awal.' }),
        );
        await act(async () => options.onSuccess());

        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.click(
            screen.getByRole('button', { name: 'Ubah kuota Cabang Beta' }),
        );
        expect(document.querySelector('#initial_capacity-error')).toBeNull();
    });

    it('Kembali menutup dialog tanpa menyimpan', () => {
        const ui = within(openEdit());

        fireEvent.click(ui.getByRole('button', { name: 'Kembali' }));

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(router.patch).not.toHaveBeenCalled();
    });
});

describe('SessionQuotaSection: dialog Terapkan ke semua cabang (D-623)', () => {
    function openApply() {
        renderSection();
        fireEvent.click(
            screen.getByRole('button', { name: 'Terapkan ke semua cabang' }),
        );

        return dialog('Terapkan kuota ke semua cabang');
    }

    it('judul, kalimat akibat, isian terisi dari bawaan, tombol Kembali dan "Terapkan ke semua cabang"', () => {
        const ui = within(openApply());

        expect(
            ui.getByText(
                'Kuota awal dan batas maksimal semua cabang diganti dengan nilai ini. Sesi dan jadwal yang sudah ada tidak berubah.',
            ),
        ).not.toBeNull();
        expect(
            (ui.getByLabelText('Kuota awal') as HTMLInputElement).value,
        ).toBe('5');
        expect(
            (ui.getByLabelText('Batas maksimal') as HTMLInputElement).value,
        ).toBe('10');
        expect(ui.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            ui.getByRole('button', { name: 'Terapkan ke semua cabang' }),
        ).not.toBeNull();
    });

    it('terapkan: PATCH admin/settings/session-quotas dengan dua nilai', () => {
        const ui = within(openApply());

        fireEvent.change(ui.getByLabelText('Kuota awal'), {
            target: { value: '8' },
        });
        fireEvent.click(
            ui.getByRole('button', { name: 'Terapkan ke semua cabang' }),
        );

        const [url, data] = router.patch.mock.calls[0];
        expect(url).toBe('/admin/settings/session-quotas');
        expect(data).toEqual({ initial_capacity: '8', max_capacity: '10' });
    });
});
