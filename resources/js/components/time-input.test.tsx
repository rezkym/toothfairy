import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { TimeInput } from '@/components/time-input';
import { Input } from '@/components/ui/input';

afterEach(() => {
    cleanup();
});

function field(): HTMLInputElement {
    return document.querySelector<HTMLInputElement>('input')!;
}

// Harapan: design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir) dan D-762.
describe('TimeInput', () => {
    it('PK-65: berjenis time dengan step 60 detik dan ikon Clock tersembunyi dari pembaca layar di kiri', () => {
        render(<TimeInput id="start_time" />);

        expect(field().type).toBe('time');
        expect(field().getAttribute('step')).toBe('60');

        const icon = document.querySelector('svg')!;

        expect(icon.getAttribute('aria-hidden')).toBe('true');
        expect(icon.getAttribute('class')).toContain('lucide-clock');
        expect(icon.getAttribute('class')).toContain('size-4');
        expect(icon.getAttribute('class')).toContain('text-muted-foreground');
        expect(icon.getAttribute('class')).toContain('left-3');
        expect(field().className).toContain('pl-10');
    });

    it('PK-65: ikon bawaan peramban disembunyikan dan tampilan native dilepas', () => {
        render(<TimeInput id="start_time" />);

        expect(field().className).toContain('appearance-none');
        expect(field().className).toContain(
            '[&::-webkit-calendar-picker-indicator]:hidden',
        );
    });

    it('PK-65: tinggi dan teks sama dengan Input kit (h-11 md:h-10, text-base md:text-sm)', () => {
        render(
            <>
                <Input id="kit" />
                <TimeInput id="start_time" />
            </>,
        );
        const [kit, time] = [...document.querySelectorAll('input')];
        const classes = (element: Element) =>
            (element.getAttribute('class') ?? '').split(/\s+/);

        for (const token of ['h-11', 'md:h-10', 'text-base', 'md:text-sm']) {
            expect(classes(kit)).toContain(token);
            expect(classes(time)).toContain(token);
        }
    });

    it('PK-65: prop input lain diteruskan ke elemen input', () => {
        render(
            <TimeInput
                id="start_time"
                name="start_time"
                defaultValue="08:30"
                required
                min="07:00"
                max="21:00"
                className="w-40"
                aria-invalid
                aria-describedby="start_time-error"
                data-test="start-time"
            />,
        );

        expect(field().id).toBe('start_time');
        expect(field().name).toBe('start_time');
        expect(field().value).toBe('08:30');
        expect(field().required).toBe(true);
        expect(field().min).toBe('07:00');
        expect(field().max).toBe('21:00');
        expect(field().className).toContain('w-40');
        expect(field().getAttribute('aria-invalid')).toBe('true');
        expect(field().getAttribute('aria-describedby')).toBe(
            'start_time-error',
        );
        expect(field().getAttribute('data-test')).toBe('start-time');
    });

    it('PK-65: terkontrol: value dan onChange bekerja', () => {
        const onChange = vi.fn();
        render(<TimeInput id="start_time" value="08:30" onChange={onChange} />);

        expect(field().value).toBe('08:30');

        fireEvent.change(field(), { target: { value: '09:15' } });

        expect(onChange).toHaveBeenCalledTimes(1);
    });

    it('PK-65: pemanggil tidak dapat mengaktifkan detik', () => {
        // @ts-expect-error `step` tidak diterima: jam formulir selalu per menit.
        render(<TimeInput id="start_time" step={1} />);

        expect(field().getAttribute('step')).toBe('60');
        expect(screen.queryByRole('textbox')).toBeNull();
    });
});
