import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { WhatsappDeliveryTable } from '@/components/admin/whatsapp-delivery-table';
import type { WhatsappDelivery } from '@/components/admin/whatsapp-delivery-table';

// Harapan: kontrak 03-system-design §2.2 (D-202: `deliveries` maks 10, nomor tersamar, label D-20 dari server, kode galat
// atau null, bisa kosong), design/04 §5.2 (WhatsappDeliveryState: queued neutral, attempted info, accepted_by_client
// success, failed danger, connection_disconnected danger), design/04 §7.1 (nilai kosong "—", angka tabular rata kanan),
// design/04 §10 (kosong: judul tetap + satu kalimat), design/07 §3, teks D-203 (a).
afterEach(cleanup);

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
                deliveries={[
                    ROW,
                    {
                        ...ROW,
                        id: 8,
                        attempt_number: 3,
                        delivery_state: 'connection_disconnected',
                        delivery_state_label: 'WhatsApp terputus',
                        error_code: 'needs_pairing',
                    },
                ]}
                timeZone="Asia/Jakarta"
            />,
        );

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pengiriman terakhir',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText('10 pengiriman kode OTP terbaru.'),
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

        render(
            <WhatsappDeliveryTable deliveries={rows} timeZone="Asia/Jakarta" />,
        );

        rows.forEach((row) => {
            expect(byTest(`delivery-${row.id}-state`)?.className).toContain(
                tones[row.delivery_state],
            );
        });
    });

    it('kosong: judul tetap, satu kalimat, tanpa tabel', () => {
        render(
            <WhatsappDeliveryTable deliveries={[]} timeZone="Asia/Jakarta" />,
        );

        expect(
            screen.getByRole('heading', {
                level: 2,
                name: 'Pengiriman terakhir',
            }),
        ).not.toBeNull();
        expect(byTest('whatsapp-deliveries-empty')?.textContent).toBe(
            'Belum ada pengiriman kode OTP.',
        );
        expect(screen.queryByRole('table')).toBeNull();
    });
});
