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

import { ApprovalFilters } from '@/components/appointments/approval-filters';
import type { SessionDoctor } from '@/components/sessions/session-options';

// Sumber harapan: D-265 + jawaban orchestrator 23 Nov (urutan pilihan pengguna terbawa saat filter diganti, seperti `q`;
// `page` dibuang), D-121/D-122 butir 3 (filter langsung diterapkan; kosong = semua tanggal). D-291 (filter berlabel di
// dalam pemicu "Dokter: Semua", "Cabang: Semua"), D-292 (tanggal = `DatePickerFilter`: tombol "Tanggal: …" membuka popover
// berisi pilihan cepat Hari ini/Besok menurut zona klinik dan kalender, bukan `input type=date`; "Hapus tanggal" karena tidak
// wajib; id `#filter-date` kini menunjuk tombol), D-286 (`per_page` yang berlaku ikut terbawa).
const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/approvals' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({
        url: pageState.url,
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

const DOCTORS: SessionDoctor[] = [
    {
        id: 3,
        display_name: 'drg. Ratna',
        branches: [{ id: 1, name: 'Cabang Melati', timezone: 'Asia/Jakarta' }],
    },
];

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
    get.mockReset();
    pageState.url = '/staff/approvals';
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    // "Hari ini" klinik (Asia/Jakarta) = 20 Nov 2026, "Besok" = 21 Nov 2026.
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date('2026-11-20T03:00:00Z'));
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

function renderFilters(
    q: string | null = null,
    overrides: Partial<{ date: string | null; doctor_id: number | null }> = {},
) {
    render(
        <ApprovalFilters
            filters={{
                doctor_id: null,
                branch_id: null,
                date: null,
                q,
                ...overrides,
            }}
            doctors={DOCTORS}
            errors={{}}
        />,
    );
}

function chooseTomorrow(): void {
    fireEvent.click(document.querySelector('#filter-date')!);
    fireEvent.click(
        within(screen.getByRole('group', { name: 'Pilihan cepat' })).getByRole(
            'button',
            { name: 'Besok' },
        ),
    );
}

describe('ApprovalFilters bar atas (D-291, D-292)', () => {
    it('D-291, D-292: pemicu berlabel di dalam ("Dokter: Semua", "Cabang: Semua", "Tanggal: Semua tanggal"); tanpa input type=date', () => {
        renderFilters();

        expect(
            screen.getByRole('combobox', { name: 'Dokter' }).textContent,
        ).toBe('Dokter: Semua');
        expect(
            screen.getByRole('combobox', { name: 'Cabang' }).textContent,
        ).toBe('Cabang: Semua');

        const date = document.querySelector<HTMLElement>('#filter-date')!;

        expect(date.tagName).toBe('BUTTON');
        expect(date.textContent).toBe('Tanggal: Semua tanggal');
        expect(date.getAttribute('data-test')).toBe('approval-filter-date');
        expect(document.querySelector('input[type="date"]')).toBeNull();
    });

    it('D-121, D-292: tanggal berlaku "besok" tampil sebagai nama pilihan cepat; "Hapus tanggal" ada karena tidak wajib dan mengosongkan tanggal', () => {
        renderFilters(null, { date: '2026-11-21' });

        expect(document.querySelector('#filter-date')?.textContent).toBe(
            'Tanggal: Besok',
        );

        fireEvent.click(document.querySelector('#filter-date')!);
        fireEvent.click(screen.getByRole('button', { name: 'Hapus tanggal' }));

        expect(get.mock.calls[0][0]).toBe('/staff/approvals');
    });
});

describe('ApprovalFilters membawa urutan (D-265)', () => {
    it('D-292: mengganti tanggal membawa sort, direction, dan q; halaman dibuang', () => {
        pageState.url =
            '/staff/approvals?q=Siti&page=3&sort=session&direction=desc';
        renderFilters('Siti');

        chooseTomorrow();

        const [url] = get.mock.calls[0];

        expect(url).toContain('date=2026-11-21');
        expect(url).toContain('q=Siti');
        expect(url).toContain('sort=session');
        expect(url).toContain('direction=desc');
        expect(url).not.toContain('page=');
    });

    it('D-292: tanpa urutan di URL, tidak ada sort di URL baru', () => {
        renderFilters();

        chooseTomorrow();

        expect(get.mock.calls[0][0]).toBe('/staff/approvals?date=2026-11-21');
        expect(get.mock.calls[0][2]).toMatchObject({
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    });

    it('D-286: jumlah baris per halaman yang berlaku ikut terbawa saat filter diganti', () => {
        pageState.url = '/staff/approvals?per_page=25&page=2';
        renderFilters();

        chooseTomorrow();

        expect(get.mock.calls[0][0]).toBe('/staff/approvals?date=2026-11-21');
        expect(get.mock.calls[0][1]).toEqual({ per_page: '25' });
    });

    it('D-291: memilih dokter membawa q dan urutan dan membuang halaman', () => {
        pageState.url = '/staff/approvals?q=Siti&page=3&sort=session';
        renderFilters('Siti');

        fireEvent.keyDown(screen.getByRole('combobox', { name: 'Dokter' }), {
            key: 'Enter',
        });
        fireEvent.keyDown(screen.getByRole('option', { name: 'drg. Ratna' }), {
            key: 'Enter',
        });

        const [url] = get.mock.calls[0];

        expect(url).toContain('doctor_id=3');
        expect(url).toContain('q=Siti');
        expect(url).toContain('sort=session');
        expect(url).not.toContain('page=');
    });
});
