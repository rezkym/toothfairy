import { cleanup, render } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';

import { WhatsappDeliveryTable } from '@/components/admin/whatsapp-delivery-table';
import { WhatsappStatusCard } from '@/components/admin/whatsapp-status-card';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    // D-285: tabel WhatsApp kini Data Table; `useDataTable` membaca `url`, selnya membaca `clinicTimezone`.
    usePage: () => ({
        url: '/admin/whatsapp',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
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

afterEach(() => cleanup());

describe('Card (design/04 §3, D-240)', () => {
    it('D-240: default radius, padding responsif, dan tanpa bayangan sesuai design/04 §3', () => {
        const { container } = render(<Card />);
        const classes = container.firstElementChild?.classList;

        for (const token of ['rounded-2xl', 'p-4', 'md:p-5', 'shadow-none']) {
            expect(classes?.contains(token)).toBe(true);
        }
    });

    it('D-252: susunan dasar kolom berjarak 16px agar kartu manual diganti <Card> tanpa override gap per berkas', () => {
        const { container } = render(<Card />);
        const classes = container.firstElementChild?.classList;

        for (const token of ['flex', 'flex-col', 'gap-4']) {
            expect(classes?.contains(token)).toBe(true);
        }

        expect(classes?.contains('gap-6')).toBe(false);
    });

    it.each(['status', 'delivery'])('D-240: kelas efektif pemakai %s sama dengan sebelum refactor setelah twMerge', (kind) => {
        const { container } = render(
            kind === 'status' ? (
                <WhatsappStatusCard
                    connection={null}
                    account={null}
                    summary={{
                        status: 'problem',
                        label: 'Bermasalah',
                        reason: 'unreachable',
                        reason_label: 'Layanan tidak dapat dihubungi',
                    }}
                    deliveryFailures={{ count: 0, last_failed_at: null }}
                    qr={null}
                    serviceError={null}
                    checkedAt="2026-11-13T10:00:00Z"
                    timeZone="Asia/Jakarta"
                    onReload={() => {}}
                    onPairingReset={() => {}}
                />
            ) : (
                <WhatsappDeliveryTable
                    deliveries={{
                        data: [],
                        meta: {
                            current_page: 1,
                            per_page: 10,
                            last_page: 1,
                            from: null,
                            to: null,
                            total: 0,
                        },
                        links: { prev: null, next: null },
                    }}
                    q={null}
                />
            ),
        );
        // Kelas default kit lama + override pada kedua pemakai; urutan kelas tidak memengaruhi CSS.
        const before = cn(
            'bg-card text-card-foreground flex flex-col gap-6 rounded-xl border py-6 shadow-sm',
            'gap-4 rounded-2xl p-4 shadow-none md:p-5',
        );
        const after = container.querySelector('[data-slot="card"]')?.className;

        expect(after?.split(/\s+/).sort()).toEqual(before.split(/\s+/).sort());
    });
});
