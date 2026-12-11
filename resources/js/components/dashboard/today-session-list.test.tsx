import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { DashboardSession } from '@/components/dashboard/today-session-list';
import { TodaySessionList } from '@/components/dashboard/today-session-list';

vi.mock('@inertiajs/react', () => ({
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

// Harapan dari domains/04-booking/ui.md §2.7 staff/dashboard butir (3) + kosong, kontrak todaySessions domains/04-booking/backend.md §5 [D-161],
// design/04-components/02-cards-alerts-badges.md §8.2 (tone SessionState), design/04-components/03-tables-lists.md §Daftar baris dan ringkasan (daftar baris), design/04-components/05-overlays-feedback.md §8 (kosong: bingkai + judul tetap), design/05-ux-writing.md §15.1 (rentang + zona
// cabang) dan keputusan D-162 (Q3, Q5, Q6, Q9).
afterEach(() => cleanup());

function row(id: number): HTMLElement {
    const element = document.querySelector<HTMLElement>(
        `[data-test="dashboard-session-${id}"]`,
    );

    if (element === null) {
        throw new Error(`Baris sesi ${id} tidak ada`);
    }

    return element;
}

function session(overrides: Partial<DashboardSession> = {}): DashboardSession {
    return {
        id: 12,
        doctor_name: 'drg. Rina Wijaya',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-12T01:00:00.000000Z',
        ends_at: '2026-11-12T05:00:00.000000Z',
        state: 'open',
        state_label: 'Dibuka',
        is_running: false,
        capacity: 10,
        filled_capacity: 3,
        remaining_capacity: 7,
        current_queue_number: null,
        queue_url: '/staff/queue?session_id=12',
        ...overrides,
    };
}

describe('TodaySessionList (domains/04-booking/ui.md §2.7 staff/dashboard butir (3), D-161, D-162)', () => {
    it('seksi bertajuk h2 "Sesi hari ini"', () => {
        render(<TodaySessionList sessions={[session()]} canManageSchedules />);

        expect(
            screen.getByRole('heading', { level: 2, name: 'Sesi hari ini' }),
        ).toBeTruthy();
    });

    it('baris: dokter · cabang, rentang jam + zona cabang, terisi/kapasitas, nomor dilayani "—" bila null', () => {
        render(<TodaySessionList sessions={[session()]} canManageSchedules />);

        const item = row(12);
        expect(
            within(item).getByText('drg. Rina Wijaya · Cabang Utama'),
        ).toBeTruthy();
        expect(item.textContent).toContain('08.00–12.00 WIB');
        expect(item.textContent).toContain('Terisi 3/10');
        expect(item.textContent).toContain('Dilayani —');
        expect(item.textContent).not.toContain('Sedang berjalan');
    });

    it('nomor dilayani tampil bila ada; sesi berjalan disebut sebagai teks, bukan badge kedua', () => {
        render(
            <TodaySessionList
                sessions={[
                    session({ current_queue_number: 4, is_running: true }),
                ]}
                canManageSchedules
            />,
        );

        const item = row(12);
        expect(item.textContent).toContain('Dilayani 4');
        expect(item.textContent).toContain('Sedang berjalan');
        expect(item.querySelectorAll('[data-slot="badge"]')).toHaveLength(1);
    });

    it('badge = state_label server dengan tone SessionState (open → success, closed → neutral)', () => {
        render(
            <TodaySessionList
                sessions={[
                    session(),
                    session({
                        id: 13,
                        state: 'closed',
                        state_label: 'Ditutup',
                    }),
                ]}
                canManageSchedules
            />,
        );

        const open = row(12).querySelector('[data-slot="badge"]');
        const closed = row(13).querySelector('[data-slot="badge"]');
        expect(open?.textContent).toBe('Dibuka');
        expect(open?.getAttribute('data-tone')).toBe('success');
        expect(closed?.textContent).toBe('Ditutup');
        expect(closed?.getAttribute('data-tone')).toBe('neutral');
    });

    it('aksi baris "Buka antrean" = tombol outline ke queue_url server, ber-aria-label nama sesi', () => {
        render(<TodaySessionList sessions={[session()]} canManageSchedules />);

        const link = within(row(12)).getByRole('link', {
            name: 'Buka antrean drg. Rina Wijaya · Cabang Utama 08.00–12.00 WIB',
        });
        expect(link.getAttribute('href')).toBe('/staff/queue?session_id=12');
        expect(link.textContent).toBe('Buka antrean');
        expect(link.getAttribute('data-variant')).toBe('outline');
    });

    it('tanpa queue_url tidak ada aksi baris', () => {
        render(
            <TodaySessionList
                sessions={[session({ queue_url: null })]}
                canManageSchedules
            />,
        );

        expect(within(row(12)).queryByRole('link')).toBeNull();
    });

    it('kosong: judul tetap, "Tidak ada sesi hari ini." + link "Lihat jadwal" ke staff.schedules.index', () => {
        render(<TodaySessionList sessions={[]} canManageSchedules />);

        expect(
            screen.getByRole('heading', { name: 'Sesi hari ini' }),
        ).toBeTruthy();
        expect(screen.getByText('Tidak ada sesi hari ini.')).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Lihat jadwal' })
                .getAttribute('href'),
        ).toBe('/staff/schedules');
        expect(screen.queryByRole('list')).toBeNull();
    });

    it('kosong tanpa izin schedules.manage: hanya kalimat, tanpa link yang menuju 403', () => {
        render(<TodaySessionList sessions={[]} canManageSchedules={false} />);

        expect(screen.getByText('Tidak ada sesi hari ini.')).toBeTruthy();
        expect(screen.queryByRole('link')).toBeNull();
    });
});
