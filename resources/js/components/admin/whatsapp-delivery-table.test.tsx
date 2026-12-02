import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { WhatsappDeliveryTable } from '@/components/admin/whatsapp-delivery-table';
import type { WhatsappDelivery } from '@/components/admin/whatsapp-delivery-table';
import { expectEmptyTable } from '@/components/ui/empty-table-expectation';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    // D-285/D-289: Data Table membaca `url`; sel waktu membaca `clinicTimezone` (prop `timeZone` dihapus).
    usePage: () => ({
        url: '/admin/whatsapp',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

// D-331: toolbar yang membungkus tabel memakai `useIsPhone` (matchMedia); jsdom tidak menyediakannya.
beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

// Harapan: kontrak 03-system-design §2.2 (D-202: nomor tersamar; D-255: `deliveries` berpaginasi server dan bisa dicari, label D-20 dari server, kode galat
// atau null, bisa kosong), design/04 §5.2 (WhatsappDeliveryState: queued neutral, attempted info, accepted_by_client
// success, failed danger, connection_disconnected danger), design/04 §7.1 (nilai kosong "—", angka tabular rata kanan),
// design/04 §10 (kosong: judul tetap + satu kalimat), design/07 §3, teks D-203 (a). D-288: tanpa teks jumlah
// `whatsapp-deliveries-count` (rentang "1–10 dari N" di baris bawah, D-291); D-285/D-289: sel waktu membaca zona klinik dari
// `usePage().props.clinicTimezone`, prop `timeZone` dihapus.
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

/** Bentuk paginator Resource Laravel untuk `rows` pada satu halaman. */
function page(rows: WhatsappDelivery[], total = rows.length) {
    return {
        data: rows,
        meta: {
            current_page: 1,
            per_page: 10,
            last_page: 1,
            from: rows.length > 0 ? 1 : null,
            to: rows.length || null,
            total,
        },
        links: { prev: null, next: null },
    };
}

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

const ROW: WhatsappDelivery = {
    id: 7,
    attempted_at: '2026-11-13T09:50:00.000000Z',
    phone_masked: '0812••••7890',
    attempt_number: 2,
    delivery_state: 'accepted_by_client',
    delivery_state_label: 'Diterima layanan WhatsApp',
    error_code: null,
};

describe('WhatsappDeliveryTable (D-20, D-202, D-203)', () => {
    it('judul, keterangan, kolom, dan isi baris: waktu zona klinik, nomor tersamar, percobaan ke-n, badge, kode galat "—"', () => {
        render(
            <WhatsappDeliveryTable
                deliveries={page([
                    ROW,
                    {
                        ...ROW,
                        id: 8,
                        attempt_number: 3,
                        delivery_state: 'connection_disconnected',
                        delivery_state_label: 'WhatsApp terputus',
                        error_code: 'needs_pairing',
                    },
                ])}
                q={null}
            />,
        );

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pengiriman terakhir',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText('Pengiriman kode OTP, terbaru lebih dulu.'),
        ).not.toBeNull();
        expect(
            screen.getAllByRole('columnheader').map((cell) => cell.textContent),
        ).toEqual([
            'Waktu',
            'Nomor tujuan',
            'Percobaan',
            'Status',
            'Kode galat',
        ]);

        expect(byTest('delivery-7-time')?.textContent).toContain(
            '13 Nov 2026, 16.50',
        );
        expect(byTest('delivery-7-phone')?.textContent).toBe('0812••••7890');
        expect(byTest('delivery-7-attempt')?.textContent).toContain('ke-2');
        expect(byTest('delivery-7-state')?.textContent).toBe(
            'Diterima layanan WhatsApp',
        );
        expect(byTest('delivery-7-error')?.textContent).toContain('—');
        expect(byTest('delivery-8-error')?.textContent).toContain(
            'needs_pairing',
        );
        expect(byTest('delivery-8-attempt')?.textContent).toContain('ke-3');
    });

    it('tone badge per WhatsappDeliveryState sesuai design/04 §5.2', () => {
        const tones = {
            queued: 'bg-muted',
            attempted: 'bg-info-soft',
            accepted_by_client: 'bg-success-soft',
            failed: 'bg-danger-soft',
            connection_disconnected: 'bg-danger-soft',
        } as const;
        const rows = Object.keys(tones).map((state, index) => ({
            ...ROW,
            id: index + 1,
            delivery_state: state as WhatsappDelivery['delivery_state'],
            delivery_state_label: state,
        }));

        render(<WhatsappDeliveryTable deliveries={page(rows)} q={null} />);

        rows.forEach((row) => {
            // `delivery-{id}-state` kini sel tabel; badge di dalamnya (selector berubah, makna sama).
            expect(
                byTest(`delivery-${row.id}-state`)?.querySelector(
                    '[data-slot="badge"]',
                )?.className,
            ).toContain(tones[row.delivery_state]);
        });
    });

    it('kosong (D-273): judul kartu tetap, tabel dan judul lima kolom tetap, satu baris memuat kalimat', () => {
        render(<WhatsappDeliveryTable deliveries={page([])} q={null} />);

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pengiriman terakhir',
            }),
        ).not.toBeNull();
        expectEmptyTable(
            screen.getByRole('table'),
            5,
            'whatsapp-deliveries-empty',
            'Belum ada pengiriman kode OTP.',
        );
    });

    it('memakai ui/table (D-255); kolom pencarian, D-288 tanpa teks total tetapi rentang di baris bawah, dan kalimat tidak cocok saat q berlaku', () => {
        const { rerender } = render(
            <WhatsappDeliveryTable deliveries={page([ROW], 21)} q={null} />,
        );

        expect(screen.getByRole('table').getAttribute('data-slot')).toBe(
            'table',
        );
        expect(
            (
                screen.getByLabelText('Cari pengiriman') as HTMLInputElement
            ).getAttribute('placeholder'),
        ).toBe('Status atau kode galat');
        expect(byTest('whatsapp-deliveries-count')).toBeNull();
        expect(
            byTest('whatsapp-deliveries-pagination')?.querySelector(
                '[data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–1 dari 21');

        rerender(<WhatsappDeliveryTable deliveries={page([], 0)} q="zzz" />);

        expectEmptyTable(
            screen.getByRole('table'),
            5,
            'whatsapp-deliveries-empty',
            'Tidak ada pengiriman yang cocok. Periksa kata kunci.',
        );
    });
});
