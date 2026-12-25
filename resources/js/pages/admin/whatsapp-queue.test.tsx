import type { ComponentProps } from 'react';
import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, beforeAll, expect, it, vi } from 'vite-plus/test';
import { singlePage } from '@/components/paginated';
import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import WhatsappQueue from '@/pages/admin/whatsapp-queue';

const router = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn() }));
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router,
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    usePage: () => ({
        url: '/admin/whatsapp/queue',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeAll(() => stubMatchMedia());
afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});

function show(overrides: Partial<ComponentProps<typeof WhatsappQueue>> = {}) {
    render(
        <WhatsappQueue
            waiting={[]}
            failed={singlePage([])}
            serviceError={null}
            checkedAt="2036-11-10T10:00:00Z"
            {...overrides}
        />,
    );
}

it('D-907, D-913: judul, breadcrumb, waktu pemeriksaan dan muat ulang manual', () => {
    show();
    expect(document.title).toBe('Antrean pesan WhatsApp');
    expect(WhatsappQueue.layout.breadcrumbs).toEqual([
        { title: 'WhatsApp', href: { method: 'get', url: '/admin/whatsapp' } },
        {
            title: 'Antrean pesan WhatsApp',
            href: { method: 'get', url: '/admin/whatsapp/queue' },
        },
    ]);
    expect(
        screen.getByRole('heading', { level: 1, hidden: true }).textContent,
    ).toBe('Antrean pesan WhatsApp');
    expect(
        screen.getByText('Diperiksa pada 10 Nov 2036, 17.00 WIB'),
    ).toBeTruthy();
    expect(
        screen.getByRole('heading', { level: 2, name: 'Menunggu dikirim' }),
    ).toBeTruthy();
    expect(
        screen.getByRole('heading', { level: 2, name: 'Gagal terkirim' }),
    ).toBeTruthy();

    const reload = screen.getByRole('button', { name: 'Muat ulang' });
    expect(reload.dataset.variant).toBe('ghost');
    fireEvent.click(reload);
    expect(router.reload).toHaveBeenCalledTimes(1);
});

it('D-911: galat layanan menggantikan tabel menunggu tetapi tabel gagal tetap ada', () => {
    const message = 'Layanan WhatsApp tidak dapat dihubungi.';
    show({
        waiting: null,
        serviceError: { code: 'connection_failed', message },
    });
    const waiting = within(
        screen.getByRole('region', { name: 'Menunggu dikirim' }),
    );
    expect(waiting.getByRole('alert').textContent).toContain(message);
    expect(waiting.queryByRole('table')).toBeNull();
    expect(
        within(
            screen.getByRole('region', { name: 'Gagal terkirim' }),
        ).getByRole('table'),
    ).toBeTruthy();
});
