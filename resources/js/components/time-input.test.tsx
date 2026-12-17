import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { TimeInput } from '@/components/time-input';
import { Input } from '@/components/ui/input';

afterEach(() => {
    cleanup();
});

function field(): HTMLInputElement {
    return document.querySelector<HTMLInputElement>(
        'input:not([type="hidden"])',
    )!;
}

function hidden(): HTMLInputElement | null {
    return document.querySelector<HTMLInputElement>('input[type="hidden"]');
}

/** Mengetik satu karakter demi satu seperti petugas: tiap ketikan menambah satu karakter di akhir teks yang tampil. */
function typeChars(text: string): void {
    for (const character of text) {
        fireEvent.change(field(), {
            target: { value: field().value + character },
        });
    }
}

function paste(text: string): void {
    fireEvent.change(field(), { target: { value: text } });
}

function Controlled({
    initial = '',
    onChange,
}: {
    initial?: string;
    onChange: (value: string) => void;
}) {
    const [value, setValue] = useState(initial);

    return (
        <TimeInput
            id="start_time"
            value={value}
            onChange={(next) => {
                setValue(next);
                onChange(next);
            }}
        />
    );
}

// Harapan: design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir) dan D-766 (keputusan user 17 Des 2026: isian jam
// selalu 24 jam `HH.mm` di semua peramban, tetap diketik; placeholder "--.--").
describe('TimeInput', () => {
    it('PK-65, D-766: isian teks numerik (bukan type time) dengan maxLength 5 dan ikon Clock tersembunyi dari pembaca layar di kiri', () => {
        render(<TimeInput id="start_time" />);

        expect(field().type).toBe('text');
        expect(field().getAttribute('inputmode')).toBe('numeric');
        expect(field().getAttribute('autocomplete')).toBe('off');
        expect(field().maxLength).toBe(5);

        const icon = document.querySelector('svg')!;

        expect(icon.getAttribute('aria-hidden')).toBe('true');
        expect(icon.getAttribute('class')).toContain('lucide-clock');
        expect(icon.getAttribute('class')).toContain('size-4');
        expect(icon.getAttribute('class')).toContain('text-muted-foreground');
        expect(icon.getAttribute('class')).toContain('left-3');
        expect(field().className).toContain('pl-10');
    });

    it('PK-65, D-766: tanpa tampilan bawaan peramban (bukan time, tanpa step) dan tabular-nums tetap ada setelah className pemanggil digabung', () => {
        render(<TimeInput id="start_time" className="w-40 bg-card" />);

        expect(field().type).not.toBe('time');
        expect(field().hasAttribute('step')).toBe(false);
        expect(field().className).toContain('tabular-nums');
        expect(field().className).toContain('pl-10');
        expect(field().className).toContain('w-40');
        expect(field().className).toContain('bg-card');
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

    it('PK-65, D-766: prop input lain (id, required, className, aria, data) diteruskan ke isian terlihat; name hanya di isian tersembunyi', () => {
        render(
            <TimeInput
                id="start_time"
                name="start_time"
                defaultValue="08:30"
                required
                className="w-40"
                aria-invalid
                aria-describedby="start_time-error"
                data-test="start-time"
            />,
        );

        expect(field().id).toBe('start_time');
        expect(field().getAttribute('name')).toBeNull();
        expect(field().value).toBe('08.30');
        expect(field().required).toBe(true);
        expect(field().className).toContain('w-40');
        expect(field().getAttribute('aria-invalid')).toBe('true');
        expect(field().getAttribute('aria-describedby')).toBe(
            'start_time-error',
        );
        expect(field().getAttribute('data-test')).toBe('start-time');
        expect(hidden()!.name).toBe('start_time');
        expect(hidden()!.value).toBe('08:30');
    });

    it('PK-65, D-766: terkontrol: value HH:mm tampil HH.mm dan onChange menerima nilai HH:mm', () => {
        const onChange = vi.fn();
        render(<TimeInput id="start_time" value="08:30" onChange={onChange} />);

        expect(field().value).toBe('08.30');

        fireEvent.change(field(), { target: { value: '09.15' } });

        expect(onChange).toHaveBeenCalledTimes(1);
        expect(onChange).toHaveBeenLastCalledWith('09:15');
    });

    it('PK-65, D-766: pemanggil tidak dapat mengubah type, step, inputMode, atau maxLength', () => {
        // @ts-expect-error `type` tidak diterima: isian jam selalu teks.
        render(<TimeInput id="a" type="time" />);
        // @ts-expect-error `step` tidak diterima.
        render(<TimeInput id="b" step={1} />);
        // @ts-expect-error `inputMode` tidak diterima.
        render(<TimeInput id="c" inputMode="text" />);
        // @ts-expect-error `maxLength` tidak diterima.
        render(<TimeInput id="d" maxLength={8} />);

        for (const input of document.querySelectorAll<HTMLInputElement>(
            'input:not([type="hidden"])',
        )) {
            expect(input.type).toBe('text');
            expect(input.hasAttribute('step')).toBe(false);
            expect(input.getAttribute('inputmode')).toBe('numeric');
            expect(input.maxLength).toBe(5);
        }

        expect(screen.queryByRole('spinbutton')).toBeNull();
    });

    it('D-766: nilai 14:30 tampil 14.30 tanpa AM/PM', () => {
        render(<TimeInput id="start_time" value="14:30" onChange={() => {}} />);

        expect(field().value).toBe('14.30');
        expect(document.body.textContent).not.toMatch(/PM|AM/);
        expect(field().value).not.toMatch(/PM|AM/);
    });

    it('D-766: mengetik 0830 satu per satu: titik disisipkan setelah dua angka dan nilai keluar 08:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        typeChars('0830');

        expect(field().value).toBe('08.30');
        expect(onChange.mock.calls.map(([value]) => value)).toEqual([
            '0',
            '08',
            '08.3',
            '08:30',
        ]);
    });

    it('D-766: 0830 ditempel sekaligus menjadi 08.30 dan keluar 08:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        paste('0830');

        expect(field().value).toBe('08.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });

    it('D-766: pemisah ":" diterima dan diubah menjadi "."', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        paste('08:30');

        expect(field().value).toBe('08.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });

    it('D-766: huruf dan simbol lain dibuang saat mengetik', () => {
        render(<Controlled onChange={() => {}} />);

        paste('0a8-3 0');

        expect(field().value).toBe('08.30');
    });

    it('D-766: 8.30 dan 8:30 keluar 08:30 saat diketik dan tampilannya dirapikan menjadi 08.30 saat blur', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        paste('8.30');

        expect(onChange).toHaveBeenLastCalledWith('08:30');
        expect(field().value).toBe('8.30');

        fireEvent.blur(field());

        expect(field().value).toBe('08.30');

        paste('7:05');

        expect(onChange).toHaveBeenLastCalledWith('07:05');

        fireEvent.blur(field());

        expect(field().value).toBe('07.05');
    });

    it.each([
        ['24.00', '24.00'],
        ['23.60', '23.60'],
        ['8.3', '8.3'],
        ['083', '08.3'],
        ['08.', '08.'],
        ['2500', '25.00'],
    ])(
        'D-766: %s tidak sah atau belum lengkap: teks dikirim apa adanya dan tidak diubah menjadi jam lain, juga saat blur',
        (typed, shown) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            paste(typed);

            expect(field().value).toBe(shown);
            expect(onChange).toHaveBeenLastCalledWith(shown);

            fireEvent.blur(field());

            expect(field().value).toBe(shown);
        },
    );

    it('D-766: isian dikosongkan mengirim string kosong', () => {
        const onChange = vi.fn();
        render(<Controlled initial="08:30" onChange={onChange} />);

        paste('');

        expect(field().value).toBe('');
        expect(onChange).toHaveBeenLastCalledWith('');
    });

    it('D-766: tak terkontrol: nilai HH:mm dikirim lewat isian tersembunyi ber-name, isian terlihat tanpa name', () => {
        render(
            <form data-test="form">
                <TimeInput id="start_time" name="start_time" defaultValue="" />
            </form>,
        );
        const submitted = () =>
            new FormData(document.querySelector('form')!).getAll('start_time');

        expect(submitted()).toEqual(['']);

        typeChars('1430');

        expect(field().value).toBe('14.30');
        expect(field().getAttribute('name')).toBeNull();
        expect(submitted()).toEqual(['14:30']);

        paste('24.00');

        expect(submitted()).toEqual(['24.00']);
    });

    it('D-766: placeholder "--.--"', () => {
        render(<TimeInput id="start_time" />);

        expect(field().getAttribute('placeholder')).toBe('--.--');
    });

    it('D-766: nilai awal yang tidak sah tampil apa adanya', () => {
        render(<TimeInput id="start_time" value="25:99" onChange={() => {}} />);

        expect(field().value).toBe('25:99');
    });

    it('D-766: value terkontrol yang berubah dari luar mengubah tampilan', () => {
        const { rerender } = render(
            <TimeInput id="start_time" value="08:30" onChange={() => {}} />,
        );

        expect(field().value).toBe('08.30');

        rerender(
            <TimeInput id="start_time" value="16:45" onChange={() => {}} />,
        );

        expect(field().value).toBe('16.45');

        rerender(<TimeInput id="start_time" value="" onChange={() => {}} />);

        expect(field().value).toBe('');
    });

    it('D-766: nonaktif: isian terlihat dan tersembunyi nonaktif sehingga tidak terkirim', () => {
        render(
            <form>
                <TimeInput
                    id="start_time"
                    name="start_time"
                    defaultValue="08:30"
                    disabled
                />
            </form>,
        );

        expect(field().disabled).toBe(true);
        expect(
            new FormData(document.querySelector('form')!).has('start_time'),
        ).toBe(false);
    });
});
