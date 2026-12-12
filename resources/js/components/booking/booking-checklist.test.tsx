import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { BookingChecklist } from '@/components/booking/booking-checklist';

// Harapan dari domains/04-booking/ui.md §3.1 (booking-checklist) (varian pasien, baris 32px berikon 16px), PRD BR-04 (batas pembatalan dari
// prop `bookingRules`, kontrak D-117) dan domains/04-booking/ui.md §4.1 (teks persis).
afterEach(() => {
    cleanup();
});

function rows(): HTMLElement[] {
    return screen.getAllByRole('listitem');
}

describe('BookingChecklist (domains/04-booking/ui.md §3.1, varian pasien)', () => {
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

// Varian petugas (domains/04-booking/ui.md §3.1 (booking-checklist), domains/04-booking/spec.md §4.8, D-129 butir 1A): baris "perlu disetujui" hanya varian pasien;
// checkbox wajib "Identitas pasien sudah dicek".
describe('BookingChecklist (domains/04-booking/ui.md §3.1, varian petugas, D-129)', () => {
    it('baris pasien, aturan batal, lalu checkbox wajib; tanpa baris persetujuan', () => {
        render(
            <BookingChecklist
                variant="staff"
                patientName="Siti Aminah"
                cutoffMinutes={60}
                identityChecked={false}
                onIdentityCheckedChange={() => {}}
            />,
        );

        expect(rows().map((row) => row.textContent)).toEqual([
            'Pasien: Siti Aminah',
            'Pembatalan paling lambat 60 menit sebelum sesi dimulai',
            'Identitas pasien sudah dicek',
        ]);

        const checkbox = screen.getByRole('checkbox', {
            name: 'Identitas pasien sudah dicek',
        });

        expect(checkbox.getAttribute('aria-checked')).toBe('false');
        expect(checkbox.getAttribute('aria-required')).toBe('true');
        expect(rows()[2].className).toContain('min-h-8');
    });

    it('D-252: teks checkbox memakai Label kit yang terhubung ke checkbox', () => {
        render(
            <BookingChecklist
                variant="staff"
                patientName={null}
                cutoffMinutes={60}
                identityChecked={false}
                onIdentityCheckedChange={() => {}}
            />,
        );

        const checkbox = screen.getByRole('checkbox', {
            name: 'Identitas pasien sudah dicek',
        });
        const label = document.querySelector(`label[for="${checkbox.id}"]`);

        expect(label?.getAttribute('data-slot')).toBe('label');
    });

    it('mencentang memanggil onIdentityCheckedChange(true); nilai mengikuti prop', () => {
        const onChange = vi.fn();
        const { rerender } = render(
            <BookingChecklist
                variant="staff"
                patientName={null}
                cutoffMinutes={60}
                identityChecked={false}
                onIdentityCheckedChange={onChange}
            />,
        );

        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Identitas pasien sudah dicek',
            }),
        );
        expect(onChange).toHaveBeenCalledWith(true);

        rerender(
            <BookingChecklist
                variant="staff"
                patientName={null}
                cutoffMinutes={60}
                identityChecked
                onIdentityCheckedChange={onChange}
            />,
        );
        expect(
            screen
                .getByRole('checkbox', { name: 'Identitas pasien sudah dicek' })
                .getAttribute('aria-checked'),
        ).toBe('true');
    });
});
