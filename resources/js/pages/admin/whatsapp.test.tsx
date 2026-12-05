import { cleanup, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { stubMatchMedia } from '@/hooks/stub-match-media';
import Whatsapp from '@/pages/admin/whatsapp';

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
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

function renderPage() {
    return render(
        <Whatsapp
            connection={{ state: 'connected', label: 'Terhubung' }}
            qr={null}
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
            account={null}
            summary={{
                status: 'healthy',
                label: 'Sehat',
                reason: null,
                reason_label: null,
            }}
            deliveryFailures={{ count: 0, last_failed_at: null }}
        />,
    );
}

// Harapan dipindah dari Browser (D-402): design/06 §5 baris admin/whatsapp, D-202 dan D-203 (judul, h1; kartu status lalu kartu
// pengiriman; "Diperiksa pada" zona klinik; nomor tujuan tersamar; QR hanya saat perlu pairing; tanpa tombol utama —
// "Pairing ulang" berupa outline merah).
describe('admin/whatsapp (OPS-02, OPS-04, D-202, D-203)', () => {
    it('judul halaman dan h1 "WhatsApp"', () => {
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe('WhatsApp');
        expect(
            screen.getByRole('heading', { level: 1, hidden: true }).textContent,
        ).toBe('WhatsApp');
    });

    it('terhubung: badge, "Diperiksa pada" zona klinik, tabel pengiriman dengan nomor tersamar dan label status; tanpa nomor penuh dan tanpa QR', () => {
        renderPage();

        expect(
            document.querySelector('[data-test="whatsapp-connection-badge"]')
                ?.textContent,
        ).toBe('Terhubung');
        expect(
            document.querySelector('[data-test="whatsapp-checked-at"]')
                ?.textContent,
        ).toBe('Diperiksa pada 13 Nov 2026, 17.00');
        const table = document.querySelector(
            '[data-test="whatsapp-delivery-table"]',
        );
        expect(table?.textContent).toContain('0812••••7890');
        expect(table?.textContent).toContain('Diterima layanan WhatsApp');
        expect(document.body.textContent).not.toContain('6281234567890');
        expect(document.body.textContent).not.toContain('0812 3456 7890');
        expect(document.querySelector('[data-test="whatsapp-qr"]')).toBeNull();
    });

    it('design/06 §5: tanpa tombol utama di halaman (Pairing ulang berupa outline)', () => {
        renderPage();

        const primary = Array.from(
            document.querySelectorAll('button[data-slot="button"]'),
        ).filter((button) => button.className.includes('bg-primary-gradient'));

        expect(primary).toHaveLength(0);
        expect(
            screen.getByRole('button', { name: 'Pairing ulang' }),
        ).not.toBeNull();
    });
});
