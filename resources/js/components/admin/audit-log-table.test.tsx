import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ComponentProps } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AuditLogTable } from '@/components/admin/audit-log-table';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/admin/audit-log' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: pageState.url,
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    pageState.url = '/admin/audit-log';
});

afterEach(() => {
    cleanup();
    get.mockClear();
});

// Harapan: design/06 §5 baris `admin/audit-log` (tabel: waktu, pengguna, aksi, objek; tanpa tombol utama), kontrak D-218 (`logs.data[]`:
// `causer` null = "Tanpa pengguna (tamu)", `subject` {type_label, id}), keputusan D-219 (a)/(b): Waktu `d MMM yyyy, HH.mm` zona klinik
// (design/07 §3, D-73); Aksi = action_label + subline log_label; Objek "{type_label} #{id}" / "—"; tombol ghost "Detail" ber-aria-label
// "Lihat detail {aksi}, {waktu}" sebagai pemicu keyboard, baris juga bisa diklik; hanya tombol Detail (tanpa ubah/hapus); design/03 §6
// (ponsel: field pindah ke baris 2, tidak hilang). D-265 / design/04 §7.1a: urut kolom Waktu dan Pengguna (id kolom `time`, `causer`),
// `aria-sort`, filter lain terbawa saat urut, pilih baris, paginasi `audit-log-pagination`, keadaan kosong milik halaman.
function entry(overrides: Partial<AuditLogEntry> = {}): AuditLogEntry {
    return {
        id: 41,
        created_at: '2026-11-14T02:00:00.000000Z',
        log_name: 'consents',
        log_label: 'Teks persetujuan',
        description: 'publish_consent_text',
        action_label: 'Aktifkan teks persetujuan',
        causer: { id: 3, name: 'Rina Superadmin' },
        subject: { type_label: 'Teks persetujuan', id: 7 },
        detail: {
            restricted: false,
            info: [],
            before: null,
            after: null,
            changed_fields: null,
        },
        ...overrides,
    };
}

const EMPTY_STATE = <p data-test="audit-log-empty">Belum ada catatan audit.</p>;

function renderTable(
    logs: Paginated<AuditLogEntry> = singlePage([entry()]),
    onOpen = vi.fn(),
) {
    render(
        <AuditLogTable logs={logs} onOpen={onOpen} emptyState={EMPTY_STATE} />,
    );

    return onOpen;
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function cell(id: number, name: string): HTMLElement {
    return byTest(`audit-log-${id}-${name}`);
}

describe('AuditLogTable (D-219 a, b)', () => {
    it('kepala kolom Waktu, Pengguna, Aksi, Objek, dan kolom tombol hanya untuk pembaca layar', () => {
        renderTable();

        const heads = within(screen.getByRole('table')).getAllByRole(
            'columnheader',
        );

        expect(heads).toHaveLength(6);
        expect(
            screen.getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            }),
        ).toBeTruthy();
        expect(
            ['Waktu', 'Pengguna', 'Aksi', 'Objek'].map((title) =>
                heads.some((head) => head.textContent?.startsWith(title)),
            ),
        ).toEqual([true, true, true, true]);
        expect(heads[5].textContent).toBe('Detail');
        expect(heads[5].querySelector('.sr-only')).not.toBeNull();
    });

    it('baris: waktu zona klinik, pelaku, aksi + jenis log, objek "{tipe} #{id}"', () => {
        renderTable();

        expect(cell(41, 'time').textContent).toBe('14 Nov 2026, 09.00');
        expect(cell(41, 'causer').textContent).toBe('Rina Superadmin');
        expect(cell(41, 'action').textContent).toContain(
            'Aktifkan teks persetujuan',
        );
        expect(cell(41, 'action').textContent).toContain('Teks persetujuan');
        expect(cell(41, 'subject').textContent).toBe('Teks persetujuan #7');
    });

    it('tanpa pelaku = "Tanpa pengguna (tamu)"; tanpa objek = "—"', () => {
        renderTable(
            singlePage([entry({ id: 9, causer: null, subject: null })]),
        );

        expect(cell(9, 'causer').textContent).toBe('Tanpa pengguna (tamu)');
        expect(cell(9, 'subject').textContent).toBe('—');
    });

    it('tombol "Detail" aksesibel membuka detail baris itu; klik tombol tidak memicu dua kali; klik baris juga membuka', () => {
        const onOpen = renderTable(
            singlePage([entry(), entry({ id: 42, action_label: 'Masuk' })]),
        );

        const button = screen.getByRole('button', {
            name: 'Lihat detail Aktifkan teks persetujuan, 14 Nov 2026, 09.00',
        });

        expect(button.textContent).toBe('Detail');
        expect(button.getAttribute('data-test')).toBe('audit-log-41-detail');

        fireEvent.click(button);
        expect(onOpen).toHaveBeenCalledTimes(1);
        expect(onOpen.mock.calls[0][0].id).toBe(41);

        fireEvent.click(cell(42, 'action'));
        expect(onOpen).toHaveBeenCalledTimes(2);
        expect(onOpen.mock.calls[1][0].id).toBe(42);
    });

    it('hanya tombol Detail pada baris (tanpa tombol ubah atau hapus); tombol lain hanya tombol urut', () => {
        renderTable(singlePage([entry(), entry({ id: 42 })]));

        expect(
            screen
                .getAllByRole('button')
                .map((button) => button.textContent)
                .filter((text) => text === 'Detail'),
        ).toHaveLength(2);
        expect(
            screen
                .getAllByRole('button')
                .map(
                    (button) =>
                        button.getAttribute('aria-label') ?? button.textContent,
                ),
        ).toEqual([
            'Urutkan Waktu',
            'Urutkan Pengguna',
            'Lihat detail Aktifkan teks persetujuan, 14 Nov 2026, 09.00',
            'Lihat detail Aktifkan teks persetujuan, 14 Nov 2026, 09.00',
        ]);
    });

    it('ponsel: baris 1 aksi + Detail, baris 2 objek, baris 3 waktu · pengguna; kolom grid keempat untuk pilih baris', () => {
        renderTable();

        expect(byTest('audit-log-41').className).toContain(
            'grid-cols-[auto_minmax(0,1fr)_auto_auto]',
        );
        expect(cell(41, 'action').className).toContain('row-start-1');
        expect(cell(41, 'subject').className).toContain('row-start-2');
        expect(cell(41, 'time').className).toContain('row-start-3');
        expect(cell(41, 'causer').className).toContain('row-start-3');
        expect(
            byTest('audit-log-41-detail').closest('td')?.className,
        ).toContain('col-start-3');
    });
});

describe('AuditLogTable memakai komponen tabel bersama (D-255, D-265)', () => {
    it('tabel dan kepala kolom berasal dari ui/table; baris bisa dibuka (interactive)', () => {
        renderTable();

        const table = screen.getByRole('table');

        expect(table.getAttribute('data-slot')).toBe('table');
        expect(table.getAttribute('data-test')).toBe('audit-log-table');
        expect(
            table.querySelectorAll('th[data-slot="table-head"][scope="col"]')
                .length,
        ).toBe(6);
        expect(byTest('audit-log-41').getAttribute('data-slot')).toBe(
            'table-row',
        );
        expect(byTest('audit-log-41').className).toContain('cursor-pointer');
    });

    it('keadaan kosong milik halaman menggantikan tabel', () => {
        renderTable(singlePage([]));

        expect(byTest('audit-log-empty').textContent).toBe(
            'Belum ada catatan audit.',
        );
        expect(screen.queryByRole('table')).toBeNull();
    });

    it('paginasi dengan aria-label dan data-test lama muncul bila halaman lebih dari satu', () => {
        renderTable({
            ...singlePage([entry()]),
            meta: { total: 26, last_page: 2, from: 1, to: 20 },
            links: { prev: null, next: '/admin/audit-log?page=2' },
        });

        const nav = byTest('audit-log-pagination');

        expect(nav.getAttribute('aria-label')).toBe(
            'Halaman daftar catatan audit',
        );
        expect(nav.textContent).toContain('1–20 dari 26');
    });
});

describe('urut kolom (D-265)', () => {
    it('hanya Waktu dan Pengguna yang dapat diurutkan; aria-sort mengikuti URL', () => {
        pageState.url = '/admin/audit-log?sort=causer&direction=desc';
        renderTable();

        const sortOf = (name: RegExp) =>
            screen
                .getByRole('columnheader', { name })
                .getAttribute('aria-sort');

        expect(sortOf(/Pengguna/)).toBe('descending');
        expect(sortOf(/Waktu/)).toBe('none');
        expect(
            screen
                .getByRole('columnheader', { name: /Aksi/ })
                .hasAttribute('aria-sort'),
        ).toBe(false);
        expect(
            screen
                .getByRole('columnheader', { name: /Objek/ })
                .hasAttribute('aria-sort'),
        ).toBe(false);
    });

    it('klik judul Waktu mengirim sort=time asc ke alamat halaman; filter terbawa dan halaman kembali ke 1', () => {
        pageState.url =
            '/admin/audit-log?log_name=auth&causer=Budi&date_from=2026-11-01&date_to=2026-11-10&page=2';
        renderTable();

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Waktu' }));

        expect(get).toHaveBeenCalledWith(
            '/admin/audit-log',
            {
                log_name: 'auth',
                causer: 'Budi',
                date_from: '2026-11-01',
                date_to: '2026-11-10',
                sort: 'time',
                direction: 'asc',
            },
            { preserveState: true, preserveScroll: true },
        );
    });

    it('siklus Pengguna: menaik, menurun, lalu urutan bawaan tanpa sort', () => {
        pageState.url = '/admin/audit-log?sort=causer&direction=desc';
        renderTable();

        fireEvent.click(
            screen.getByRole('button', { name: 'Urutkan Pengguna' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/admin/audit-log',
            {},
            expect.anything(),
        );
    });

    it('ponsel: pilihan "Urutkan menurut" tersedia dengan Waktu dan Pengguna', () => {
        renderTable();

        expect(
            screen.getByRole('combobox', { name: 'Urutkan menurut' }),
        ).toBeTruthy();
    });
});

describe('pilih baris (D-265)', () => {
    it('kotak centang per baris bernama aksi + waktu; memilih tidak membuka detail dan menambah ringkasan', () => {
        const onOpen = renderTable(
            singlePage([entry(), entry({ id: 42, action_label: 'Masuk' })]),
        );

        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Pilih Aktifkan teks persetujuan, 14 Nov 2026, 09.00',
            }),
        );

        expect(onOpen).not.toHaveBeenCalled();
        expect(byTest('audit-log-table-selection').textContent).toBe(
            '1 dari 2 baris dipilih',
        );
        expect(
            screen.getByRole('checkbox', {
                name: 'Pilih Masuk, 14 Nov 2026, 09.00',
            }),
        ).toBeTruthy();
    });
});
