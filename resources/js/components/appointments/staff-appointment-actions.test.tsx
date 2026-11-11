import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createRef } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { StaffAppointmentActions } from '@/components/appointments/staff-appointment-actions';
import { staffAppointment } from '@/components/appointments/staff-appointment-fixture';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

// Harapan dari design/06 §4 baris `staff/appointments/show` (aksi sekunder "Batalkan pendaftaran" = outline merah →
// dialog alasan wajib; hanya untuk status yang boleh dibatalkan petugas), design/04 §1 (`destructive` hanya di dalam
// dialog; pemicu di halaman = outline bertuliskan merah), 03-system-design §2.2 D-141 (`can_cancel`) dan D-142 butir 1
// (blok setelah kartu info, penuh lebar <768px, tidak sticky).
afterEach(() => cleanup());

function renderActions(overrides = {}) {
    return render(
        <StaffAppointmentActions
            appointment={staffAppointment(overrides)}
            contentRef={createRef<HTMLDivElement>()}
        />,
    );
}

describe('StaffAppointmentActions (D-141, D-142 butir 1)', () => {
    it('can_cancel → tombol "Batalkan pendaftaran" outline bertuliskan merah, bukan destructive', () => {
        renderActions();

        const button = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });

        expect(button.className).toContain('border-input');
        expect(button.className).toContain('text-danger-foreground');
        expect(button.className).not.toContain('bg-destructive');
        expect(button.getAttribute('data-test')).toBe(
            'cancel-appointment-button',
        );
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('blok aksi penuh lebar di ponsel dan tidak menempel (tanpa sticky)', () => {
        renderActions();

        const block = document.querySelector(
            '[data-test="appointment-actions"]',
        ) as HTMLElement;
        const button = screen.getByRole('button', {
            name: 'Batalkan pendaftaran',
        });

        expect(block.className).not.toContain('sticky');
        expect(button.className).toContain('w-full');
        expect(button.className).toContain('md:w-auto');
    });

    it('klik tombol membuka dialog yang menyebut nama pasien dan memuat field alasan', () => {
        renderActions();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        );

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Batalkan pendaftaran Dodi Pemilik?'),
        ).not.toBeNull();
        expect(screen.getByLabelText('Alasan pembatalan')).not.toBeNull();
    });

    it.each(['completed', 'rejected', 'cancelled', 'no_show', 'in_service'])(
        'status %s (can_cancel false) → tidak merender apa pun',
        (status) => {
            const { container } = renderActions({ status, can_cancel: false });

            expect(container.innerHTML).toBe('');
        },
    );
});
