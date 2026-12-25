import type { ComponentProps } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { stubMatchMedia } from '@/test-support/hooks/stub-match-media';
import Whatsapp from '@/pages/admin/whatsapp';

const router = vi.hoisted(() => ({ reload: vi.fn(), get: vi.fn() }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    router,
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    usePage: () => ({
        url: '/admin/whatsapp',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

beforeAll(() => {
    stubMatchMedia();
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
    vi.unstubAllGlobals();
});

const DELIVERY = {
    id: 7,
    attempted_at: '2026-11-13T09:50:00.000000Z',
    phone_masked: '0812••••7890',
    attempt_number: 2,
    delivery_state: 'accepted_by_client' as const,
    delivery_state_label: 'Diterima layanan WhatsApp',
    error_code: null,
};

function renderPage(overrides: Partial<ComponentProps<typeof Whatsapp>> = {}) {
    return render(
        <Whatsapp
            numbers={[
                {
                    session: 'main',
                    name: 'Nomor utama (OTP)',
                    branch: null,
                    phone_masked: '0898••••3210',
                    account_name: 'Klinik Edrizal',
                    state: 'connected',
                    state_label: 'Tersambung',
                    last_connected_at: null,
                    failures_24h: 1,
                },
            ]}
            pairing={null}
            serviceError={null}
            checkedAt="2026-11-13T10:00:00.000000Z"
            deliveries={{
                data: [DELIVERY],
                meta: {
                    current_page: 1,
                    per_page: 10,
                    last_page: 1,
                    from: 1,
                    to: 1,
                    total: 1,
                },
                links: { prev: null, next: null },
            }}
            filters={{ q: null }}
            {...overrides}
        />,
    );
}

describe('admin/whatsapp (OPS-02, OPS-04, D-890)', () => {
    it.each([true, false])(
        'D-913: Lihat antrean tersedia dengan pengiriman OTP %s',
        (isSuperadmin) => {
            renderPage(isSuperadmin ? {} : { deliveries: null, filters: null });
            const link = screen.getByRole('link', { name: 'Lihat antrean' });
            expect(link.getAttribute('href')).toBe('/admin/whatsapp/queue');
            expect(link.dataset.variant).toBe('outline');
        },
    );

    it('judul halaman dan h1 "WhatsApp"', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe('WhatsApp');
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('WhatsApp');
    });

    it('terhubung: badge, "Diperiksa pada" zona klinik, tabel pengiriman dengan nomor tersamar dan label status; tanpa nomor penuh dan tanpa QR', () => {
        renderPage();

        expect(screen.getByText('Tersambung').dataset.tone).toBe('success');
        expect(
            screen.getByText('Diperiksa pada 13 Nov 2026, 17.00 WIB'),
        ).toBeTruthy();
        expect(screen.getByText('Pengiriman terakhir')).toBeTruthy();
        expect(screen.getByText('Klinik Edrizal')).toBeTruthy();
        expect(screen.getByText('0898••••3210')).toBeTruthy();
        const table = document.querySelector(
            '[data-test="whatsapp-delivery-table"]',
        );
        expect(table?.textContent).toContain('0812••••7890');
        expect(table?.textContent).toContain('Diterima layanan WhatsApp');
        expect(document.body.textContent).not.toContain('6281234567890');
        expect(document.body.textContent).not.toContain('0812 3456 7890');
        expect(document.querySelector('[data-test="whatsapp-qr"]')).toBeNull();
    });

    it('D-890: tetap tanpa tombol utama dan tanpa istilah kartu lama', () => {
        renderPage();
        expect(
            document.querySelector('button[data-variant="default"]'),
        ).toBeNull();
        expect(
            screen.getByRole('button', {
                name: 'Sambung ulang Nomor utama (OTP)',
            }).dataset.variant,
        ).toBe('outline');
        expect(screen.queryByRole('dialog')).toBeNull();
        for (const old of [
            'Sehat',
            'Bermasalah',
            'Status koneksi',
            'Pairing ulang',
            'Paksa pairing ulang',
        ])
            expect(document.body.textContent).not.toContain(old);
    });
    it('D-887: alert layanan menggantikan tabel nomor, Muat ulang dan pengiriman tetap tersedia', () => {
        const message = 'Layanan WhatsApp tidak dapat dihubungi.';
        renderPage({
            numbers: null,
            serviceError: { code: 'connection_failed', message },
        });
        const alert = screen.getByRole('alert');
        expect(alert.dataset.variant).toBe('danger');
        expect(alert.textContent).toContain('Status tidak dapat diperiksa');
        expect(alert.textContent).toContain(message);
        expect(screen.getAllByRole('table')).toHaveLength(1);
        expect(screen.getByText('Pengiriman terakhir')).toBeTruthy();
        expect(screen.queryByText('Nomor WhatsApp')).toBeNull();
        const reload = screen.getByRole('button', { name: 'Muat ulang' });
        expect(reload.dataset.variant).toBe('ghost');
        fireEvent.click(reload);
        expect(router.reload).toHaveBeenCalledTimes(1);
    });
    it('D-880: Admin cabang tanpa tabel pengiriman atau nomor utama', () => {
        renderPage({
            numbers: [
                {
                    session: 'branch:3',
                    name: 'Cabang Padang',
                    branch: { id: 3, name: 'Cabang Padang' },
                    phone_masked: null,
                    account_name: null,
                    state: 'not_configured',
                    state_label: 'Belum diatur',
                    last_connected_at: null,
                    failures_24h: null,
                },
            ],
            deliveries: null,
            filters: null,
        });
        expect(screen.getByText('Cabang Padang')).toBeTruthy();
        expect(screen.getAllByRole('table')).toHaveLength(1);
        expect(screen.queryByText('Nomor utama (OTP)')).toBeNull();
        expect(screen.queryByText('Pengiriman terakhir')).toBeNull();
        expect(screen.queryByRole('search')).toBeNull();
    });
    it('D-894: pairing membuka dialog sesi saat halaman dimuat', () => {
        renderPage({
            pairing: {
                session: 'main',
                name: 'Nomor utama (OTP)',
                state: 'connected',
                qr: null,
            },
        });
        expect(
            screen.getByRole('dialog', {
                name: 'Pindai kode QR WhatsApp nomor utama',
            }).textContent,
        ).toContain('WhatsApp nomor utama sudah tersambung.');
    });
});
