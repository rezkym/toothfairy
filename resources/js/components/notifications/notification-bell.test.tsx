import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { NotificationItem } from '@/components/notifications/notification-bell';
import { NotificationBell } from '@/components/notifications/notification-bell';
import type { PollingResult } from '@/hooks/use-polling';

// Harapan dari domains/09-notifications/ui.md §2, §3.1, §5 (panel, isi, state, perilaku), design/03-layout-navigation.md §2.2 butir 1 (titik `--danger-solid`, angka di
// `aria-label` "Notifikasi, 3 belum dibaca", polling 10 dtk), design/05-ux-writing.md §14.2 ("Hari ini, 14.32"), PRD LIVE-03/04,
// D-159 (prop opsional `notifications`, POST read/read-all + flash `unread_count`) dan D-160 butir 1–10.
type VisitOptions = Record<string, (...args: unknown[]) => unknown> & {
    only?: string[];
    async?: boolean;
    preserveScroll?: boolean;
    preserveState?: boolean;
};

const mocks = vi.hoisted(() => ({
    props: {} as Record<string, unknown>,
    reload: vi.fn(),
    post: vi.fn(),
    visit: vi.fn(),
    usePolling: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: mocks.props }),
    router: { reload: mocks.reload, post: mocks.post, visit: mocks.visit },
}));

vi.mock('@/hooks/use-polling', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/hooks/use-polling')>()),
    usePolling: mocks.usePolling,
}));

const UNREAD_WITH_URL: NotificationItem = {
    id: '0b8f6a52-0000-4000-8000-000000000001',
    patient_name: 'Siti Aminah',
    message: 'Pendaftaran Siti Aminah disetujui.',
    // 07.32Z = 14.32 WIB.
    created_at: '2026-11-11T07:32:00.000000Z',
    read_at: null,
    url: '/appointments/5',
};
const UNREAD_WITHOUT_URL: NotificationItem = {
    id: '0b8f6a52-0000-4000-8000-000000000002',
    patient_name: 'Budi Santoso',
    message: 'Jadwal sesi Budi Santoso berubah.',
    created_at: '2026-11-10T03:05:00.000000Z',
    read_at: null,
    url: null,
};
const READ_WITH_URL: NotificationItem = {
    id: '0b8f6a52-0000-4000-8000-000000000003',
    patient_name: 'Dodi Pemilik',
    message: 'Pendaftaran Dodi Pemilik ditolak.',
    created_at: '2026-11-08T02:00:00.000000Z',
    read_at: '2026-11-09T02:00:00.000000Z',
    url: '/appointments/9',
};
const WITHOUT_PATIENT: NotificationItem = {
    id: '0b8f6a52-0000-4000-8000-000000000004',
    patient_name: null,
    message: 'Kode reset password dibuat.',
    created_at: '2026-11-11T01:00:00.000000Z',
    read_at: null,
    url: null,
};

function polling(
    unreadCount: number | null,
    lastUpdatedAt: string | null = '2026-11-11T09:00:00.000Z',
): PollingResult<{ unread_count: number }> {
    return {
        data: unreadCount === null ? null : { unread_count: unreadCount },
        isStale: false,
        lastUpdatedAt,
        error: null,
        refresh: vi.fn(),
    };
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (!element) {
        throw new Error(`[data-test="${id}"] tidak ditemukan`);
    }

    return element;
}

function bell(): HTMLElement {
    return byTest('notification-bell');
}

function lastOptions(mock: ReturnType<typeof vi.fn>): VisitOptions {
    const call = mock.mock.calls.at(-1);

    return (mock === mocks.reload ? call?.[0] : call?.[2]) as VisitOptions;
}

/** Buka panel lalu selesaikan partial reload dengan daftar yang diberikan. */
function openWith(items: NotificationItem[]): void {
    fireEvent.click(bell());
    mocks.props.notifications = items;
    act(() => {
        lastOptions(mocks.reload).onSuccess?.();
    });
}

beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    // 09.00Z = 16.00 WIB, 11 Nov 2026.
    vi.setSystemTime(new Date('2026-11-11T09:00:00.000Z'));
    mocks.props = { clinicTimezone: 'Asia/Jakarta' };
    mocks.usePolling.mockReturnValue(polling(3));
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.clearAllMocks();
});

describe('NotificationBell — lonceng (design/03-layout-navigation.md §2.2 butir 1, domains/09-notifications/ui.md §3.1)', () => {
    it('LIVE-03: jumlah dari polling unread-count tiap 10 dtk', () => {
        render(<NotificationBell />);

        expect(mocks.usePolling).toHaveBeenCalledWith(
            '/polling/notifications/unread-count',
            10000,
        );
    });

    it('ada belum dibaca: titik --danger-solid 8px + angka di aria-label, aria-haspopup dialog', () => {
        render(<NotificationBell />);

        expect(bell().getAttribute('aria-label')).toBe(
            'Notifikasi, 3 belum dibaca',
        );
        expect(bell().getAttribute('aria-haspopup')).toBe('dialog');
        expect(bell().getAttribute('aria-expanded')).toBe('false');
        expect(byTest('notification-bell-dot').className).toContain(
            'bg-danger-solid',
        );
        expect(byTest('notification-bell-dot').className).toContain('size-2');
        // design/02-design-tokens.md §5: tanpa badge saturasi penuh berteks putih — angka tidak tampil di lonceng.
        expect(bell().textContent).not.toContain('3');
    });

    it('nol atau belum ada respons: aria-label "Notifikasi" tanpa titik', () => {
        mocks.usePolling.mockReturnValue(polling(0));
        const { rerender } = render(<NotificationBell />);

        expect(bell().getAttribute('aria-label')).toBe('Notifikasi');
        expect(
            document.querySelector('[data-test="notification-bell-dot"]'),
        ).toBeNull();

        mocks.usePolling.mockReturnValue(polling(null, null));
        rerender(<NotificationBell />);

        expect(bell().getAttribute('aria-label')).toBe('Notifikasi');
    });

    it('tombol ikon bulat kaca 44px dengan cincin fokus D-114', () => {
        render(<NotificationBell />);

        expect(bell().className).toContain('rounded-full');
        expect(bell().className).toContain('bg-glass');
        expect(bell().className).toContain('size-11');
        expect(bell().className).toContain('focus-visible:outline-ring');
    });
});

describe('NotificationBell — komponen kit (D-252, MT-T12.1-03)', () => {
    it('tombol lonceng dan baris notifikasi memakai Button kit', () => {
        render(<NotificationBell />);

        // Tooltip menimpa data-slot pemicunya; kelas dasar Button kit membuktikan pemakaiannya.
        expect(bell().className).toContain('[&_svg]:shrink-0');

        openWith([UNREAD_WITH_URL, UNREAD_WITHOUT_URL]);

        const rows = document.querySelectorAll(
            '[data-test="notification-item"]',
        );

        expect(rows.length).toBe(2);

        for (const row of rows) {
            expect(row.getAttribute('data-slot')).toBe('button');
        }
    });
});

describe('NotificationBell — panel memuat, kosong, gagal (domains/09-notifications/ui.md §5, D-160 butir 5)', () => {
    it('buka = partial reload `notifications` (async), 3 skeleton, fokus ke judul panel', () => {
        render(<NotificationBell />);

        fireEvent.click(bell());

        expect(mocks.reload).toHaveBeenCalledTimes(1);
        expect(lastOptions(mocks.reload).only).toEqual(['notifications']);
        expect(lastOptions(mocks.reload).async).toBe(true);
        expect(bell().getAttribute('aria-expanded')).toBe('true');
        expect(
            document.querySelectorAll('[data-test="notification-skeleton"]'),
        ).toHaveLength(3);
        expect(document.activeElement).toBe(byTest('notification-panel-title'));
        expect(byTest('notification-panel-title').textContent).toBe(
            'Notifikasi',
        );
        expect(byTest('notification-panel').getAttribute('role')).toBe(
            'dialog',
        );
    });

    it('kosong: "Belum ada notifikasi."', () => {
        mocks.usePolling.mockReturnValue(polling(0));
        render(<NotificationBell />);

        openWith([]);

        expect(screen.getByText('Belum ada notifikasi.')).toBeTruthy();
        expect(
            document.querySelectorAll('[data-test="notification-skeleton"]'),
        ).toHaveLength(0);
        // Pengganti Browser NotificationPanelTest "D-31 ... tanpa notifikasi": tanpa titik, label "Notifikasi", dan tanpa
        // "Tandai semua dibaca" saat tidak ada yang belum dibaca dan daftar kosong.
        expect(bell().getAttribute('aria-label')).toBe('Notifikasi');
        expect(
            document.querySelector('[data-test="notification-bell-dot"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="notification-mark-all"]'),
        ).toBeNull();
    });

    it('gagal (jaringan/HTTP): "Gagal memuat notifikasi." + ghost "Coba lagi" yang memuat ulang', () => {
        render(<NotificationBell />);
        fireEvent.click(bell());

        let result: unknown;
        act(() => {
            result = lastOptions(mocks.reload).onNetworkError?.(
                new Error('offline'),
            );
        });

        expect(result).toBe(false);
        expect(screen.getByText('Gagal memuat notifikasi.')).toBeTruthy();

        fireEvent.click(byTest('notification-retry'));
        expect(mocks.reload).toHaveBeenCalledTimes(2);
        expect(
            document.querySelectorAll('[data-test="notification-skeleton"]'),
        ).toHaveLength(3);

        act(() => {
            result = lastOptions(mocks.reload).onHttpException?.({});
        });

        // false = modal galat bawaan Inertia tidak muncul; galat tetap di dalam panel.
        expect(result).toBe(false);
        expect(screen.getByText('Gagal memuat notifikasi.')).toBeTruthy();
    });
});

describe('NotificationBell — isi panel (domains/09-notifications/ui.md §2)', () => {
    it('header: badge jumlah + "Tandai semua dibaca" hanya bila ada belum dibaca', () => {
        const { rerender } = render(<NotificationBell />);

        openWith([UNREAD_WITH_URL]);

        expect(byTest('notification-panel-count').textContent).toBe('3');
        expect(byTest('notification-mark-all').textContent).toBe(
            'Tandai semua dibaca',
        );

        mocks.usePolling.mockReturnValue(polling(0));
        rerender(<NotificationBell />);

        expect(
            document.querySelector('[data-test="notification-panel-count"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="notification-mark-all"]'),
        ).toBeNull();
    });

    it('baris belum dibaca: titik pink + sr-only "Belum dibaca", judul nama pasien 600, kalimat, waktu relatif', () => {
        render(<NotificationBell />);

        openWith([UNREAD_WITH_URL, READ_WITH_URL]);

        const [unread, read] = Array.from(
            document.querySelectorAll<HTMLElement>(
                '[data-test="notification-item"]',
            ),
        );

        expect(unread.dataset.state).toBe('unread');
        expect(unread.querySelector('.bg-brand-pink')).not.toBeNull();
        expect(unread.querySelector('.sr-only')?.textContent).toBe(
            'Belum dibaca',
        );
        expect(
            unread.querySelector('[data-test="notification-item-title"]')
                ?.className,
        ).toContain('font-semibold');
        expect(unread.textContent).toContain('Siti Aminah');
        expect(unread.textContent).toContain(
            'Pendaftaran Siti Aminah disetujui.',
        );
        expect(
            unread.querySelector('[data-test="notification-item-time"]')
                ?.textContent,
        ).toBe('Hari ini, 14.32');

        expect(read.dataset.state).toBe('read');
        expect(read.querySelector('.bg-brand-pink')).toBeNull();
        expect(read.textContent).not.toContain('Belum dibaca');
        expect(
            read.querySelector('[data-test="notification-item-title"]')
                ?.className,
        ).toContain('font-normal');
        expect(
            read.querySelector('[data-test="notification-item-time"]')
                ?.textContent,
        ).toBe('8 Nov 2026, 09.00');
    });

    it('tanpa nama pasien: kalimat menjadi judul tanpa baris kedua (D-160 butir 7)', () => {
        render(<NotificationBell />);

        openWith([WITHOUT_PATIENT]);

        const item = byTest('notification-item');

        expect(
            item.querySelector('[data-test="notification-item-title"]')
                ?.textContent,
        ).toBe('Kode reset password dibuat.');
        expect(
            item.querySelector('[data-test="notification-item-message"]'),
        ).toBeNull();
    });

    it('tanpa footer "Lihat semua" (D-19)', () => {
        render(<NotificationBell />);

        openWith([UNREAD_WITH_URL]);

        expect(byTest('notification-panel').textContent).not.toContain(
            'Lihat semua',
        );
    });
});

describe('NotificationBell — tandai dibaca (LIVE-04, D-159, D-160 butir 4/6)', () => {
    it('tanpa url: POST read dengan partial `notifications`, panel tetap terbuka, angka dari flash langsung', () => {
        render(<NotificationBell />);
        openWith([UNREAD_WITHOUT_URL]);

        fireEvent.click(byTest('notification-item'));

        expect(mocks.post).toHaveBeenCalledTimes(1);
        expect(mocks.post.mock.calls[0][0]).toBe(
            `/notifications/${UNREAD_WITHOUT_URL.id}/read`,
        );
        const options = lastOptions(mocks.post);
        expect(options.only).toEqual(['notifications']);
        expect(options.preserveScroll).toBe(true);
        expect(options.preserveState).toBe(true);
        expect(options.async).toBe(true);

        act(() => {
            vi.setSystemTime(new Date('2026-11-11T09:00:03.000Z'));
            options.onFlash?.({ unread_count: 2 });
            options.onFinish?.();
        });

        expect(bell().getAttribute('aria-label')).toBe(
            'Notifikasi, 2 belum dibaca',
        );
        expect(mocks.visit).not.toHaveBeenCalled();
        expect(byTest('notification-panel')).toBeTruthy();
    });

    it('dengan url: POST read lalu buka objek dan tutup panel', () => {
        render(<NotificationBell />);
        openWith([UNREAD_WITH_URL]);

        fireEvent.click(byTest('notification-item'));
        act(() => {
            lastOptions(mocks.post).onFinish?.();
        });

        expect(mocks.visit).toHaveBeenCalledWith('/appointments/5');
        expect(
            document.querySelector('[data-test="notification-panel"]'),
        ).toBeNull();
    });

    it('sudah dibaca dengan url: langsung membuka objek tanpa POST', () => {
        render(<NotificationBell />);
        openWith([READ_WITH_URL]);

        fireEvent.click(byTest('notification-item'));

        expect(mocks.post).not.toHaveBeenCalled();
        expect(mocks.visit).toHaveBeenCalledWith('/appointments/9');
    });

    it('tandai semua: POST read-all, titik hilang dari flash 0', () => {
        render(<NotificationBell />);
        openWith([UNREAD_WITH_URL, UNREAD_WITHOUT_URL]);

        fireEvent.click(byTest('notification-mark-all'));

        expect(mocks.post.mock.calls[0][0]).toBe('/notifications/read-all');
        expect(lastOptions(mocks.post).only).toEqual(['notifications']);

        act(() => {
            vi.setSystemTime(new Date('2026-11-11T09:00:03.000Z'));
            lastOptions(mocks.post).onFlash?.({ unread_count: 0 });
        });

        expect(bell().getAttribute('aria-label')).toBe('Notifikasi');
        expect(
            document.querySelector('[data-test="notification-bell-dot"]'),
        ).toBeNull();
    });

    it('nilai terbaru menang: polling sesudah flash menggantikan angka flash', () => {
        const { rerender } = render(<NotificationBell />);
        openWith([UNREAD_WITH_URL]);
        fireEvent.click(byTest('notification-mark-all'));
        act(() => {
            vi.setSystemTime(new Date('2026-11-11T09:00:03.000Z'));
            lastOptions(mocks.post).onFlash?.({ unread_count: 0 });
        });

        // Polling lama (sebelum flash) tidak menimpa angka flash.
        mocks.usePolling.mockReturnValue(
            polling(3, '2026-11-11T09:00:00.000Z'),
        );
        rerender(<NotificationBell />);
        expect(bell().getAttribute('aria-label')).toBe('Notifikasi');

        // Notifikasi baru setelah itu: respons polling yang lebih baru menang.
        mocks.usePolling.mockReturnValue(
            polling(1, '2026-11-11T09:00:10.000Z'),
        );
        rerender(<NotificationBell />);
        expect(bell().getAttribute('aria-label')).toBe(
            'Notifikasi, 1 belum dibaca',
        );
    });
});
