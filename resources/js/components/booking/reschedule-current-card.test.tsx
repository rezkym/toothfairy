import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { RescheduleCurrentCard } from '@/components/booking/reschedule-current-card';
import { rescheduleAppointment } from '@/test-support/booking/reschedule-fixture';

// Harapan dari domains/04-booking/ui.md §2.1 (header berisi kartu "Jadwal saat ini", sumur key-value hanya-baca), design/05-ux-writing.md §15.1 (tanggal
// lengkap + jam + zona cabang), prop `rescheduleAppointment` domains/04-booking/backend.md §5 D-131, teks D-143 butir 3.
afterEach(() => cleanup());

describe('RescheduleCurrentCard (domains/04-booking/ui.md §2.1, D-143 butir 3)', () => {
    it('h2 "Jadwal saat ini" + sumur key-value Pasien, Dokter, Cabang, Jadwal, No. referensi — urut dan persis', () => {
        render(<RescheduleCurrentCard appointment={rescheduleAppointment()} />);

        const card = screen.getByRole('region', { name: 'Jadwal saat ini' });

        expect(card.getAttribute('data-test')).toBe('reschedule-current');
        expect(
            screen.getByRole('heading', { level: 2, name: 'Jadwal saat ini' }),
        ).not.toBeNull();
        expect(
            [...card.querySelectorAll('dt')].map((term) => term.textContent),
        ).toEqual(['Pasien', 'Dokter', 'Cabang', 'Jadwal', 'No. referensi']);
        expect(
            [...card.querySelectorAll('dd')].map((term) => term.textContent),
        ).toEqual([
            'Siti Aminah',
            'drg. Rina Wijaya',
            'Cabang Utama',
            'Selasa, 10 November 2026 · 08.00–12.00 WIB',
            'BK-20261110-0030',
        ]);
    });

    it('hanya-baca: tanpa tombol, tautan, atau isian', () => {
        render(<RescheduleCurrentCard appointment={rescheduleAppointment()} />);

        expect(screen.queryByRole('button')).toBeNull();
        expect(screen.queryByRole('link')).toBeNull();
        expect(screen.queryByRole('textbox')).toBeNull();
    });
});
