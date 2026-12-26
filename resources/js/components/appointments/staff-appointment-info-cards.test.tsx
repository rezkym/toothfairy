import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { StaffAppointmentInfoCards } from '@/components/appointments/staff-appointment-info-cards';
import { staffAppointment } from '@/test-support/appointments/staff-appointment-fixture';

// Harapan dari domains/04-booking/ui.md §2.4 (kartu info: pasien + No. RM, dokter, cabang, sesi, sumber), design/04-components/02-cards-alerts-badges.md §4 (kartu info:
// kotak ikon netral 40px + judul 16px/600 + deskripsi 14px; grid 2 kolom / 1 kolom ponsel), design/05-ux-writing.md §15.1 (jadwal di
// zona cabang) dan keputusan USER 11 Nov 2026 (a): nilai berwarna teks utama (--foreground) 14px; D-142 butir 2
// (lima kartu, kartu ke-5 melebar dua kolom ≥768px).
afterEach(() => cleanup());

function value(key: string): HTMLElement {
    return document.querySelector(
        `[data-test="appointment-info-value-${key}"]`,
    ) as HTMLElement;
}

describe('StaffAppointmentInfoCards (D-142 butir 2, keputusan USER (a))', () => {
    it('lima kartu berurutan: Pasien, Dokter, Cabang, Sesi, Sumber', () => {
        render(<StaffAppointmentInfoCards appointment={staffAppointment()} />);

        const cards = [
            ...document.querySelectorAll('li[data-test^="appointment-info-"]'),
        ];

        expect(cards.map((card) => card.getAttribute('data-test'))).toEqual([
            'appointment-info-patient',
            'appointment-info-doctor',
            'appointment-info-branch',
            'appointment-info-session',
            'appointment-info-source',
        ]);
        expect(
            cards.map((card) => card.querySelector('h3')?.textContent),
        ).toEqual(['Pasien', 'Dokter', 'Cabang', 'Sesi', 'Sumber']);
    });

    it('isi kartu: nama + No. RM, dokter, cabang, tanggal + jam zona cabang, source_label', () => {
        render(<StaffAppointmentInfoCards appointment={staffAppointment()} />);

        expect(value('patient').textContent).toContain('Dodi Pemilik');
        expect(value('patient').textContent).toContain('No. RM RM-2026-00012');
        expect(value('doctor').textContent).toBe('drg. Rina Wijaya');
        expect(value('branch').textContent).toBe('Cabang Utama');
        expect(value('session').textContent).toContain(
            'Selasa, 10 November 2026',
        );
        expect(value('session').textContent).toContain('08.00–12.00 WIB');
        expect(value('source').textContent).toBe('Offline');
    });

    it('nilai kartu 14px berwarna teks utama, bukan abu', () => {
        render(<StaffAppointmentInfoCards appointment={staffAppointment()} />);

        for (const key of [
            'patient',
            'doctor',
            'branch',
            'session',
            'source',
        ]) {
            expect(value(key).className).toContain('text-sm');
            expect(value(key).className).toContain('text-foreground');
            expect(value(key).className).not.toContain('text-muted-foreground');
        }
    });

    it('grid 1 kolom ponsel / 2 kolom ≥768px; kartu ke-5 melebar dua kolom ≥768px', () => {
        render(<StaffAppointmentInfoCards appointment={staffAppointment()} />);

        const list = document.querySelector('ul') as HTMLElement;
        const source = document.querySelector(
            '[data-test="appointment-info-source"]',
        ) as HTMLElement;

        expect(list.className).toContain('md:grid-cols-2');
        expect(source.className).toContain('md:col-span-2');
        expect(
            document
                .querySelector('[data-test="appointment-info-doctor"]')
                ?.className.includes('md:col-span-2'),
        ).toBe(false);
    });
});

describe('StaffAppointmentInfoCards tautan pasien (OQ-25, D-241 butir 2)', () => {
    it('patient_url ada → nama pasien menjadi tautan bernama "Buka halaman pasien {nama}"', () => {
        render(
            <StaffAppointmentInfoCards
                appointment={staffAppointment({
                    patient_url: '/staff/patients/12',
                })}
            />,
        );

        const link = screen.getByRole('link', {
            name: 'Buka halaman pasien Dodi Pemilik',
        });

        expect(link.getAttribute('href')).toBe('/staff/patients/12');
        expect(link.textContent).toBe('Dodi Pemilik');
    });

    it('patient_url null → nama tetap teks biasa, tanpa tautan', () => {
        render(
            <StaffAppointmentInfoCards
                appointment={staffAppointment({ patient_url: null })}
            />,
        );

        expect(screen.queryByRole('link')).toBeNull();
        expect(value('patient').textContent).toContain('Dodi Pemilik');
    });
});
