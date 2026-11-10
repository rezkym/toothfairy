import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { BookingChecklist } from '@/components/booking/booking-checklist';

// Harapan dari design/05 §3.4 butir 4 (varian pasien, baris 32px berikon 16px), PRD BR-04 (batas pembatalan dari
// prop `bookingRules`, kontrak D-117) dan design/07 (teks persis).
afterEach(() => {
    cleanup();
});

function rows(): HTMLElement[] {
    return screen.getAllByRole('listitem');
}

describe('BookingChecklist (design/05 §3.4, varian pasien)', () => {
    it('judul "Sebelum mendaftar" menamai daftar tiga baris berurutan', () => {
        render(
            <BookingChecklist patientName="Siti Aminah" cutoffMinutes={60} />,
        );

        const list = screen.getByRole('list', { name: 'Sebelum mendaftar' });

        expect(list).not.toBeNull();
        expect(rows().map((row) => row.textContent)).toEqual([
            'Pasien: Siti Aminah',
            'Pendaftaran perlu disetujui petugas. Nomor antrean diberikan setelah disetujui',
            'Pembatalan paling lambat 60 menit sebelum sesi dimulai',
        ]);
    });

    it('batas pembatalan memakai nilai prop, bukan angka tetap', () => {
        render(
            <BookingChecklist patientName="Siti Aminah" cutoffMinutes={75} />,
        );

        expect(rows()[2].textContent).toBe(
            'Pembatalan paling lambat 75 menit sebelum sesi dimulai',
        );
    });

    it('baris pasien berikon --success-solid bila pasien dipilih; baris aturan berikon info', () => {
        render(
            <BookingChecklist patientName="Siti Aminah" cutoffMinutes={60} />,
        );

        const [patient, approval, cutoff] = rows();

        expect(patient.querySelector('svg')?.getAttribute('class')).toContain(
            'text-success-solid',
        );

        for (const row of [approval, cutoff]) {
            expect(row.querySelector('svg')?.getAttribute('class')).toContain(
                'lucide-info',
            );
        }
    });

    it('tanpa pasien: baris pasien "Pasien: —" tanpa ikon sukses', () => {
        render(<BookingChecklist patientName={null} cutoffMinutes={60} />);

        const patient = rows()[0];

        expect(patient.textContent).toBe('Pasien: —');
        expect(
            patient.querySelector('svg')?.getAttribute('class'),
        ).not.toContain('text-success-solid');
    });

    it('baris 32px dengan ikon 16px yang disembunyikan dari pembaca layar', () => {
        render(
            <BookingChecklist patientName="Siti Aminah" cutoffMinutes={60} />,
        );

        for (const row of rows()) {
            expect(row.className).toContain('min-h-8');

            const icon = row.querySelector('svg');

            expect(icon?.getAttribute('class')).toContain('size-4');
            expect(icon?.getAttribute('aria-hidden')).toBe('true');
        }
    });
});
