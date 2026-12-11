import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { StaffAppointmentNotices } from '@/components/appointments/staff-appointment-notices';
import { staffAppointment } from '@/components/appointments/staff-appointment-fixture';

// Harapan dari domains/04-booking/ui.md §2.4 (alasan penolakan/pembatalan bila ada = alert), design/04-components/02-cards-alerts-badges.md §3 (alert inline), domains/04-booking/backend.md
// §2.2 D-141 (alasan dari `rejection_reason`/`cancellation_reason`; `has_pending_reschedule` memberi tahu ubah jadwal
// ditahan) dan teks D-142 butir 4.
afterEach(() => cleanup());

describe('StaffAppointmentNotices (D-141, D-142 butir 4)', () => {
    it('tanpa alasan dan tanpa permintaan ubah jadwal → tidak merender apa pun', () => {
        const { container } = render(
            <StaffAppointmentNotices appointment={staffAppointment()} />,
        );

        expect(container.firstChild).toBeNull();
    });

    it('alasan penolakan → alert danger "Pendaftaran ditolak" memuat alasan', () => {
        render(
            <StaffAppointmentNotices
                appointment={staffAppointment({
                    status: 'rejected',
                    rejection_reason: 'Dokter berhalangan.',
                })}
            />,
        );

        const alert = document.querySelector(
            '[data-test="appointment-notice-rejected"]',
        ) as HTMLElement;

        expect(alert.getAttribute('role')).toBe('alert');
        expect(alert.textContent).toContain('Pendaftaran ditolak');
        expect(alert.textContent).toContain('Dokter berhalangan.');
    });

    it('alasan pembatalan → alert info "Pendaftaran dibatalkan" memuat alasan', () => {
        render(
            <StaffAppointmentNotices
                appointment={staffAppointment({
                    status: 'cancelled',
                    cancellation_reason: 'Klinik tutup.',
                })}
            />,
        );

        const alert = document.querySelector(
            '[data-test="appointment-notice-cancelled"]',
        ) as HTMLElement;

        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.textContent).toContain('Pendaftaran dibatalkan');
        expect(alert.textContent).toContain('Klinik tutup.');
    });

    it('has_pending_reschedule → alert info untuk petugas dengan teks persis', () => {
        render(
            <StaffAppointmentNotices
                appointment={staffAppointment({ has_pending_reschedule: true })}
            />,
        );

        const alert = document.querySelector(
            '[data-test="appointment-notice-pending-reschedule"]',
        ) as HTMLElement;

        expect(alert.getAttribute('role')).toBe('status');
        expect(alert.textContent).toContain(
            'Ada permintaan ubah jadwal yang menunggu persetujuan',
        );
        expect(alert.textContent).toContain(
            'Ubah jadwal ditahan sampai permintaan itu disetujui atau ditolak.',
        );
    });
});
