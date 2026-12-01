import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { makePendingAppointment } from '@/components/assistant-calendar/calendar-fixtures';
import { PendingAppointmentCard } from '@/components/assistant-calendar/pending-appointment-card';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));

afterEach(() => cleanup());

// Harapan: design/04 §14.5a (aksi cepat 28px desktop, D-315; label "Pindah jadwal" D-323) dan temuan V5 B9 (tombol 40px
// karena `md:size-10` varian icon) serta B11 (nama harus mendapat prioritas lebar; label/badge menyusut lebih dulu).
function renderCard(isRescheduleRequest = true) {
    render(
        <PendingAppointmentCard
            pending={makePendingAppointment({
                patient_name: 'Uji Fiktif Bakiadi Dongoran',
                is_reschedule_request: isRescheduleRequest,
            })}
            range="09.00–12.00 WIB"
            isOpen={false}
            tabIndex={0}
            variant="full"
            phone={false}
            onOpen={vi.fn()}
            onReject={vi.fn()}
            onChanged={vi.fn()}
        />,
    );
}

describe('PendingAppointmentCard — ukuran aksi cepat (V5 B9)', () => {
    it('Setujui/Tolak 28px juga di ≥768px (mengalahkan md:size-10 varian icon)', () => {
        renderCard();

        for (const name of [
            'Setujui Uji Fiktif Bakiadi Dongoran',
            'Tolak Uji Fiktif Bakiadi Dongoran',
        ]) {
            const button = screen.getByRole('button', { name });

            expect(button.className).toContain('size-7');
            expect(button.className).toContain('md:size-7');
            expect(button.className).not.toContain('md:size-10');
        }
    });
});

describe('PendingAppointmentCard — prioritas lebar nama (V5 B11)', () => {
    it('nama berbasis lebar isi dan menyusut paling akhir; label "Pindah jadwal" dan badge menyusut lebih dulu', () => {
        renderCard();

        const name = document.querySelector('[data-test="card-name"]');
        const label = document.querySelector(
            '[data-test="pending-reschedule"]',
        );
        const badge = screen.getByText('Belum disetujui');

        expect(name?.className).toContain('flex-auto');
        expect(name?.className).toContain('truncate');
        expect(name?.className).not.toContain('flex-1');
        expect(label?.className).toContain('min-w-0');
        expect(label?.className).toContain('shrink-4');
        expect(label?.querySelector('span')?.className).toContain('truncate');
        expect(badge.className).toContain('shrink-4');
        expect(badge.className).toContain('min-w-0');
        expect(badge.className).not.toContain('shrink-0');
        // Teks badge yang menyusut terpotong dari kanan, bukan di tengah (cek ulang 390px).
        expect(badge.className).toContain('justify-start');
        expect(badge.className).not.toContain('justify-center');
    });
});
