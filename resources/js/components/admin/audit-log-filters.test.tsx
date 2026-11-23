import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { AuditLogFilters } from '@/components/admin/audit-log-filters';
import {
    auditLogHasFilters,
    auditLogUrl,
} from '@/components/admin/audit-log-options';
import type {
    AuditLogFilterValues,
    AuditLogOption,
} from '@/components/admin/audit-log-options';

const get = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { get } }));

// Harapan: kontrak D-218 (03-system-design §2.2: `GET /admin/audit-log?log_name=&causer=&date_from=&date_to=&page=`; rentang
// WAJIB berpasangan, galat 422 per key), design/06 §5 baris `admin/audit-log` (filter jenis log, pengguna, rentang), keputusan
// D-219 (a) (jawaban orchestrator): Select "Jenis log" ("Semua jenis log") langsung berlaku; pengguna lewat tombol "Cari"/Enter tanpa
// debounce (pola D-214); tanggal dikirim hanya bila KEDUANYA terisi lengkap, bantuan "Isi kedua tanggal untuk memakai rentang."
// bila baru satu; galat server di bawah field; TIDAK ada tombol "Hapus filter"; semua perubahan kembali ke halaman 1.
const NONE: AuditLogFilterValues = {
    log_name: null,
    causer: null,
    date_from: null,
    date_to: null,
};

const LOG_NAMES: AuditLogOption[] = [
    { value: 'auth', label: 'Akun & login' },
    { value: 'consents', label: 'Teks persetujuan' },
];

function query(url: string): Record<string, string> {
    const parsed = new URL(url, 'http://localhost');

    expect(parsed.pathname).toBe('/admin/audit-log');

    return Object.fromEntries(parsed.searchParams);
}

beforeEach(() => {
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
    get.mockReset();
    vi.unstubAllGlobals();
});

describe('auditLogUrl (D-218)', () => {
    it('hanya memuat parameter yang terisi; null dan kata kunci kosong dibuang', () => {
        expect(query(auditLogUrl(NONE))).toEqual({});
        expect(query(auditLogUrl({ ...NONE, causer: '  ' }))).toEqual({});
        expect(
            query(
                auditLogUrl({
                    log_name: 'auth',
                    causer: ' Budi ',
                    date_from: '2026-11-01',
                    date_to: '2026-11-14',
                }),
            ),
        ).toEqual({
            log_name: 'auth',
            causer: 'Budi',
            date_from: '2026-11-01',
            date_to: '2026-11-14',
        });
    });

    it('rentang hanya dikirim sebagai pasangan: satu tanggal saja dibuang', () => {
        expect(
            query(auditLogUrl({ ...NONE, date_from: '2026-11-01' })),
        ).toEqual({});
        expect(query(auditLogUrl({ ...NONE, date_to: '2026-11-01' }))).toEqual(
            {},
        );
    });
});

describe('auditLogHasFilters', () => {
    it('benar bila salah satu filter terisi', () => {
        expect(auditLogHasFilters(NONE)).toBe(false);
        expect(auditLogHasFilters({ ...NONE, log_name: 'auth' })).toBe(true);
        expect(auditLogHasFilters({ ...NONE, causer: 'Budi' })).toBe(true);
        expect(
            auditLogHasFilters({
                ...NONE,
                date_from: '2026-11-01',
                date_to: '2026-11-02',
            }),
        ).toBe(true);
    });
});

describe('AuditLogFilters (D-219 a)', () => {
    it('label terlihat, placeholder, tombol Cari, "Semua jenis log", dan tanpa tombol "Hapus filter"', () => {
        render(
            <AuditLogFilters filters={NONE} logNames={LOG_NAMES} errors={{}} />,
        );

        const input = screen.getByLabelText('Pengguna') as HTMLInputElement;

        expect(input.getAttribute('type')).toBe('search');
        expect(input.getAttribute('placeholder')).toBe('Nama pengguna');
        expect(screen.getByRole('search')).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Cari' })).not.toBeNull();
        expect(screen.getByLabelText('Jenis log').textContent).toBe(
            'Semua jenis log',
        );
        expect(
            (screen.getByLabelText('Tanggal mulai') as HTMLInputElement).type,
        ).toBe('date');
        expect(
            (screen.getByLabelText('Tanggal akhir') as HTMLInputElement).type,
        ).toBe('date');
        expect(screen.queryByText('Hapus filter')).toBeNull();
    });

    it('nilai awal dari filters: jenis log memakai label server, kata kunci dan tanggal terisi; tanpa tombol Hapus filter', () => {
        render(
            <AuditLogFilters
                filters={{
                    log_name: 'consents',
                    causer: 'Budi',
                    date_from: '2026-11-01',
                    date_to: '2026-11-14',
                }}
                logNames={LOG_NAMES}
                errors={{}}
            />,
        );

        expect(screen.getByLabelText('Jenis log').textContent).toBe(
            'Teks persetujuan',
        );
        expect(
            (screen.getByLabelText('Pengguna') as HTMLInputElement).value,
        ).toBe('Budi');
        expect(
            (screen.getByLabelText('Tanggal mulai') as HTMLInputElement).value,
        ).toBe('2026-11-01');
        expect(
            (screen.getByLabelText('Tanggal akhir') as HTMLInputElement).value,
        ).toBe('2026-11-14');
        expect(screen.queryByText('Hapus filter')).toBeNull();
    });

    it('Cari (tombol atau Enter) mengirim GET dengan kata kunci + filter lain tanpa page, tanpa menunggu ketikan', () => {
        render(
            <AuditLogFilters
                filters={{ ...NONE, log_name: 'auth' }}
                logNames={LOG_NAMES}
                errors={{}}
            />,
        );

        fireEvent.change(screen.getByLabelText('Pengguna'), {
            target: { value: 'Rina' },
        });
        expect(get).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Cari' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({
            log_name: 'auth',
            causer: 'Rina',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
        });

        fireEvent.submit(screen.getByRole('search'));
        expect(get).toHaveBeenCalledTimes(2);
    });

    it('kedua tanggal terisi lengkap langsung mengirim rentang beserta filter lain', () => {
        render(
            <AuditLogFilters
                filters={{ ...NONE, log_name: 'auth', causer: 'Rina' }}
                logNames={LOG_NAMES}
                errors={{}}
            />,
        );

        fireEvent.change(screen.getByLabelText('Tanggal mulai'), {
            target: { value: '2026-11-01' },
        });
        expect(get).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText('Tanggal akhir'), {
            target: { value: '2026-11-14' },
        });

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({
            log_name: 'auth',
            causer: 'Rina',
            date_from: '2026-11-01',
            date_to: '2026-11-14',
        });
    });

    it('baru satu tanggal terisi: tidak mengirim apa pun dan menampilkan bantuan di bawah field yang kosong', () => {
        render(
            <AuditLogFilters filters={NONE} logNames={LOG_NAMES} errors={{}} />,
        );

        expect(
            screen.queryByText('Isi kedua tanggal untuk memakai rentang.'),
        ).toBeNull();

        fireEvent.change(screen.getByLabelText('Tanggal mulai'), {
            target: { value: '2026-11-01' },
        });

        expect(get).not.toHaveBeenCalled();

        const help = screen.getByText(
            'Isi kedua tanggal untuk memakai rentang.',
        );

        expect(help.id).toBe('audit-log-date-to-help');
        expect(
            screen
                .getByLabelText('Tanggal akhir')
                .getAttribute('aria-describedby'),
        ).toContain('audit-log-date-to-help');

        fireEvent.change(screen.getByLabelText('Tanggal mulai'), {
            target: { value: '' },
        });
        expect(
            screen.queryByText('Isi kedua tanggal untuk memakai rentang.'),
        ).toBeNull();
    });

    it('mengosongkan kedua tanggal pada rentang aktif menghapus rentang dari query', () => {
        render(
            <AuditLogFilters
                filters={{
                    ...NONE,
                    log_name: 'auth',
                    date_from: '2026-11-01',
                    date_to: '2026-11-14',
                }}
                logNames={LOG_NAMES}
                errors={{}}
            />,
        );

        fireEvent.change(screen.getByLabelText('Tanggal mulai'), {
            target: { value: '' },
        });
        expect(get).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText('Tanggal akhir'), {
            target: { value: '' },
        });

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({ log_name: 'auth' });
    });

    it('galat server tampil di bawah field terkait dengan aria-invalid dan aria-describedby', () => {
        render(
            <AuditLogFilters
                filters={NONE}
                logNames={LOG_NAMES}
                errors={{
                    date_to: 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
                    log_name: 'Jenis log tidak dikenal.',
                }}
            />,
        );

        const dateTo = screen.getByLabelText('Tanggal akhir');

        expect(dateTo.getAttribute('aria-invalid')).toBe('true');
        expect(dateTo.getAttribute('aria-describedby')).toContain(
            'audit-log-date-to-error',
        );
        expect(
            document.getElementById('audit-log-date-to-error')?.textContent,
        ).toContain('Tanggal akhir tidak boleh sebelum tanggal mulai.');
        expect(
            document.getElementById('audit-log-name-error')?.textContent,
        ).toContain('Jenis log tidak dikenal.');
    });
});

// D-265 + jawaban orchestrator jalur F (Q2 = B1): mengganti filter mempertahankan urutan (sort/direction) dan halaman kembali ke 1.
describe('filter mempertahankan urutan (D-265)', () => {
    const SORT = { column: 'causer', direction: 'desc' } as const;

    it('auditLogUrl menambahkan sort dan direction bila ada urutan; tanpa urutan tidak ada', () => {
        expect(query(auditLogUrl({ ...NONE, log_name: 'auth' }, SORT))).toEqual(
            { log_name: 'auth', sort: 'causer', direction: 'desc' },
        );
        expect(query(auditLogUrl({ ...NONE, log_name: 'auth' }, null))).toEqual(
            { log_name: 'auth' },
        );
    });

    it('Cari mengirim kata kunci bersama urutan yang berlaku', () => {
        render(
            <AuditLogFilters
                filters={{ ...NONE, log_name: 'auth' }}
                logNames={LOG_NAMES}
                errors={{}}
                sort={SORT}
            />,
        );

        fireEvent.change(screen.getByLabelText('Pengguna'), {
            target: { value: 'Rina' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Cari' }));

        expect(query(get.mock.calls[0][0])).toEqual({
            log_name: 'auth',
            causer: 'Rina',
            sort: 'causer',
            direction: 'desc',
        });
    });

    it('rentang tanggal lengkap mengirim rentang bersama urutan yang berlaku', () => {
        render(
            <AuditLogFilters
                filters={NONE}
                logNames={LOG_NAMES}
                errors={{}}
                sort={{ column: 'time', direction: 'asc' }}
            />,
        );

        fireEvent.change(screen.getByLabelText('Tanggal mulai'), {
            target: { value: '2026-11-01' },
        });
        fireEvent.change(screen.getByLabelText('Tanggal akhir'), {
            target: { value: '2026-11-14' },
        });

        expect(query(get.mock.calls[0][0])).toEqual({
            date_from: '2026-11-01',
            date_to: '2026-11-14',
            sort: 'time',
            direction: 'asc',
        });
    });
});
