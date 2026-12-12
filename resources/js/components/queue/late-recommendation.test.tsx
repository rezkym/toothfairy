import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { LateRecommendation } from '@/components/queue/late-recommendation';

// Harapan dari domains/05-queue/ui.md §3 "Rekomendasi Tidak Hadir" (alert `warning` kecil + tombol `outline` "Tandai Tidak Hadir"),
// design/04-components/02-cards-alerts-badges.md §3 (alert non-danger `role="status"`), domains/05-queue/spec.md §3 QUEUE-12 (dulu Q44) dan keputusan D-151 (teks tanpa angka menit;
// tombol hanya bila handler `onMarkNoShow` dipasang — dialog konfirmasi = MT-T5.3-03).
afterEach(() => cleanup());

describe('LateRecommendation (domains/05-queue/ui.md §3, D-151)', () => {
    it('alert warning role="status" dengan teks rekomendasi tanpa angka menit', () => {
        render(<LateRecommendation appointmentId={7} patientName="Siti" />);

        const alert = document.querySelector(
            '[data-test="late-recommendation-7"]',
        );

        expect(alert?.getAttribute('role')).toBe('status');
        expect(alert?.getAttribute('data-variant')).toBe('warning');
        expect(alert?.textContent).toContain(
            'Belum check-in setelah batas toleransi. Tandai tidak hadir?',
        );
        expect(alert?.textContent).not.toMatch(/\d+ menit/);
    });

    it('tanpa onMarkNoShow tidak ada tombol', () => {
        render(<LateRecommendation appointmentId={7} patientName="Siti" />);

        expect(screen.queryByRole('button')).toBeNull();
    });

    it('dengan onMarkNoShow: tombol outline "Tandai Tidak Hadir" bernama pasien, klik memanggil handler', () => {
        const onMarkNoShow = vi.fn();

        render(
            <LateRecommendation
                appointmentId={7}
                patientName="Siti"
                onMarkNoShow={onMarkNoShow}
            />,
        );

        const button = screen.getByRole('button', {
            name: 'Tandai Tidak Hadir Siti',
        });

        expect(button.textContent).toBe('Tandai Tidak Hadir');
        expect(button.getAttribute('data-variant')).toBe('outline');
        expect(document.querySelector('[data-test="mark-no-show-7"]')).toBe(
            button,
        );

        fireEvent.click(button);

        expect(onMarkNoShow).toHaveBeenCalledTimes(1);
    });
});
