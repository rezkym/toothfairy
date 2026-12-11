import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { AppointmentNotices } from '@/components/appointments/appointment-notices';
import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';

// Harapan dari domains/04-booking/ui.md §2.3 ("alasan penolakan/pembatalan bila ada (alert)"), design/04-components/02-cards-alerts-badges.md §3 (varian alert, danger
// role="alert", lainnya role="status"; judul + kalimat), domains/04-booking/backend.md §5 D-138 (has_pending_reschedule: teks
// UI ditentukan bagian B) dan jawaban orchestrator D-139 butir 3 (teks persis).
afterEach(() => cleanup());

function appointment(
    overrides: Partial<PatientAppointmentDetail> = {},
): PatientAppointmentDetail {
    return {
        id: 7,
        reference_number: 'BK-20261110-0001',
        patient_name: 'Dodi Pemilik',
        doctor_name: 'drg. Rina Wijaya',
        branch_name: 'Cabang Utama',
        branch_timezone: 'Asia/Jakarta',
        starts_at: '2026-11-10T01:00:00.000000Z',
        ends_at: '2026-11-10T05:00:00.000000Z',
        status: 'registered',
        status_label: 'Terdaftar',
        queue_number: 7,
        rejection_reason: null,
        cancellation_reason: null,
        can_cancel: false,
        can_reschedule: false,
        cancellation_cutoff_passed: false,
        has_pending_reschedule: false,
        ...overrides,
    };
}

describe('AppointmentNotices (domains/04-booking/ui.md §2.3, design/04-components/02-cards-alerts-badges.md §3, D-139)', () => {
    it('tanpa alasan dan tanpa permintaan ubah jadwal → tidak ada alert sama sekali', () => {
        render(<AppointmentNotices appointment={appointment()} />);

        expect(document.querySelectorAll('[data-slot="alert"]')).toHaveLength(
            0,
        );
    });

    it('alasan penolakan → alert danger (role alert) "Pendaftaran ditolak" + alasan', () => {
        render(
            <AppointmentNotices
                appointment={appointment({
                    status: 'rejected',
                    status_label: 'Ditolak',
                    queue_number: null,
                    rejection_reason: 'Jadwal dokter berubah.',
                })}
            />,
        );

        const alert = screen.getByRole('alert');

        expect(alert.dataset.test).toBe('appointment-notice-rejected');
        expect(alert.getAttribute('data-variant')).toBe('danger');
        expect(
            alert.querySelector('[data-slot="alert-title"]')?.textContent,
        ).toBe('Pendaftaran ditolak');
        expect(alert.textContent).toContain('Jadwal dokter berubah.');
    });

    it('alasan pembatalan → alert info (role status) "Pendaftaran dibatalkan" + alasan', () => {
        render(
            <AppointmentNotices
                appointment={appointment({
                    status: 'cancelled',
                    status_label: 'Dibatalkan',
                    cancellation_reason: 'Sesi dibatalkan klinik.',
                })}
            />,
        );

        const alert = screen.getByRole('status');

        expect(alert.dataset.test).toBe('appointment-notice-cancelled');
        expect(alert.getAttribute('data-variant')).toBe('info');
        expect(
            alert.querySelector('[data-slot="alert-title"]')?.textContent,
        ).toBe('Pendaftaran dibatalkan');
        expect(alert.textContent).toContain('Sesi dibatalkan klinik.');
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('has_pending_reschedule → alert info dengan teks persis D-139 butir 3', () => {
        render(
            <AppointmentNotices
                appointment={appointment({ has_pending_reschedule: true })}
            />,
        );

        const alert = screen.getByRole('status');

        expect(alert.dataset.test).toBe(
            'appointment-notice-pending-reschedule',
        );
        expect(alert.getAttribute('data-variant')).toBe('info');
        expect(
            alert.querySelector('[data-slot="alert-title"]')?.textContent,
        ).toBe('Permintaan ubah jadwal menunggu persetujuan');
        expect(alert.textContent).toContain(
            'Petugas akan menyetujui atau menolak permintaan Anda. Jadwal saat ini tetap berlaku sampai ada keputusan.',
        );
    });

    it('alasan tanpa isi (null) tidak menghasilkan alert walau status ditolak/dibatalkan', () => {
        render(
            <AppointmentNotices
                appointment={appointment({
                    status: 'cancelled',
                    status_label: 'Dibatalkan',
                })}
            />,
        );

        expect(document.querySelectorAll('[data-slot="alert"]')).toHaveLength(
            0,
        );
    });
});
