import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeAll,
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

// D-292: pemilih tanggal memakai zona klinik dari shared prop `clinicTimezone` (`usePage().props`).
vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
}));

// Harapan: kontrak D-218 (domains/10-reports-audit/backend.md §2.3: `GET /admin/audit-log?log_name=&causer=&date_from=&date_to=&page=`; rentang
// WAJIB berpasangan, galat 422 per key), domains/10-reports-audit/ui.md §2.2 baris `admin/audit-log` (filter jenis log, pengguna, rentang), keputusan
// D-219 (a) (jawaban orchestrator): "Jenis log" ("Semua jenis log") langsung berlaku; galat server di bawah kontrol; TIDAK ada
// tombol "Hapus filter"; semua perubahan kembali ke halaman 1. Diganti sebagian: D-287 (kolom "Pengguna" = kolom cari bar atas
// halaman, kunci `causer`, otomatis 300 ms, tanpa tombol "Cari"; diuji di `search-field.test.tsx`), D-291 (filter berlabel di
// dalam pemicu "Jenis log: Semua", tanpa `<label>` terpisah), D-292 (rentang tanggal = satu tombol popover dengan pilihan cepat
// dan kalender, bukan dua `input type=date`; rentang selalu berpasangan sehingga bantuan "Isi kedua tanggal…" tidak ada lagi).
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

beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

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
    vi.useRealTimers();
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

describe('AuditLogFilters (D-219 a, D-291, D-292)', () => {
    function renderFilters(
        props: Partial<Parameters<typeof AuditLogFilters>[0]> = {},
    ) {
        return render(
            <AuditLogFilters
                filters={NONE}
                logNames={LOG_NAMES}
                errors={{}}
                {...props}
            />,
        );
    }

    function choose(trigger: HTMLElement, option: string): void {
        fireEvent.keyDown(trigger, { key: 'Enter' });
        fireEvent.keyDown(screen.getByRole('option', { name: option }), {
            key: 'Enter',
        });
    }

    function openDate(): HTMLElement {
        const button = screen.getByRole('button', { name: /^Tanggal:/ });

        fireEvent.click(button);

        return screen.getByRole('group', { name: 'Pilihan cepat' });
    }

    it('D-291, D-292: label di dalam pemicu ("Jenis log: Semua", "Tanggal: Semua tanggal"); tanpa kolom Pengguna, tombol Cari, input tanggal, atau tombol "Hapus filter"', () => {
        renderFilters();

        const select = screen.getByRole('combobox', { name: 'Jenis log' });
        expect(select.textContent).toBe('Jenis log: Semua');
        expect(select.getAttribute('data-test')).toBe('audit-log-filter-name');

        const date = screen.getByRole('button', { name: /^Tanggal:/ });
        expect(date.textContent).toBe('Tanggal: Semua tanggal');
        expect(date.getAttribute('data-test')).toBe('audit-log-filter-date');
        expect(date.id).toBe('audit-log-date');

        // Kolom "Pengguna" sekarang kolom cari bar atas halaman (D-287), bukan bagian filter ini.
        expect(screen.queryByLabelText('Pengguna')).toBeNull();
        expect(screen.queryByRole('search')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Cari' })).toBeNull();
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(screen.queryByText('Tanggal mulai')).toBeNull();
        expect(screen.queryByText('Tanggal akhir')).toBeNull();
        expect(screen.queryByText('Hapus filter')).toBeNull();
    });

    it('D-291, D-292: nilai awal dari filters: jenis log memakai label server, rentang tampil di tombol tanggal', () => {
        renderFilters({
            filters: {
                log_name: 'consents',
                causer: 'Budi',
                date_from: '2026-11-01',
                date_to: '2026-11-14',
            },
        });

        expect(
            screen.getByRole('combobox', { name: 'Jenis log' }).textContent,
        ).toBe('Jenis log: Teks persetujuan');
        expect(
            screen.getByRole('button', { name: /^Tanggal:/ }).textContent,
        ).toBe('Tanggal: 1 Nov – 14 Nov 2026');
    });

    it('D-219 a, D-291: memilih jenis log langsung mengirim GET dengan filter lain, tanpa page', () => {
        renderFilters({
            filters: {
                ...NONE,
                causer: 'Rina',
                date_from: '2026-11-01',
                date_to: '2026-11-14',
            },
        });

        choose(
            screen.getByRole('combobox', { name: 'Jenis log' }),
            'Teks persetujuan',
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({
            log_name: 'consents',
            causer: 'Rina',
            date_from: '2026-11-01',
            date_to: '2026-11-14',
        });
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    });

    it('D-291: memilih "Semua jenis log" membuang log_name dari query', () => {
        renderFilters({ filters: { ...NONE, log_name: 'auth' } });

        choose(
            screen.getByRole('combobox', { name: 'Jenis log' }),
            'Semua jenis log',
        );

        expect(query(get.mock.calls[0][0])).toEqual({});
    });

    it('D-292: pilihan cepat "7 hari terakhir" mengirim rentang berpasangan menurut zona klinik (hari ini − 6 … hari ini) beserta filter lain, lalu popover menutup', () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-11-20T03:00:00Z'));
        renderFilters({ filters: { ...NONE, log_name: 'auth' } });

        const presets = openDate();
        expect(
            within(presets)
                .getAllByRole('button')
                .map((button) => button.textContent),
        ).toEqual([
            'Hari ini',
            '7 hari terakhir',
            '14 hari terakhir',
            '30 hari terakhir',
            '90 hari terakhir',
            'Kustom',
        ]);

        fireEvent.click(
            within(presets).getByRole('button', { name: '7 hari terakhir' }),
        );

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({
            log_name: 'auth',
            date_from: '2026-11-14',
            date_to: '2026-11-20',
        });
        expect(
            screen.queryByRole('group', { name: 'Pilihan cepat' }),
        ).toBeNull();
        vi.useRealTimers();
    });

    it('D-292: rentang yang sama dengan pilihan cepat tampil dengan nama pilihan itu ("Tanggal: 7 hari terakhir")', () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-11-20T03:00:00Z'));
        renderFilters({
            filters: {
                ...NONE,
                date_from: '2026-11-14',
                date_to: '2026-11-20',
            },
        });

        expect(
            screen.getByRole('button', { name: /^Tanggal:/ }).textContent,
        ).toBe('Tanggal: 7 hari terakhir');
        vi.useRealTimers();
    });

    it('D-292: pilihan cepat yang sama dengan rentang berlaku tidak mengirim ulang', () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-11-20T03:00:00Z'));
        renderFilters({
            filters: {
                ...NONE,
                date_from: '2026-11-14',
                date_to: '2026-11-20',
            },
        });

        const presets = openDate();
        fireEvent.click(
            within(presets).getByRole('button', { name: '7 hari terakhir' }),
        );

        expect(get).not.toHaveBeenCalled();
        vi.useRealTimers();
    });

    it('D-292: "Hapus tanggal" (filter tidak wajib) membuang kedua tanggal; filter lain tetap', () => {
        renderFilters({
            filters: {
                ...NONE,
                log_name: 'auth',
                date_from: '2026-11-01',
                date_to: '2026-11-14',
            },
        });

        openDate();
        fireEvent.click(screen.getByRole('button', { name: 'Hapus tanggal' }));

        expect(get).toHaveBeenCalledTimes(1);
        expect(query(get.mock.calls[0][0])).toEqual({ log_name: 'auth' });
    });

    it('D-292: tanpa rentang berlaku tidak ada tombol "Hapus tanggal"', () => {
        renderFilters();

        openDate();

        expect(
            screen.queryByRole('button', { name: 'Hapus tanggal' }),
        ).toBeNull();
    });

    it('galat server tampil di bawah kontrol terkait dengan aria-invalid dan aria-describedby (design/04-components/01-buttons-forms.md §5)', () => {
        renderFilters({
            errors: {
                date_to: 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
                log_name: 'Jenis log tidak dikenal.',
            },
        });

        const date = screen.getByRole('button', { name: /^Tanggal:/ });

        expect(date.getAttribute('aria-invalid')).toBe('true');
        expect(date.getAttribute('aria-describedby')).toBe(
            'audit-log-date-error',
        );
        expect(
            document.getElementById('audit-log-date-error')?.textContent,
        ).toContain('Tanggal akhir tidak boleh sebelum tanggal mulai.');

        const select = screen.getByRole('combobox', { name: 'Jenis log' });

        expect(select.getAttribute('aria-invalid')).toBe('true');
        expect(select.getAttribute('aria-describedby')).toContain(
            'audit-log-name-error',
        );
        expect(
            document.getElementById('audit-log-name-error')?.textContent,
        ).toContain('Jenis log tidak dikenal.');
    });
});

// D-265 + jawaban orchestrator jalur F (Q2 = B1): mengganti filter mempertahankan urutan (sort/direction) dan halaman kembali ke 1.
// D-286: jumlah baris per halaman (`per_page`) yang berlaku ikut terbawa.
describe('filter mempertahankan urutan dan jumlah baris (D-265, D-286)', () => {
    const SORT = { column: 'causer', direction: 'desc' } as const;

    it('auditLogUrl menambahkan sort dan direction bila ada urutan; tanpa urutan tidak ada', () => {
        expect(query(auditLogUrl({ ...NONE, log_name: 'auth' }, SORT))).toEqual(
            { log_name: 'auth', sort: 'causer', direction: 'desc' },
        );
        expect(query(auditLogUrl({ ...NONE, log_name: 'auth' }, null))).toEqual(
            { log_name: 'auth' },
        );
    });

    it('D-286: auditLogUrl membawa per_page yang berlaku; tanpa itu tidak ada', () => {
        expect(
            query(auditLogUrl({ ...NONE, log_name: 'auth' }, null, '25')),
        ).toEqual({ log_name: 'auth', per_page: '25' });
    });

    it('jenis log berganti mengirim filter bersama urutan dan per_page yang berlaku', () => {
        render(
            <AuditLogFilters
                filters={{ ...NONE, causer: 'Rina' }}
                logNames={LOG_NAMES}
                errors={{}}
                sort={SORT}
                perPage="25"
            />,
        );

        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Jenis log' }), {
            key: 'Enter',
        });
        fireEvent.keyDown(
            screen.getByRole('option', { name: 'Akun & login' }),
            {
                key: 'Enter',
            },
        );

        expect(query(get.mock.calls[0][0])).toEqual({
            log_name: 'auth',
            causer: 'Rina',
            per_page: '25',
            sort: 'causer',
            direction: 'desc',
        });
    });

    it('D-292: pilihan cepat mengirim rentang bersama urutan yang berlaku', () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-11-20T03:00:00Z'));
        render(
            <AuditLogFilters
                filters={NONE}
                logNames={LOG_NAMES}
                errors={{}}
                sort={{ column: 'time', direction: 'asc' }}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: /^Tanggal:/ }));
        fireEvent.click(screen.getByRole('button', { name: 'Hari ini' }));

        expect(query(get.mock.calls[0][0])).toEqual({
            date_from: '2026-11-20',
            date_to: '2026-11-20',
            sort: 'time',
            direction: 'asc',
        });
        vi.useRealTimers();
    });
});
