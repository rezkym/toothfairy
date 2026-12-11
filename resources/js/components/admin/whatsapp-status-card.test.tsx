import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { WhatsappStatusCard } from '@/components/admin/whatsapp-status-card';
import type { WhatsappStatusCardProps } from '@/components/admin/whatsapp-status-card';

// Harapan: kontrak domains/11-admin-settings/backend.md §1 dan §5 (status WhatsApp dan pairing ulang) (D-202: tombol "Pairing
// ulang" hanya bila connection !== null dan state connected/disconnected; QR hanya saat needs_pairing; serviceError =
// pesan server apa adanya), design/04-components/02-cards-alerts-badges.md §8.2 (WhatsappConnectionState: connected success, disconnected danger,
// needs_pairing warning), design/04-components/01-buttons-forms.md §1 (pemicu aksi merusak = outline bertuliskan merah), design/04-components/02-cards-alerts-badges.md §3 (alert),
// design/05-ux-writing.md §15.1 (jam zona klinik), teks D-203 (a) (langkah pairing dari FAQ resmi WhatsApp, versi aman).
const QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAA';
const PROBLEM_UNREACHABLE = {
    status: 'problem',
    label: 'Bermasalah',
    reason: 'unreachable',
    reason_label: 'Layanan tidak dapat dihubungi',
} as const;
const HEALTHY = {
    status: 'healthy',
    label: 'Sehat',
    reason: null,
    reason_label: null,
} as const;
const NO_FAILURES = { count: 0, last_failed_at: null };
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
            account={null}
            summary={PROBLEM_UNREACHABLE}
            deliveryFailures={NO_FAILURES}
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
        expect(badge?.getAttribute('data-tone')).toBe('success');
        expect(byTest('whatsapp-checked-at')?.textContent).toBe(
            'Diperiksa pada 13 Nov 2026, 17.00',
        );
        expect(
            screen
                .getByRole('button', { name: 'Muat ulang' })
                .getAttribute('data-variant'),
        ).not.toBe('outline');
        const reset = screen.getByRole('button', { name: 'Pairing ulang' });
        expect(reset.getAttribute('data-variant')).toBe('outline');
        // Warna merah tulisan dibuktikan Browser sebagai warna terhitung dari token --danger-foreground: WhatsappConnectionFlowTest "OPS-04, D-202, … dialog Paksa pairing ulang" [D-404].
        expect(screen.queryByRole('img')).toBeNull();
        expect(screen.queryByRole('alert')).toBeNull();
        expect(byTest('whatsapp-disconnected-alert')).toBeNull();
    });

    it('terputus: badge danger "Terputus", alert warning arahan, Pairing ulang tampil', () => {
        renderCard({
            connection: { state: 'disconnected', label: 'Terputus' },
        });

        expect(
            byTest('whatsapp-connection-badge')?.getAttribute('data-tone'),
        ).toBe('danger');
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

        expect(
            byTest('whatsapp-connection-badge')?.getAttribute('data-tone'),
        ).toBe('warning');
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

// MT-T11.2-03 (OPS-02, D-241 butir 2–3, OQ-29): ringkasan Sehat/Bermasalah, akun pengirim, keterangan gagal 24 jam.
describe('WhatsappStatusCard ringkasan dan akun pengirim (D-241)', () => {
    const connected = { state: 'connected', label: 'Terhubung' } as const;

    it('Sehat: status besar berupa teks "Sehat" tanpa alasan; badge koneksi lama tetap', () => {
        renderCard({ connection: connected, summary: HEALTHY });

        expect(byTest('whatsapp-summary')?.textContent).toContain('Sehat');
        expect(byTest('whatsapp-summary')?.className).toContain('text-2xl');
        expect(byTest('whatsapp-summary-reason')).toBeNull();
        expect(byTest('whatsapp-connection-badge')?.textContent).toBe(
            'Terhubung',
        );
    });

    it.each([
        ['disconnected', 'Terputus'],
        ['needs_pairing', 'Perlu pairing'],
        ['unreachable', 'Layanan tidak dapat dihubungi'],
    ] as const)(
        'Bermasalah: teks "Bermasalah" dan alasan "%s"',
        (reason, label) => {
            renderCard({
                summary: {
                    status: 'problem',
                    label: 'Bermasalah',
                    reason,
                    reason_label: label,
                },
            });

            expect(byTest('whatsapp-summary')?.textContent).toContain(
                'Bermasalah',
            );
            expect(byTest('whatsapp-summary-reason')?.textContent).toBe(
                `Alasan: ${label}`,
            );
        },
    );

    // D-282, design/05-ux-writing.md §15.3: nomor pengirim tampil terkelompok (lama: '6281234567890' apa adanya).
    it('akun ada: "Nomor pengirim" terformat 0812 3456 7890 dan "Nama akun"', () => {
        renderCard({
            connection: connected,
            summary: HEALTHY,
            account: { phone: '6281234567890', name: 'Klinik Edrizal' },
        });

        expect(byTest('whatsapp-account')?.textContent).toContain(
            'Nomor pengirim',
        );
        expect(byTest('whatsapp-account-phone')?.textContent).toBe(
            '0812 3456 7890',
        );
        expect(byTest('whatsapp-account')?.textContent).toContain('Nama akun');
        expect(byTest('whatsapp-account-name')?.textContent).toBe(
            'Klinik Edrizal',
        );
    });

    it('nomor atau nama null → "tidak diketahui", status tetap Sehat', () => {
        renderCard({
            connection: connected,
            summary: HEALTHY,
            account: { phone: null, name: null },
        });

        expect(byTest('whatsapp-account-phone')?.textContent).toBe(
            'tidak diketahui',
        );
        expect(byTest('whatsapp-account-name')?.textContent).toBe(
            'tidak diketahui',
        );
        expect(byTest('whatsapp-summary')?.textContent).toContain('Sehat');
    });

    it('account null (tidak terhubung): blok akun tidak ditampilkan', () => {
        renderCard({ account: null });

        expect(byTest('whatsapp-account')).toBeNull();
    });

    it('tanpa kegagalan: "Tidak ada pengiriman OTP gagal dalam 24 jam terakhir."', () => {
        renderCard({ connection: connected, summary: HEALTHY });

        expect(byTest('whatsapp-delivery-failures')?.textContent).toBe(
            'Tidak ada pengiriman OTP gagal dalam 24 jam terakhir.',
        );
    });

    it('beberapa kegagalan: jumlah + waktu terakhir di zona klinik', () => {
        renderCard({
            connection: connected,
            summary: HEALTHY,
            deliveryFailures: {
                count: 3,
                last_failed_at: '2026-11-13T09:15:00.000000Z',
            },
        });

        expect(byTest('whatsapp-delivery-failures')?.textContent).toBe(
            '3 pengiriman OTP gagal dalam 24 jam terakhir · terakhir 13 Nov 2026, 16.15',
        );
        // Kegagalan hanya keterangan: status tetap Sehat (keputusan orchestrator MT-T11.2-02).
        expect(byTest('whatsapp-summary')?.textContent).toContain('Sehat');
    });
});
