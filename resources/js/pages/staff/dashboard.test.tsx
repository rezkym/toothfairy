import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import Dashboard from '@/pages/staff/dashboard';

const { pageProps } = vi.hoisted(() => ({
    pageProps: {
        current: {} as Record<string, unknown>,
    },
}));

vi.mock('@inertiajs/react', () => ({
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

// D-402: isi halaman `staff/dashboard` bagian pengingat (BOOK-17, D-123, D-124, design/06 §4) dibuktikan di sini (dulu
// Browser `StaffDashboardTest`, ID sumber sama). Pengalihan `/dashboard` → `/staff/dashboard`: Feature
// `Appointments/DashboardEntryTest`; menu Dashboard aktif: `app-sidebar.test.tsx`.
afterEach(cleanup);

function renderDashboard(pendingCount: number) {
    pageProps.current = {
        auth: {
            user: {
                permissions: ['queue.manage', 'schedules.manage'],
            },
        },
    };

    return render(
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
        />,
    );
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
        // Asersi kelas (`bg-warning-soft` = alert warning, design/04 §4): Alert tanpa atribut varian, jadi diusulkan sebagai pengecualian 06 §E di luar D-385 (2), menunggu keputusan orchestrator (OQ-110).
        expect(alert?.className).toContain('bg-warning-soft');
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
