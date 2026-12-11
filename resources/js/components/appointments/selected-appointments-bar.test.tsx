import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { SelectedAppointmentsBar } from '@/components/appointments/selected-appointments-bar';

// Sumber harapan: D-271 (bilah aksi muncul saat ada baris terpilih: teks "{n} dipilih" + tombol aksi), design/04-components/04-data-table.md §Aksi massal
// (ringkasan pilihan bukan live region agar polling tidak mengganggu, D-158), jawaban orchestrator jalur H.
afterEach(() => cleanup());

describe('SelectedAppointmentsBar (D-271)', () => {
    it('tanpa baris terpilih tidak dirender', () => {
        const { container } = render(
            <SelectedAppointmentsBar count={0}>
                <button type="button">Aksi</button>
            </SelectedAppointmentsBar>,
        );

        expect(container.firstChild).toBeNull();
    });

    it('dengan pilihan: menampilkan "{n} dipilih" dan tombol aksi di wilayah berlabel', () => {
        render(
            <SelectedAppointmentsBar count={3}>
                <button type="button">Aksi</button>
            </SelectedAppointmentsBar>,
        );

        const region = screen.getByRole('region', {
            name: 'Aksi untuk baris yang dipilih',
        });
        expect(region.textContent).toContain('3 dipilih');
        expect(screen.getByRole('button', { name: 'Aksi' })).not.toBeNull();
    });

    it('bukan live region (tidak mengganggu polling)', () => {
        const { container } = render(
            <SelectedAppointmentsBar count={1}>
                <button type="button">Aksi</button>
            </SelectedAppointmentsBar>,
        );

        expect(container.querySelector('[aria-live]')).toBeNull();
        expect(container.querySelector('[role="status"]')).toBeNull();
    });
});
