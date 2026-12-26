import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { DashboardSession } from '@/components/dashboard/today-session-list';
import type { SessionDoctor } from '@/components/sessions/session-options';
import {
    needsAttention,
    needsAttentionAppointments,
} from '@/test-support/dashboard/needs-attention-fixtures';
import Dashboard from '@/pages/staff/dashboard';
import type { NeedsAttention } from '@/types/needs-attention';
import { resetRecipientsHook } from '@/test-support/whatsapp/whatsapp-test-fixtures';

const { pageProps, post } = vi.hoisted(() => ({
    pageProps: {
        current: {} as Record<string, unknown>,
    },
    post: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: { post },
    usePage: () => ({ props: pageProps.current, url: '/staff/dashboard' }),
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

// D-402: isi halaman `staff/dashboard` bagian pengingat (BOOK-17, D-123, D-124, domains/04-booking/ui.md §2.7) dibuktikan di sini (dulu
// Browser `StaffDashboardTest`, ID sumber sama). Pengalihan `/dashboard` → `/staff/dashboard`: Feature
// `Appointments/DashboardEntryTest`; menu Dashboard aktif: `app-sidebar.test.tsx`.
vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

afterEach(() => {
    cleanup();
    resetRecipientsHook();
});

function dashboardElement(pendingCount: number, attention?: NeedsAttention) {
    pageProps.current = {
        auth: {
            user: {
                permissions: ['queue.manage', 'schedules.manage'],
            },
        },
    };

    return (
        <Dashboard
            pendingApprovalsReminderCount={pendingCount}
            dashboardCounts={{
                pending_approval: 0,
                registered_today: 0,
                waiting: 0,
                completed_today: 0,
            }}
            todaySessions={[]}
            handledDoctors={[]}
            nextQueueSessionId={null}
            needsAttention={attention}
        />
    );
}

function renderDashboard(pendingCount: number, attention?: NeedsAttention) {
    return render(dashboardElement(pendingCount, attention));
}

const byTest = (testId: string) =>
    document.querySelector(`[data-test="${testId}"]`);

describe('staff/dashboard pengingat persetujuan (BOOK-17, D-123, D-124)', () => {
    it('BOOK-17, D-123, D-124: judul dan h1 Dashboard (pengalihan /dashboard → /staff/dashboard: Feature DashboardEntryTest)', () => {
        renderDashboard(0);

        expect(document.querySelector('title')?.textContent).toBe('Dashboard');
        expect(document.querySelector('h1')?.textContent).toBe('Dashboard');
    });

    it('BOOK-17, D-123, D-124: alert warning menyebut jumlah, tombol Tinjau menuju daftar persetujuan', () => {
        renderDashboard(2);

        const alert = byTest('dashboard-pending-alert');
        const review = byTest('dashboard-review');

        expect(alert?.textContent).toContain(
            '2 pendaftaran menunggu untuk sesi hari ini',
        );
        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.getAttribute('data-variant')).toBe('warning');
        expect(review?.textContent).toBe('Tinjau');
        expect(review?.getAttribute('href')).toBe('/staff/approvals');
        expect(review?.closest('[data-test="dashboard-pending-alert"]')).toBe(
            alert,
        );
        expect(document.querySelectorAll('h1')).toHaveLength(1);
    });

    it('BOOK-17, D-124: tanpa pendaftaran menunggu tidak ada alert dan tidak ada placeholder; enam kartu (empat angka, Sesi hari ini, Dokter & cabang)', () => {
        renderDashboard(0);

        expect(byTest('dashboard-pending-alert')).toBeNull();
        expect(byTest('dashboard-review')).toBeNull();
        expect(document.querySelector('h1')?.textContent).toBe('Dashboard');
        expect(
            document.querySelectorAll('[data-slot="alert"], table'),
        ).toHaveLength(0);
        expect(document.querySelectorAll('[data-slot="card"]')).toHaveLength(6);
    });
});

// D-402: isi halaman kartu angka, sesi hari ini, dokter & cabang, dan tombol utama (domains/04-booking/ui.md §2.7 (baris `staff/dashboard`),
// D-161, D-162) dibuktikan di sini; dulu bagian data Browser `ResponsiveLayoutTest` (dashboard petugas). Browser tetap
// memegang ukuran, kolom, tabular-nums, di dalam layar, tinggi sentuh, tombol utama terisi, h1 terlihat, dan Tab.
function dashboardSession(id: number, branchName: string): DashboardSession {
    return {
        id,
        doctor_name: 'drg. Rina Wijaya Kusumawardhani, Sp.KG',
        branch_name: branchName,
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-12T01:00:00.000000Z',
        ends_at: '2026-11-12T05:00:00.000000Z',
        state: 'open',
        state_label: 'Dibuka',
        is_running: true,
        capacity: 10,
        filled_capacity: 3,
        remaining_capacity: 7,
        current_queue_number: null,
        queue_url: `/staff/queue?session_id=${id}`,
    };
}

const branchNames = [
    'Cabang Utama Kota Padang Panjang',
    'Cabang Cempaka Bukittinggi',
];

function renderFull(permissions: string[]) {
    pageProps.current = { auth: { user: { permissions } } };

    const doctors: SessionDoctor[] = [
        {
            id: 5,
            display_name: 'drg. Rina Wijaya Kusumawardhani, Sp.KG',
            branches: branchNames.map((name, index) => ({
                id: index + 1,
                name,
                timezone: 'Asia/Jakarta',
            })),
        },
    ];

    return render(
        <Dashboard
            pendingApprovalsReminderCount={0}
            dashboardCounts={{
                pending_approval: 4,
                registered_today: 9,
                waiting: 2,
                completed_today: 1,
            }}
            todaySessions={[
                dashboardSession(21, branchNames[0]),
                dashboardSession(22, branchNames[1]),
            ]}
            handledDoctors={doctors}
            nextQueueSessionId={21}
        />,
    );
}

describe('staff/dashboard kartu, sesi, dokter, tombol utama (REPORT-01, D-161, D-162)', () => {
    it('REPORT-01, D-161: empat kartu angka berurutan, label dan nilai dari props', () => {
        renderFull(['queue.manage', 'schedules.manage']);

        const keys = [
            'pending_approval',
            'registered_today',
            'waiting',
            'completed_today',
        ];
        const cards = [
            ...document.querySelectorAll(
                '[data-test^="dashboard-count-"]:not([data-test$="-value"])',
            ),
        ];

        expect(cards.map((card) => card.getAttribute('data-test'))).toEqual(
            keys.map((key) => `dashboard-count-${key}`),
        );
        expect(
            cards.map((card) => card.querySelector('p')?.textContent),
        ).toEqual([
            'Menunggu persetujuan',
            'Terdaftar hari ini',
            'Sedang menunggu',
            'Selesai hari ini',
        ]);
        expect(
            keys.map(
                (key) => byTest(`dashboard-count-${key}-value`)?.textContent,
            ),
        ).toEqual(['4', '9', '2', '1']);
    });

    it('D-162: satu tombol utama "Buka antrean" ke sesi pilihan server; aksi baris sesi ke queue_url masing-masing', () => {
        renderFull(['queue.manage', 'schedules.manage']);

        const primary = document.querySelectorAll(
            '[data-test="dashboard-open-queue"]',
        );
        const sessions = byTest('dashboard-sessions') as HTMLElement;
        const rows = [...sessions.querySelectorAll('li')];
        const actions = rows.map((row) => row.querySelector('a'));

        expect(primary).toHaveLength(1);
        expect(primary[0].textContent).toBe('Buka antrean');
        expect(primary[0].getAttribute('href')).toBe(
            '/staff/queue?session_id=21',
        );
        expect(
            within(sessions).getByRole('heading', { level: 2 }).textContent,
        ).toBe('Sesi hari ini');
        expect(rows).toHaveLength(2);
        expect(actions.map((link) => link?.textContent)).toEqual([
            'Buka antrean',
            'Buka antrean',
        ]);
        expect(actions.map((link) => link?.getAttribute('href'))).toEqual([
            '/staff/queue?session_id=21',
            '/staff/queue?session_id=22',
        ]);
        // Bentuk outline aksi baris (bukan tombol utama) dihitung dari gaya terhitung di Browser `ResponsiveLayoutTest` (`rowActionsOutline`), bukan dari string kelas.
    });

    it('D-162: Dokter & cabang yang Anda tangani — satu baris dokter, chip cabang berurutan', () => {
        renderFull(['queue.manage', 'schedules.manage']);

        const doctors = byTest('dashboard-doctors') as HTMLElement;
        const rows = doctors.querySelectorAll(
            'li[data-test^="dashboard-doctor-"]',
        );

        expect(
            within(doctors).getByRole('heading', { level: 2 }).textContent,
        ).toBe('Dokter & cabang yang Anda tangani');
        expect(rows).toHaveLength(1);
        expect(
            [...doctors.querySelectorAll('[data-slot="badge"]')].map(
                (chip) => chip.textContent,
            ),
        ).toEqual(branchNames);
    });

    it('D-162 Q5: tanpa izin queue.manage tidak ada seksi Sesi hari ini dan tombol utama; kartu dan dokter tetap', () => {
        renderFull(['schedules.manage']);

        expect(byTest('dashboard-sessions')).toBeNull();
        expect(byTest('dashboard-open-queue')).toBeNull();
        expect(byTest('dashboard-count-waiting')).not.toBeNull();
        expect(byTest('dashboard-doctors')).not.toBeNull();
    });
});

// PK-26, D-529: kartu "Perlu ditangani" tepat di bawah Pengingat, sebelum kartu angka (project_doc/domains/04-booking/ui.md §2.7).
describe('staff/dashboard kartu "Perlu ditangani" (PK-26, D-529)', () => {
    it('PK-26: tanpa prop atau total 0 tidak ada kartu dan tidak ada placeholder', () => {
        renderDashboard(0);
        expect(byTest('dashboard-needs-attention')).toBeNull();

        cleanup();
        renderDashboard(0, needsAttention(0));
        expect(byTest('dashboard-needs-attention')).toBeNull();
        expect(document.querySelectorAll('[data-slot="card"]')).toHaveLength(6);
    });

    it('PK-26: kartu tampil tepat di bawah alert Pengingat dan sebelum kartu angka', () => {
        renderDashboard(2, needsAttention(2));

        const pending = byTest('dashboard-pending-alert') as Element;
        const attention = byTest('dashboard-needs-attention') as Element;
        const counts = byTest('dashboard-count-waiting') as Element;

        expect(pending.nextElementSibling).toBe(attention);
        expect(
            attention.compareDocumentPosition(counts) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(document.querySelectorAll('h1')).toHaveLength(1);
    });

    it('PK-26: kartu berdiri sendiri bila tidak ada Pengingat', () => {
        renderDashboard(0, needsAttention(1));

        expect(byTest('dashboard-pending-alert')).toBeNull();
        expect(byTest('dashboard-needs-attention')).not.toBeNull();
    });
});

describe('staff/dashboard fokus setelah baris terakhir kartu ditangani (PK-38, D-698)', () => {
    // domains/04-booking/ui.md §2.7 butir 1b dan design/06-accessibility.md §Fokus keyboard: dialog mengembalikan fokus ke pemicu atau ke
    // tujuan yang masih tersedia (wadah isi halaman, pola `pages/staff/appointments/show.tsx:44-49`), tidak ke body.
    it('PK-38, D-698: baris terakhir ditangani, prop menjadi kosong, fokus kembali ke wadah isi dashboard dan bukan ke body', async () => {
        const { rerender } = renderDashboard(0, needsAttentionAppointments(1));

        fireEvent.click(
            screen.getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );
        const dialog = await screen.findByRole('dialog');
        fireEvent.click(
            within(dialog).getByRole('button', { name: 'Tandai Tidak Hadir' }),
        );
        // Urutan nyata Inertia: props baru (baris hilang) tiba, lalu `onSuccess` menutup dialog.
        const options = post.mock.calls[0][2] as {
            onSuccess: () => void;
        };
        rerender(dashboardElement(0, needsAttentionAppointments(0)));
        expect(byTest('dashboard-needs-attention')).toBeNull();
        act(() => options.onSuccess());

        await waitFor(() =>
            expect(document.activeElement).toBe(byTest('dashboard-content')),
        );
        expect(document.activeElement).not.toBe(document.body);
        expect(byTest('dashboard-needs-attention')).toBeNull();
    });
});
