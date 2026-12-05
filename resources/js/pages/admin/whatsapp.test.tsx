import type { ComponentProps } from 'react';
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

function renderPage(overrides: Partial<ComponentProps<typeof Whatsapp>> = {}) {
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
            {...overrides}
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

        // Asersi kelas (`bg-primary-gradient` = tombol utama, design/06 §5): kelas itu satu-satunya penanda tombol utama (Button tanpa atribut varian), jadi diusulkan sebagai pengecualian 06 §E di luar D-385 (2), menunggu keputusan orchestrator (OQ-110).
        const primary = Array.from(
            document.querySelectorAll('button[data-slot="button"]'),
        ).filter((button) => button.className.includes('bg-primary-gradient'));

        expect(primary).toHaveLength(0);
        expect(
            screen.getByRole('button', { name: 'Pairing ulang' }),
        ).not.toBeNull();
    });

    // Dipindah dari Browser (D-402): D-241 butir 2–3 — props `summary`, `account`, `deliveryFailures` diteruskan ke kartu status.
    // Isi tiap kondisi: `whatsapp-status-card.test.tsx`; data dari server: Feature `WhatsappHealthSummaryTest`.
    it('D-241: ringkasan Sehat, akun pengirim terformat, dan keterangan gagal 24 jam diteruskan ke kartu status', () => {
        renderPage({
            account: { phone: '6289876543210', name: 'Klinik Edrizal' },
            deliveryFailures: {
                count: 1,
                last_failed_at: '2026-11-13T09:15:00.000000Z',
            },
        });
        const text = (id: string) =>
            document.querySelector(`[data-test="${id}"]`)?.textContent;

        expect(text('whatsapp-summary')).toContain('Sehat');
        expect(text('whatsapp-account-phone')).toBe('0898 7654 3210');
        expect(text('whatsapp-account-name')).toBe('Klinik Edrizal');
        expect(text('whatsapp-delivery-failures')).toBe(
            '1 pengiriman OTP gagal dalam 24 jam terakhir · terakhir 13 Nov 2026, 16.15',
        );
    });

    it('D-241: Bermasalah menampilkan alasan dan tanpa blok akun', () => {
        renderPage({
            summary: {
                status: 'problem',
                label: 'Bermasalah',
                reason: 'needs_pairing',
                reason_label: 'Perlu pairing',
            },
        });

        expect(
            document.querySelector('[data-test="whatsapp-summary"]')
                ?.textContent,
        ).toContain('Bermasalah');
        expect(
            document.querySelector('[data-test="whatsapp-summary-reason"]')
                ?.textContent,
        ).toBe('Alasan: Perlu pairing');
        expect(
            document.querySelector('[data-test="whatsapp-account"]'),
        ).toBeNull();
    });
});
