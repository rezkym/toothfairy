import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import PublicSchedule from '@/pages/public/schedule';

// Harapan dari domains/03-schedule-sessions/ui.md §2 (`public/schedule`), BOOK-01, D-105 (kontrak props), D-107 (butir 2 tanpa panel kanan, butir 4 pemilih
// cabang memuat ulang lewat GET filter). Kerangka publik, keyboard, dan ukuran diuji lewat Browser; filter server lewat Feature.
const mocks = vi.hoisted(() => ({ get: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    router: { get: mocks.get },
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

// Polling kartu publik dibuktikan terpisah; di sini nilai props yang tampil (tanpa request).
vi.mock('@/hooks/use-polling', () => ({
    POLLING_INTERVAL_FAST_MS: 2000,
    POLLING_INTERVAL_SLOW_MS: 10000,
    usePolling: () => ({
        data: null,
        isStale: false,
        lastUpdatedAt: null,
        error: null,
        refresh: () => {},
    }),
}));

vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => false }));

const DATES = [
    { date: '2036-11-09', has_sessions: true, remaining_capacity: 5 },
    { date: '2036-11-10', has_sessions: false, remaining_capacity: 0 },
];
const WINDOW = {
    min_date: '2036-11-09',
    max_date: '2037-11-09',
    branch_timezone: 'Asia/Jakarta',
    horizon_months: 12,
};
const DOCTORS = [
    { id: 1, display_name: 'drg. Rina Wijaya', remaining_capacity: 5 },
];
const BRANCHES = [
    { id: 1, name: 'Cabang Utama', timezone: 'Asia/Jakarta' },
    { id: 2, name: 'Cabang Melati', timezone: 'Asia/Jakarta' },
];
const base = {
    id: 7,
    doctor_id: 1,
    doctor_name: 'drg. Rina Wijaya',
    branch_id: 1,
    queue_version: 1,
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2036-11-09T01:00:00.000000Z',
    ends_at: '2036-11-09T05:00:00.000000Z',
    capacity: 5,
    remaining_capacity: 5,
    is_full: false,
    state: 'open',
    state_label: 'Dibuka',
    is_running: false,
    is_finished: false,
    can_book: true,
};

function renderPage(sessions = [base]) {
    return render(
        <PublicSchedule
            branches={BRANCHES}
            doctors={DOCTORS}
            filters={{ branch_id: 1, doctor_id: 1, date: '2036-11-09' }}
            bookingWindow={WINDOW}
            dates={DATES}
            sessions={sessions}
            server_time="2036-11-08T00:00:00.000000Z"
        />,
    );
}

beforeEach(() => {
    // Radix Select di jsdom (06-testing-konvensi.md §Vitest Data Table).
    Element.prototype.scrollIntoView = vi.fn();
    Element.prototype.hasPointerCapture = vi.fn(() => false);
    Element.prototype.releasePointerCapture = vi.fn();
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});
afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.clearAllMocks();
});

describe('public/schedule (BOOK-01, D-105, D-107)', () => {
    it('BOOK-01, domains/03-schedule-sessions/ui.md §2: judul tab, h1, tombol utama ke login, pemilih cabang, strip tanggal, chip dokter, dan kartu sesi hanya-baca', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Jadwal dokter',
        );
        expect(
            screen.getByRole('heading', { level: 1, name: 'Jadwal dokter' }),
        ).not.toBeNull();

        const login = document.querySelector('[data-test="login-to-book"]');
        expect(login?.textContent).toBe('Masuk untuk mendaftar');
        expect(login?.getAttribute('href')).toBe('/login');

        expect(screen.getByText('Cabang')).not.toBeNull();
        expect(document.getElementById('branch')?.textContent).toContain(
            'Cabang Utama',
        );
        expect(
            screen.getByRole('radiogroup', { name: 'Pilih tanggal' }),
        ).not.toBeNull();
        const doctors = screen.getByRole('radiogroup', {
            name: 'Pilih dokter',
        });
        expect(doctors.textContent).toContain('drg. Rina Wijaya');

        const card = document.querySelector('[data-test="session-card-7"]');
        expect(card?.textContent).toContain('08.00–12.00 WIB');
        expect(card?.textContent).toContain('5 dari 5');
        expect(card?.textContent).toContain('sisa kuota');

        // D-107 butir 2: tanpa panel kanan dan kartu baca-saja (bukan radio sesi).
        expect(screen.queryByText('Detail pendaftaran')).toBeNull();
        expect(
            document.querySelector('[data-test="session-list"] [role="radio"]'),
        ).toBeNull();
    });

    it('BOOK-01, D-105: sesi yang ditutup menampilkan label "Ditutup" pada kartunya', () => {
        renderPage([
            {
                ...base,
                state: 'closed',
                state_label: 'Ditutup',
                can_book: false,
            },
        ]);

        expect(
            document.querySelector('[data-test="session-card-7"]')?.textContent,
        ).toContain('Ditutup');
    });

    it('domains/03-schedule-sessions/ui.md §2: tanggal tanpa sesi menampilkan "Belum ada sesi pada tanggal ini."', () => {
        renderPage([]);

        expect(
            screen.getByText('Belum ada sesi pada tanggal ini.'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test^="session-card-"]'),
        ).toBeNull();
    });

    it('D-107 butir 4: memilih cabang lain meminta GET /jadwal?branch_id=… tanpa memindah scroll dan mengganti riwayat', () => {
        renderPage();

        fireEvent.keyDown(document.getElementById('branch') as HTMLElement, {
            key: 'ArrowDown',
        });
        fireEvent.click(screen.getByRole('option', { name: 'Cabang Melati' }));

        expect(mocks.get).toHaveBeenCalledTimes(1);
        expect(mocks.get).toHaveBeenCalledWith(
            '/jadwal?branch_id=2',
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    });
});
