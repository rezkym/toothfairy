import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type {
    QueueAppointment,
    QueueSession,
    QueueSessionOption,
} from '@/components/queue/queue-options';
import QueueShow from '@/pages/staff/queue/show';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router: { get: vi.fn(), post: vi.fn() },
    usePage: () => ({
        url: '/staff/queue',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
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

// Polling dimatikan: tanpa data baru, halaman memakai props (kontrak polling: use-polling.test, `newerQueueData`).
vi.mock('@/hooks/use-polling', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/hooks/use-polling')>()),
    usePolling: () => ({
        data: null,
        isStale: false,
        lastUpdatedAt: null,
        error: null,
        refresh: () => {},
    }),
}));

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    window.HTMLElement.prototype.scrollIntoView = vi.fn();
    window.HTMLElement.prototype.hasPointerCapture = vi.fn(() => false);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

// Isi halaman `staff/queue/show` dibuktikan di sini, bukan di Browser [D-402] (dulu `StaffQueueShowTest`, ID sumber sama).
// Harapan dari domains/05-queue/ui.md §2 (tabel antrean) dan §3, design/04-components/02-cards-alerts-badges.md §5 (kartu angka), design/05-ux-writing.md §15.1 (jam zona cabang), PRD QUEUE-01,
// D-148, D-149 butir 3/4/6. Isi tiap baris (nomor, No. RM, badge, waktu, aksi) dibuktikan `queue-table.test.tsx`; di sini
// penyambungan halaman. Sesi Senin 10 November 2036 pukul 08.00–11.00 WIB (tanggal tetap, bukan hari ini).
const NO_ACTIONS = {
    check_in: false,
    call: false,
    complete: false,
    mark_no_show: false,
    restore: false,
};

const ANOTHER_IN_SERVICE =
    'Pasien nomor 1 masih diperiksa. Selesaikan pemeriksaan itu sebelum memanggil pasien berikutnya.';

const SESSION: QueueSession = {
    id: 5,
    doctor_name: 'drg. Rina Wijaya',
    branch_name: 'Cabang Utama',
    branch_timezone: 'Asia/Jakarta',
    starts_at: '2036-11-10T01:00:00.000000Z',
    ends_at: '2036-11-10T04:00:00.000000Z',
    state: 'open',
    state_label: 'Dibuka',
    queue_version: 1,
    now_serving_number: 1,
};

function appointment(
    id: number,
    status: string,
    statusLabel: string,
    name: string,
    actions: Partial<QueueAppointment['actions']> = {},
): QueueAppointment {
    return {
        id,
        queue_number: id,
        sort_order: id,
        patient_name: name,
        medical_record_number: `RM-2036-0000${id}`,
        status,
        status_label: statusLabel,
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: { ...NO_ACTIONS, ...actions },
    };
}

const ROWS = [
    appointment(1, 'in_service', 'Sedang Diperiksa', 'Cici Rahma', {
        complete: true,
    }),
    appointment(2, 'waiting', 'Menunggu', 'Budi Santoso'),
    appointment(3, 'registered', 'Terdaftar', 'Ani Lestari', {
        check_in: true,
        mark_no_show: true,
    }),
    appointment(4, 'late', 'Terlambat', 'Dodi Pratama', {
        check_in: true,
        mark_no_show: true,
        restore: true,
    }),
    appointment(5, 'completed', 'Selesai', 'Eka Putri'),
];

type PageProps = Parameters<typeof QueueShow>[0];

function props(overrides: Partial<PageProps> = {}): PageProps {
    return {
        session: SESSION,
        sessions: [] as QueueSessionOption[],
        counts: { registered: 1, waiting: 1, late: 1, completed: 1 },
        appointments: ROWS,
        call_next: { enabled: false, reason: ANOTHER_IN_SERVICE },
        reorder: { enabled: false, appointment_ids: [] },
        filters: { session_id: SESSION.id },
        ...overrides,
    };
}

const byTest = (testId: string) =>
    document.querySelector(`[data-test="${testId}"]`);

describe('staff/queue/show — isi halaman (QUEUE-01, D-148, D-149)', () => {
    it('QUEUE-01, domains/05-queue/ui.md §2 [D-148, D-149]: judul Antrean dan h1 Antrean', () => {
        render(<QueueShow {...props()} />);

        expect(document.querySelector('title')?.textContent).toBe('Antrean');
        expect(document.querySelector('h1')?.textContent).toBe('Antrean');
    });

    it('QUEUE-01, D-149: header sesi menyebut dokter · cabang dan tanggal panjang · rentang jam zona cabang', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('queue-header')?.textContent).toContain(
            'drg. Rina Wijaya · Cabang Utama',
        );
        expect(byTest('queue-session-meta')?.textContent).toBe(
            'Senin, 10 November 2036 · 08.00–11.00 WIB',
        );
    });

    it('QUEUE-01, QUEUE-03, D-149: "Sedang dilayani" menampilkan nomor yang dilayani', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('now-serving')?.textContent).toContain('Sedang dilayani');
        expect(byTest('now-serving-value')?.textContent).toBe('1');
    });

    it('domains/05-queue/ui.md §2, design/04-components/02-cards-alerts-badges.md §5: empat kartu angka berurutan Terdaftar, Menunggu, Terlambat, Selesai dengan nilainya', () => {
        render(
            <QueueShow
                {...props({
                    counts: {
                        registered: 4,
                        waiting: 3,
                        late: 2,
                        completed: 1,
                    },
                })}
            />,
        );

        expect(
            ['registered', 'waiting', 'late', 'completed'].map((key) => [
                byTest(`queue-count-${key}`)?.querySelector('p')?.textContent,
                byTest(`queue-count-${key}-value`)?.textContent,
            ]),
        ).toEqual([
            ['Terdaftar', '4'],
            ['Menunggu', '3'],
            ['Terlambat', '2'],
            ['Selesai', '1'],
        ]);
        expect(
            [...document.querySelectorAll('[data-test^="queue-count-"]')]
                .filter(
                    (card) =>
                        !card.getAttribute('data-test')?.endsWith('-value'),
                )
                .map((card) => card.getAttribute('data-test')),
        ).toEqual([
            'queue-count-registered',
            'queue-count-waiting',
            'queue-count-late',
            'queue-count-completed',
        ]);
    });

    it('domains/05-queue/ui.md §2, D-148: baris tabel berurutan sesuai urutan dari server', () => {
        render(<QueueShow {...props()} />);

        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="queue-table"] tbody tr',
                ),
            ].map((row) => row.getAttribute('data-test')),
        ).toEqual([
            'queue-row-1',
            'queue-row-2',
            'queue-row-3',
            'queue-row-4',
            'queue-row-5',
        ]);
    });

    it('QUEUE-04, DL-36, D-149: "Panggil berikutnya" nonaktif, alasan dari server terlihat dan terhubung lewat aria-describedby', () => {
        render(<QueueShow {...props()} />);

        const button = byTest('queue-call-next') as HTMLButtonElement;

        expect(button.textContent).toBe('Panggil berikutnya');
        expect(button.disabled).toBe(true);
        expect(byTest('queue-call-next-reason')?.textContent).toBe(
            ANOTHER_IN_SERVICE,
        );
        expect(button.getAttribute('aria-describedby')).toBe(
            'queue-call-next-reason',
        );
        expect(document.getElementById('queue-call-next-reason')).toBe(
            byTest('queue-call-next-reason'),
        );
    });

    it('design/04-components/01-buttons-forms.md §1: satu tombol utama per layar — hanya "Panggil berikutnya"; aksi baris bukan utama', () => {
        render(<QueueShow {...props()} />);

        expect(
            [
                ...document.querySelectorAll('button[data-variant="default"]'),
            ].map((button) => button.textContent),
        ).toEqual(['Panggil berikutnya']);
    });

    it('D-148, D-149 butir 4: pemilih sesi tidak ada bila hanya satu sesi', () => {
        render(<QueueShow {...props()} />);

        expect(byTest('queue-session-picker')).toBeNull();
    });
});

describe('staff/queue/show — tanpa sesi hari ini (D-148, D-149 butir 3, D-273, D-285)', () => {
    function renderWithoutSession() {
        return render(
            <QueueShow
                {...props({
                    session: null,
                    counts: {
                        registered: 0,
                        waiting: 0,
                        late: 0,
                        completed: 0,
                    },
                    appointments: [],
                    call_next: { enabled: false, reason: null },
                    filters: { session_id: null },
                })}
            />,
        );
    }

    it('h1 Antrean, kartu angka bernilai 0, tanpa "Sedang dilayani", "Panggil berikutnya", dan pemilih sesi', () => {
        renderWithoutSession();

        expect(document.querySelector('h1')?.textContent).toBe('Antrean');
        expect(byTest('queue-count-registered-value')?.textContent).toBe('0');
        expect(byTest('queue-count-completed-value')?.textContent).toBe('0');
        expect(byTest('now-serving')).toBeNull();
        expect(byTest('queue-call-next')).toBeNull();
        expect(byTest('queue-session-picker')).toBeNull();
    });

    it('kalimat "Tidak ada sesi hari ini." tampil di satu baris isi tabel antrean yang tetap dirender, tanpa tautan', () => {
        renderWithoutSession();

        const sentence = byTest('queue-no-session');

        expect(sentence?.textContent).toBe('Tidak ada sesi hari ini.');
        expect(
            sentence?.closest('[data-test="queue-table"] tbody tr'),
        ).not.toBeNull();
        expect(sentence?.querySelector('a')).toBeNull();
    });
});
