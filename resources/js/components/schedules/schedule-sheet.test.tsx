import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { TimeField } from '@/components/schedules/schedule-sheet';

afterEach(() => {
    cleanup();
});

// PK-65b, design/04-components/01-buttons-forms.md §9 (isian jam di formulir) dan D-762: `TimeField` (dipakai sheet jadwal, sheet sesi, dan sheet jadwal
// onboarding) memakai `TimeInput` bersama: ikon jam di kiri, per menit, tanpa ikon bawaan peramban. Nama isian, label, galat, dan nilai awal tidak berubah.
describe('TimeField', () => {
    it('PK-65b, D-766: isian jam berikon Clock, teks numerik 24 jam (bukan type time), tanpa tampilan bawaan peramban', () => {
        render(<TimeField id="start_time" label="Jam mulai" errors={{}} />);
        const input = screen.getByLabelText('Jam mulai') as HTMLInputElement;
        const icon = input.parentElement!.querySelector('svg')!;

        expect(input.type).toBe('text');
        expect(input.getAttribute('inputmode')).toBe('numeric');
        expect(input.hasAttribute('step')).toBe(false);
        expect(input.className).toContain('tabular-nums');
        expect(input.className).toContain('pl-10');
        expect(icon.getAttribute('class')).toContain('lucide-clock');
        expect(icon.getAttribute('aria-hidden')).toBe('true');
    });

    it('PK-65b, D-766: id dan name sama (name di isian tersembunyi), nilai awal tampil HH.mm dan terkirim HH:mm, label tidak berubah', () => {
        render(
            <TimeField
                id="end_time"
                label="Jam selesai"
                defaultValue="13:30"
                errors={{}}
            />,
        );
        const input = screen.getByLabelText('Jam selesai') as HTMLInputElement;

        const sent = document.querySelector<HTMLInputElement>(
            'input[type="hidden"]',
        )!;

        expect(input.id).toBe('end_time');
        expect(sent.name).toBe('end_time');
        expect(sent.value).toBe('13:30');
        expect(input.value).toBe('13.30');
    });

    it('PK-65b: galat server memberi aria-invalid dan aria-describedby ke pesan di bawah isian', () => {
        render(
            <TimeField
                id="start_time"
                label="Jam mulai"
                errors={{ start_time: 'Jam mulai wajib diisi.' }}
            />,
        );
        const input = screen.getByLabelText('Jam mulai');

        expect(input.getAttribute('aria-invalid')).toBe('true');
        expect(input.getAttribute('aria-describedby')).toBe('start_time-error');
        expect(document.getElementById('start_time-error')?.textContent).toBe(
            'Jam mulai wajib diisi.',
        );
    });
});
