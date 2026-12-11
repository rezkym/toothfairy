import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { RescheduleNotice } from '@/components/booking/reschedule-notice';

// Harapan dari domains/04-booking/ui.md §3.1 (alert info pasien: kalimat persis + penanda "Aturan sementara" [DL-45, OQ-05 TERBUKA]),
// design/04-components/02-cards-alerts-badges.md §3 (alert info, role status), design/05-ux-writing.md §15.1 (tanggal lengkap + jam + zona), domains/04-booking/backend.md §5 D-131
// (`reschedule_deadline_at`), teks D-143 butir 5 (menit dari `bookingRules`, bukan angka tertulis).
afterEach(() => cleanup());

const DEADLINE = '2026-11-10T00:00:00.000000Z';

describe('RescheduleNotice (domains/04-booking/ui.md §3.1, DL-45, D-143 butir 5)', () => {
    it('alert info: judul kalimat domains/04-booking/ui.md §3.1 persis + "Aturan sementara" dengan menit dan batas waktu zona cabang', () => {
        render(
            <RescheduleNotice
                deadlineAt={DEADLINE}
                timezone="Asia/Jakarta"
                cutoffMinutes={60}
            />,
        );

        const alert = screen.getByRole('status');

        expect(alert.getAttribute('data-test')).toBe('reschedule-notice');
        expect(alert.getAttribute('data-variant')).toBe('info');
        expect(
            alert.querySelector('[data-slot="alert-title"]')?.textContent,
        ).toBe(
            'Jadwal lama tetap berlaku sampai jadwal baru disetujui petugas. Bila ditolak, jadwal lama tidak berubah.',
        );
        expect(
            alert.querySelector('[data-slot="alert-description"]')?.textContent,
        ).toBe(
            'Aturan sementara: ubah jadwal paling lambat 60 menit sebelum sesi lama dimulai, yaitu Selasa, 10 November 2026 · 07.00 WIB.',
        );
    });

    it('menit dan zona diambil dari props', () => {
        render(
            <RescheduleNotice
                deadlineAt={DEADLINE}
                timezone="Asia/Makassar"
                cutoffMinutes={90}
            />,
        );

        expect(screen.getByRole('status').textContent).toContain(
            'Aturan sementara: ubah jadwal paling lambat 90 menit sebelum sesi lama dimulai, yaitu Selasa, 10 November 2026 · 08.00 WITA.',
        );
    });
});
