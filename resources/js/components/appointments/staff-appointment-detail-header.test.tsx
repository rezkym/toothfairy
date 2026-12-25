import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { StaffAppointmentDetailHeader } from '@/components/appointments/staff-appointment-detail-header';
import { staffAppointment } from '@/test-support/appointments/staff-appointment-fixture';

// Harapan dari domains/04-booking/ui.md §2.4 `staff/appointments/show` (header objek: "Pendaftaran BK-…" + badge status + angka
// kanan "Nomor antrean" atau "—"), design/03-layout-navigation.md §5, design/04-components/02-cards-alerts-badges.md §8.1 (badge teks label server) dan keputusan USER 11 Nov 2026
// (b): <1024px nomor BK lengkap tampil di badan halaman tepat di bawah judul top bar; ≥1024px h1 "Pendaftaran BK-…".
afterEach(() => cleanup());

describe('StaffAppointmentDetailHeader (domains/04-booking/ui.md §2.4, keputusan USER (b))', () => {
    it('h1 "Pendaftaran {nomor BK}" hanya ≥1024px', () => {
        render(
            <StaffAppointmentDetailHeader appointment={staffAppointment()} />,
        );

        const heading = screen.getByRole('heading', { level: 1 });

        expect(heading.textContent).toBe('Pendaftaran BK-20261110-0001');
        expect(heading.className).toContain('hidden');
        expect(heading.className).toContain('lg:block');
        expect(heading.className).toContain('text-2xl');
        expect(heading.className).toContain('font-semibold');
    });

    it('nomor BK lengkap tampil sebagai paragraf (bukan heading) di bawah 1024px dan tidak dipotong', () => {
        render(
            <StaffAppointmentDetailHeader appointment={staffAppointment()} />,
        );

        const reference = screen.getByText('BK-20261110-0001', {
            selector: '[data-test="appointment-reference"]',
        });

        expect(reference.tagName).toBe('P');
        expect(reference.className).toContain('lg:hidden');
        expect(reference.className).toContain('break-all');
        expect(reference.className).not.toContain('truncate');
    });

    it('badge memakai status_label dari server', () => {
        render(
            <StaffAppointmentDetailHeader
                appointment={staffAppointment({
                    status: 'pending_approval',
                    status_label: 'Menunggu Persetujuan',
                    queue_number: null,
                })}
            />,
        );

        const badge = document.querySelector('[data-slot="badge"]');

        expect(badge?.textContent).toBe('Menunggu Persetujuan');
    });

    it('angka kanan "Nomor antrean": nomor bila ada, "—" saat belum ada', () => {
        const { unmount } = render(
            <StaffAppointmentDetailHeader appointment={staffAppointment()} />,
        );

        expect(screen.getByText('Nomor antrean')).not.toBeNull();
        expect(
            document.querySelector('[data-test="queue-number-value"]')
                ?.textContent,
        ).toBe('7');
        unmount();

        render(
            <StaffAppointmentDetailHeader
                appointment={staffAppointment({ queue_number: null })}
            />,
        );

        const value = document.querySelector(
            '[data-test="queue-number-value"]',
        );

        expect(value?.textContent).toBe('—');
        expect(value?.className).toContain('text-2xl');
        expect(value?.className).toContain('font-bold');
        expect(value?.className).toContain('tabular-nums');
    });
});
