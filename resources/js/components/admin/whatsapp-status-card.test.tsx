import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { WhatsappStatusCard } from '@/components/admin/whatsapp-status-card';
import type { WhatsappStatusCardProps } from '@/components/admin/whatsapp-status-card';

// Harapan: kontrak 03-system-design §2.2 "Kontrak halaman status WhatsApp dan pairing ulang" (D-202: tombol "Pairing
// ulang" hanya bila connection !== null dan state connected/disconnected; QR hanya saat needs_pairing; serviceError =
// pesan server apa adanya), design/04 §5.2 (WhatsappConnectionState: connected success, disconnected danger,
// needs_pairing warning), design/04 §1 (pemicu aksi merusak = outline bertuliskan merah), design/04 §4 (alert),
// design/07 §3 (jam zona klinik), teks D-203 (a) (langkah pairing dari FAQ resmi WhatsApp, versi aman).
const QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA';
const onReload = vi.fn();
const onPairingReset = vi.fn();

afterEach(() => {
    cleanup();
    onReload.mockReset();
    onPairingReset.mockReset();
});

function byTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

function renderCard(props: Partial<WhatsappStatusCardProps>) {
    return render(
        <WhatsappStatusCard
            connection={null}
            qr={null}
            serviceError={null}
            checkedAt="2026-11-13T10:00:00.000000Z"
            timeZone="Asia/Jakarta"
            onReload={onReload}
            onPairingReset={onPairingReset}
            {...props}
        />,
    );
}

describe('WhatsappStatusCard (D-202, D-203)', () => {
    it('terhubung: judul, badge success "Terhubung", "Diperiksa pada" zona klinik, Muat ulang ghost, Pairing ulang outline merah', () => {
        renderCard({ connection: { state: 'connected', label: 'Terhubung' } });

        expect(
            screen.getByRole('heading', { level: 2, name: 'Status koneksi' }),
        ).not.toBeNull();
        const badge = byTest('whatsapp-connection-badge');
        expect(badge?.textContent).toBe('Terhubung');
        expect(badge?.className).toContain('bg-success-soft');
        expect(byTest('whatsapp-checked-at')?.textContent).toBe(
            'Diperiksa pada 13 Nov 2026, 17.00',
        );
        expect(
            screen.getByRole('button', { name: 'Muat ulang' }).className,
        ).not.toContain('border-input');
        const reset = screen.getByRole('button', { name: 'Pairing ulang' });
        expect(reset.className).toContain('border-input');
        expect(reset.className).toContain('text-danger-foreground');
        expect(screen.queryByRole('img')).toBeNull();
        expect(screen.queryByRole('alert')).toBeNull();
        expect(byTest('whatsapp-disconnected-alert')).toBeNull();
    });

    it('terputus: badge danger "Terputus", alert warning arahan, Pairing ulang tampil', () => {
        renderCard({
            connection: { state: 'disconnected', label: 'Terputus' },
        });

        expect(byTest('whatsapp-connection-badge')?.className).toContain(
            'bg-danger-soft',
        );
        expect(byTest('whatsapp-disconnected-alert')?.textContent).toBe(
            'WhatsApp klinik terputus. Layanan mencoba menyambung kembali secara otomatis. Bila tetap terputus, gunakan Pairing ulang.',
        );
        expect(
            screen.getByRole('button', { name: 'Pairing ulang' }),
        ).not.toBeNull();
    });

    it('perlu pairing + QR: badge warning, gambar QR beralt, empat langkah berurutan, catatan, tanpa Pairing ulang', () => {
        renderCard({
            connection: { state: 'needs_pairing', label: 'Perlu pairing' },
            qr: QR,
        });

        expect(byTest('whatsapp-connection-badge')?.className).toContain(
            'bg-warning-soft',
        );
        const image = screen.getByRole('img', {
            name: 'Kode QR untuk menautkan WhatsApp klinik',
        });
        expect(image.getAttribute('src')).toBe(QR);
        expect(
            screen.getByRole('heading', { level: 3, name: 'Pindai kode QR' }),
        ).not.toBeNull();
        const steps = Array.from(
            document.querySelectorAll(
                '[data-test="whatsapp-pairing-steps"] li',
            ),
        ).map((item) => item.textContent);
        expect(steps).toEqual([
            'Buka WhatsApp di ponsel klinik.',
            'Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut.',
            'Ketuk Tautkan perangkat.',
            'Arahkan ponsel ke kode QR ini untuk memindainya.',
        ]);
        expect(
            screen.getByText(
                'Kode QR berganti secara berkala. Bila gagal dipindai, muat ulang halaman ini.',
            ),
        ).not.toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Pairing ulang' }),
        ).toBeNull();
    });

    it('perlu pairing tanpa QR: teks "QR belum tersedia", tanpa gambar dan tanpa Pairing ulang', () => {
        renderCard({
            connection: { state: 'needs_pairing', label: 'Perlu pairing' },
        });

        expect(byTest('whatsapp-qr-waiting')?.textContent).toBe(
            'Kode QR belum tersedia. Tunggu beberapa detik, lalu muat ulang halaman.',
        );
        expect(screen.queryByRole('img')).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Pairing ulang' }),
        ).toBeNull();
    });

    it('layanan tak terjangkau: alert danger berjudul dengan pesan server apa adanya, tanpa badge dan Pairing ulang, Muat ulang tetap', () => {
        renderCard({
            serviceError: {
                code: 'connection_failed',
                message: 'Layanan WhatsApp tidak dapat dihubungi.',
            },
        });

        const alert = screen.getByRole('alert');
        expect(alert.textContent).toContain('Status tidak dapat diperiksa');
        expect(alert.textContent).toContain(
            'Layanan WhatsApp tidak dapat dihubungi.',
        );
        expect(byTest('whatsapp-connection-badge')).toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Pairing ulang' }),
        ).toBeNull();
        expect(
            screen.getByRole('button', { name: 'Muat ulang' }),
        ).not.toBeNull();
    });

    it('perlu pairing + QR gagal diambil: badge tetap tampil bersama alert galat, tanpa Pairing ulang', () => {
        renderCard({
            connection: { state: 'needs_pairing', label: 'Perlu pairing' },
            serviceError: {
                code: 'connection_failed',
                message: 'Layanan WhatsApp tidak dapat dihubungi.',
            },
        });

        expect(byTest('whatsapp-connection-badge')?.textContent).toBe(
            'Perlu pairing',
        );
        expect(screen.getByRole('alert').textContent).toContain(
            'Layanan WhatsApp tidak dapat dihubungi.',
        );
        expect(
            screen.queryByRole('button', { name: 'Pairing ulang' }),
        ).toBeNull();
    });

    it('tombol memanggil onReload dan onPairingReset', () => {
        renderCard({ connection: { state: 'connected', label: 'Terhubung' } });

        fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }));
        fireEvent.click(screen.getByRole('button', { name: 'Pairing ulang' }));

        expect(onReload).toHaveBeenCalledTimes(1);
        expect(onPairingReset).toHaveBeenCalledTimes(1);
    });
});
