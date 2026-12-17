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

/** Satu ubahan seperti peramban: teks baru, posisi kursor sesudahnya, dan jenis ketikan (`inputType`). */
function edit(
    next: string,
    caret: number,
    inputType: string,
    data?: string,
): void {
    fireEvent.input(field(), {
        inputType,
        data,
        target: { value: next, selectionStart: caret, selectionEnd: caret },
    });
}

function typeAt(character: string, caret: number): void {
    const value = field().value;

    // Peramban sungguhan mengirim karakter yang diketik sebagai `data` (D-768).
    edit(
        value.slice(0, caret) + character + value.slice(caret),
        caret + 1,
        'insertText',
        character,
    );
}

function backspaceAt(caret: number): void {
    const value = field().value;

    edit(
        value.slice(0, caret - 1) + value.slice(caret),
        caret - 1,
        'deleteContentBackward',
    );
}

function deleteAt(caret: number): void {
    const value = field().value;

    edit(
        value.slice(0, caret) + value.slice(caret + 1),
        caret,
        'deleteContentForward',
    );
}

/** Menghapus teks yang diseleksi `[from, to)` dengan Backspace; kursor jatuh di `from`. */
function deleteSelection(from: number, to: number): void {
    const value = field().value;

    edit(value.slice(0, from) + value.slice(to), from, 'deleteContentBackward');
}

/**
 * Tempel seperti peramban sesudah `maxLength` dibuang (D-768): teks utuh disisipkan di seleksi atau kursor dan peramban mengirim `input`
 * bertipe `insertFromPaste`.
 */
function browserPaste(text: string): void {
    const input = field();
    const start = input.selectionStart ?? input.value.length;
    const end = input.selectionEnd ?? start;

    edit(
        input.value.slice(0, start) + text + input.value.slice(end),
        start + text.length,
        'insertFromPaste',
    );
}

function caretIs(position: number): void {
    expect(field().selectionStart).toBe(position);
    expect(field().selectionEnd).toBe(position);
}

/** Teks tampil dengan kursor ditandai `|`, supaya posisi kursor terbaca di asersi. */
function shown(): string {
    const position = field().selectionStart ?? 0;

    return `${field().value.slice(0, position)}|${field().value.slice(position)}`;
}

/** Mengetik `typed` per karakter, lalu menaruh kursor di `position` (seperti petugas menekan panah kiri). */
function typedWithCaretAt(typed: string, position: number): void {
    typeChars(typed);
    field().setSelectionRange(position, position);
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

// Harapan: design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir), D-766 (keputusan user 17 Des 2026: isian jam
// selalu 24 jam `HH.mm` di semua peramban, tetap diketik; placeholder "--.--"), dan D-767 (keputusan user 17 Des 2026: angka pertama 3–9
// langsung jam satu digit berawalan nol, titik muncul begitu jam dua angka lengkap, Backspace di belakang titik menghapus angka sebelum
// titik dengan kursor tetap di tempatnya).
describe('TimeInput', () => {
    it('PK-65, D-766: isian teks numerik (bukan type time) tanpa atribut maxlength dan ikon Clock tersembunyi dari pembaca layar di kiri', () => {
        render(<TimeInput id="start_time" />);

        expect(field().type).toBe('text');
        expect(field().getAttribute('inputmode')).toBe('numeric');
        expect(field().getAttribute('autocomplete')).toBe('off');
        expect(field().hasAttribute('maxlength')).toBe(false);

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
            expect(input.hasAttribute('maxlength')).toBe(false);
        }

        expect(screen.queryByRole('spinbutton')).toBeNull();
    });

    it('D-766: nilai 14:30 tampil 14.30 tanpa AM/PM', () => {
        render(<TimeInput id="start_time" value="14:30" onChange={() => {}} />);

        expect(field().value).toBe('14.30');
        expect(document.body.textContent).not.toMatch(/PM|AM/);
        expect(field().value).not.toMatch(/PM|AM/);
    });

    it('D-766, D-767: mengetik 0830 satu per satu: titik muncul begitu jam dua angka lengkap dan nilai keluar 08:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        typeChars('0830');

        expect(field().value).toBe('08.30');
        expect(onChange.mock.calls.map(([value]) => value)).toEqual([
            '0',
            '08.',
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

        // Satu karakter demi satu karakter seperti petugas (`insertText`): perubahan sekaligus tanpa inputType tidak lagi disaring (D-768).
        for (const character of '0a8-3 0') {
            typeAt(character, field().value.length);
        }

        expect(field().value).toBe('08.30');
    });

    it('D-766, D-767: 1.30 diketik keluar 01:30 dan tampilannya dirapikan menjadi 01.30 saat blur; 8:30 dan 7.05 ditempel langsung 08.30 dan 07.05', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        typeChars('1.30');

        expect(onChange).toHaveBeenLastCalledWith('01:30');
        expect(field().value).toBe('1.30');

        fireEvent.blur(field());

        expect(field().value).toBe('01.30');

        paste('8:30');

        expect(onChange).toHaveBeenLastCalledWith('08:30');
        expect(field().value).toBe('08.30');

        paste('7.05');

        expect(onChange).toHaveBeenLastCalledWith('07:05');
        expect(field().value).toBe('07.05');
    });

    it.each([
        ['24.00', '24.00'],
        ['23.60', '23.60'],
        ['8.3', '08.3'],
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

    it.each([
        ['8', '08.', '08.'],
        ['830', '08.30', '08:30'],
        ['915', '09.15', '09:15'],
        ['2', '2', '2'],
        ['23', '23.', '23.'],
        ['2345', '23.45', '23:45'],
        ['0830', '08.30', '08:30'],
        ['1430', '14.30', '14:30'],
        ['24', '24.', '24.'],
        ['2400', '24.00', '24.00'],
        ['1:', '1.', '1.'],
        ['1.30', '1.30', '01:30'],
        ['8.', '08.', '08.'],
        ['8:', '08.', '08.'],
        // Enam karakter tidak bisa diketik (empat angka ditegakkan `toTyped`, D-768); kasus ini jalur program tanpa inputType, bukan ketikan.
        ['830.', '08.30.', '08.30.'],
    ])(
        'D-767: per karakter dari kosong (lewat jalur program, bukan batas empat angka ketikan): "%s" tampil "%s" dan nilai keluar "%s"',
        (typed, shownText, value) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            typeChars(typed);

            expect(field().value).toBe(shownText);
            expect(onChange).toHaveBeenLastCalledWith(value);
        },
    );

    it.each([
        ['830', '08.30', '08:30'],
        ['8:30', '08.30', '08:30'],
        ['14:30', '14.30', '14:30'],
        ['09:00', '09.00', '09:00'],
    ])(
        'D-767: ditempel sekaligus: "%s" tampil "%s" dan nilai keluar "%s"',
        (pasted, shownText, value) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            paste(pasted);

            expect(field().value).toBe(shownText);
            expect(onChange).toHaveBeenLastCalledWith(value);
        },
    );

    it('D-767: pemisah yang diketik di samping titik yang sudah ada diabaikan dan kursor tetap di belakang titik', () => {
        render(<Controlled onChange={() => {}} />);

        typeChars('8');
        typeAt('.', 3);

        expect(shown()).toBe('08.|');

        typeAt(':', 3);

        expect(shown()).toBe('08.|');
    });

    it('D-767: ketikan angka mengisi titik otomatis dengan kursor di belakangnya: 2 lalu 3 menjadi "23.|"', () => {
        render(<Controlled onChange={() => {}} />);

        typeAt('2', 0);

        expect(shown()).toBe('2|');

        typeAt('3', 1);

        expect(shown()).toBe('23.|');

        typeAt('4', 3);

        expect(shown()).toBe('23.4|');
    });

    it('D-767: Backspace tepat di belakang titik tanpa menit menghapus angka sebelum titik, titik ikut hilang, kursor tidak loncat', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 5);
        deleteSelection(3, 5);

        expect(shown()).toBe('08.|');

        backspaceAt(3);

        expect(field().value).toBe('0');
        caretIs(1);
        expect(onChange).toHaveBeenLastCalledWith('0');
    });

    it('D-767: Backspace di belakang titik yang masih punya menit menghapus angka sebelum titik, titik tetap, lalu mengetik 9 menjadi "09.|30"', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 3);

        expect(shown()).toBe('08.|30');

        backspaceAt(3);

        expect(shown()).toBe('0|.30');
        // "0.30" sementara dibaca 00:30 (sama seperti "1.30" menjadi 01:30).
        expect(onChange).toHaveBeenLastCalledWith('00:30');

        typeAt('9', 1);

        expect(shown()).toBe('09.|30');
        expect(onChange).toHaveBeenLastCalledWith('09:30');
    });

    it('D-767: Backspace di belakang titik pada 23.45 menjadi "2|.45"', () => {
        render(<Controlled onChange={() => {}} />);
        typedWithCaretAt('2345', 3);

        backspaceAt(3);

        expect(shown()).toBe('2|.45');
    });

    it('D-767: Backspace di tempat lain adalah Backspace biasa dan kursor tetap di tempatnya', () => {
        render(<Controlled onChange={() => {}} />);
        typedWithCaretAt('0830', 4);

        backspaceAt(4);

        expect(shown()).toBe('08.|0');

        backspaceAt(2);

        expect(shown()).toBe('0|.0');
    });

    it('D-767: Backspace di belakang titik pada 1.30 menghapus angka 1 dan menit tetap', () => {
        render(<Controlled onChange={() => {}} />);
        typedWithCaretAt('1.30', 2);

        backspaceAt(2);

        expect(shown()).toBe('|.30');
    });

    it('D-767: menghapus angka 0 di depan jam tidak langsung dipasang lagi dan jam bisa diubah menjadi 18.30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 1);

        backspaceAt(1);

        expect(shown()).toBe('|8.30');

        typeAt('1', 0);

        expect(shown()).toBe('1|8.30');
        expect(onChange).toHaveBeenLastCalledWith('18:30');
    });

    it('D-767: Delete di depan titik tidak mengubah apa pun dan kursor tetap di tempatnya', () => {
        render(<Controlled onChange={() => {}} />);
        typedWithCaretAt('0830', 2);

        deleteAt(2);

        expect(shown()).toBe('08|.30');
    });

    it.each([
        ['0830', 3, '0|.30', 1, '00:30'],
        ['1430', 3, '1|.30', 1, '01:30'],
    ])(
        'D-767: Delete di depan titik pada jam satu angka (diketik "%s", Backspace di belakang titik, lalu Delete) tidak mengubah apa pun dan kursor tetap',
        (typed, backspaceCaret, expectedShown, caret, expectedValue) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);
            typedWithCaretAt(typed, backspaceCaret);
            backspaceAt(backspaceCaret);

            expect(shown()).toBe(expectedShown);

            deleteAt(caret);

            expect(shown()).toBe(expectedShown);
            expect(onChange).toHaveBeenLastCalledWith(expectedValue);
        },
    );

    it.each([
        ['1:', 1, '1|.', '1.'],
        ['8', 2, '08|.', '08.'],
    ])(
        'D-767: Delete di depan titik tanpa menit (diketik "%s") tidak menghapus titik dan kursor tetap',
        (typed, caret, expectedShown, expectedValue) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);
            typeChars(typed);
            field().setSelectionRange(caret, caret);

            deleteAt(caret);

            expect(shown()).toBe(expectedShown);
            expect(onChange).toHaveBeenLastCalledWith(expectedValue);
        },
    );

    it('D-767: menyeleksi ".30" lalu menghapus meninggalkan "08.|" dan mengetik "45" sesudahnya menjadi 08.45 (08:45)', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 5);

        deleteSelection(2, 5);

        expect(shown()).toBe('08.|');

        typeAt('4', 3);
        typeAt('5', 4);

        expect(shown()).toBe('08.45|');
        expect(onChange).toHaveBeenLastCalledWith('08:45');
    });

    it('D-767: Backspace di depan angka jam pada "08." tidak memindahkan kursor ke belakang titik', () => {
        render(<Controlled onChange={() => {}} />);
        typeChars('8');
        field().setSelectionRange(1, 1);

        backspaceAt(1);

        expect(shown()).toBe('|8.');
    });

    it('D-767: menyeleksi menit lalu menghapus meninggalkan "08.|" tanpa kursor loncat; menyeleksi sebagian jam menjaga kursor di bekas seleksi', () => {
        render(<Controlled onChange={() => {}} />);
        typedWithCaretAt('0830', 5);

        deleteSelection(3, 5);

        expect(shown()).toBe('08.|');

        typeChars('30');
        deleteSelection(0, 2);

        expect(shown()).toBe('|.30');
    });

    it('D-767: huruf yang ditolak tidak memindahkan kursor ke akhir', () => {
        render(<Controlled onChange={() => {}} />);
        typedWithCaretAt('0830', 1);

        typeAt('a', 1);

        expect(shown()).toBe('0|8.30');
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
    // D-768 (keputusan orchestrator 17 Des 2026 dalam aturan D-766): tempelan atau isi otomatis yang memuat huruf ditampilkan dan dikirim apa
    // adanya (ditolak server), tanpa konversi AM/PM. Sebelumnya `maxLength` 5 memotong "2:30 PM" menjadi "2:30 " sebelum `onChange`, lalu
    // huruf disaring dan tampil "2.30" (02:30), jam sah yang berbeda dari maksud petugas. Atribut `maxLength` dibuang; batas empat angka
    // ditegakkan `toTyped`.
    it.each([
        ['2:30 PM', '2:30 PM'],
        ['02:30 PM', '02:30 PM'],
        ['14.30 pagi', '14.30 pagi'],
    ])(
        'D-768: tempel "%s" tampil dan keluar apa adanya, tidak dipotong dan tidak disaring menjadi jam lain, juga saat blur',
        (pasted, expected) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            browserPaste(pasted);

            expect(field().value).toBe(expected);
            expect(onChange).toHaveBeenLastCalledWith(expected);

            fireEvent.blur(field());

            expect(field().value).toBe(expected);
        },
    );

    it.each([
        ['14:30', '14.30', '14:30'],
        ['08.30', '08.30', '08:30'],
        ['830', '08.30', '08:30'],
    ])(
        'D-768: tempel "%s" tanpa huruf tetap menjadi "%s" dan nilai keluar "%s"',
        (pasted, shownText, value) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            browserPaste(pasted);

            expect(field().value).toBe(shownText);
            expect(onChange).toHaveBeenLastCalledWith(value);
        },
    );

    it('D-768: mengetik "1", "a", "4" tetap mengabaikan huruf dan menjadi "14."', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        typeAt('1', 0);
        typeAt('a', 1);

        expect(shown()).toBe('1|');

        typeAt('4', 1);

        expect(shown()).toBe('14.|');
        expect(onChange).toHaveBeenLastCalledWith('14.');
    });

    it('D-768: tempelan berhuruf disisipkan di kursor atau menggantikan seleksi, bukan seluruh isi', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 5);

        browserPaste('PM');

        expect(shown()).toBe('08.30PM|');
        expect(onChange).toHaveBeenLastCalledWith('08.30PM');

        field().setSelectionRange(0, 5);
        browserPaste('2:30 ');

        expect(field().value).toBe('2:30 PM');
        expect(onChange).toHaveBeenLastCalledWith('2:30 PM');
    });

    it('D-768: menghapus "PM" dari "2:30 PM" dipakai apa adanya selama masih ada huruf atau spasi; begitu habis, diproses seperti biasa dan terlihat di isian', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        browserPaste('2:30 PM');

        backspaceAt(7);

        expect(shown()).toBe('2:30 P|');
        expect(onChange).toHaveBeenLastCalledWith('2:30 P');

        backspaceAt(6);

        expect(shown()).toBe('2:30 |');
        expect(onChange).toHaveBeenLastCalledWith('2:30 ');

        backspaceAt(5);

        expect(shown()).toBe('2.30|');
        expect(onChange).toHaveBeenLastCalledWith('02:30');
    });

    it('D-768: seret teks (insertFromDrop) berhuruf tampil apa adanya', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        edit('2:30 PM', 7, 'insertFromDrop');

        expect(field().value).toBe('2:30 PM');
        expect(onChange).toHaveBeenLastCalledWith('2:30 PM');
    });

    it.each([
        ['insertText', '2:30 PM'],
        ['insertText', '02:30 PM'],
        ['insertReplacementText', '02:30 PM'],
    ])(
        'D-768: teks berhuruf yang masuk sekaligus lewat %s ("%s", seperti fill atau isi otomatis) tidak dipotong menjadi jam lain',
        (inputType, text) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            edit(text, text.length, inputType, text);

            expect(field().value).toBe(text);
            expect(onChange).toHaveBeenLastCalledWith(text);
        },
    );

    it('D-768: fill "09:00" (insertText sekaligus tanpa huruf) tetap menjadi 09.00 dan keluar 09:00', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        edit('09:00', 5, 'insertText', '09:00');

        expect(field().value).toBe('09.00');
        expect(onChange).toHaveBeenLastCalledWith('09:00');
    });

    it('D-768: tempel jam dengan detik "14:30:00" menjadi 14.30 dan "08.00-12.00" tidak menjadi 08.00', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        browserPaste('14:30:00');

        expect(field().value).toBe('14.30');
        expect(onChange).toHaveBeenLastCalledWith('14:30');

        field().setSelectionRange(0, 5);
        browserPaste('08.00-12.00');

        expect(field().value).toBe('08.00-12.00');
        expect(onChange).toHaveBeenLastCalledWith('08.00-12.00');
    });

    it('D-768: angka kelima yang diketik diabaikan tanpa atribut maxLength, teks dan kursor tidak berubah', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 5);
        onChange.mockClear();

        typeAt('1', 5);

        expect(shown()).toBe('08.30|');

        field().setSelectionRange(0, 0);
        typeAt('1', 0);

        expect(shown()).toBe('|08.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });

    it('D-768: isi otomatis yang memuat huruf (insertReplacementText) tampil apa adanya', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        edit('2:30 PM', 7, 'insertReplacementText');

        expect(field().value).toBe('2:30 PM');
        expect(onChange).toHaveBeenLastCalledWith('2:30 PM');
    });

    it('D-768: tak terkontrol: tempel "2:30 PM" dikirim apa adanya lewat isian tersembunyi', () => {
        render(
            <form data-test="form">
                <TimeInput id="start_time" name="start_time" defaultValue="" />
            </form>,
        );

        browserPaste('2:30 PM');

        expect(
            new FormData(document.querySelector('form')!).getAll('start_time'),
        ).toEqual(['2:30 PM']);
    });
    it.each([
        ['02:30 PM', '02:30 PM'],
        ['08.00-12.00', '08.00-12.00'],
        ['14:30', '14.30'],
    ])(
        'D-768: perubahan sekaligus tanpa inputType (fireEvent.change, seperti skrip atau ekstensi) "%s" tampil "%s" dan keluar tanpa dipotong menjadi jam lain',
        (text, shownText) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            paste(text);

            expect(field().value).toBe(shownText);
            expect(onChange).toHaveBeenLastCalledWith(text);
        },
    );

    it.each([' 14:30', '14:30 ', '14:30\n', '\u00a014:30 '])(
        'D-768: tempel %j (spasi atau baris baru di tepi) tetap menjadi 14.30 dan keluar 14:30',
        (pasted) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            browserPaste(pasted);

            expect(field().value).toBe('14.30');
            expect(onChange).toHaveBeenLastCalledWith('14:30');
        },
    );

    it('D-768: tempel " 2:30 PM " tampil "2:30 PM" dan keluar tidak sah, bukan jam', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        browserPaste(' 2:30 PM ');

        expect(field().value).toBe('2:30 PM');
        expect(onChange).toHaveBeenLastCalledWith('2:30 PM');
    });

    it('D-768: tempelan berspasi di tengah teks yang ada tidak menghasilkan jam lain', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 2);

        browserPaste(' 14 ');

        expect(field().value).toBe('08 14 .30');
        expect(onChange).toHaveBeenLastCalledWith('08 14 .30');
    });

    // D-768, temuan peninjau 6: urungkan, ulangi, dan komposisi teks utuh adalah teks sekaligus, bukan ketikan.
    it.each([['historyUndo'], ['historyRedo']])(
        'D-768: %s yang mengembalikan "12:15 AM" tampil dan keluar apa adanya, tidak menjadi 12.15',
        (inputType) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            edit('12:15 AM', 8, inputType);

            expect(field().value).toBe('12:15 AM');
            expect(onChange).toHaveBeenLastCalledWith('12:15 AM');
        },
    );

    it('D-768: tempel "2:30 PM", pilih semua, hapus, lalu urungkan mengembalikan "2:30 PM" apa adanya', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        browserPaste('2:30 PM');
        field().setSelectionRange(0, 7);
        deleteSelection(0, 7);

        expect(field().value).toBe('');

        edit('2:30 PM', 7, 'historyUndo');

        expect(field().value).toBe('2:30 PM');
        expect(onChange).toHaveBeenLastCalledWith('2:30 PM');
    });

    it('D-768: historyUndo yang mengembalikan "08.30" tampil "08.30" dan keluar 08:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        edit('08.30', 5, 'historyUndo');

        expect(field().value).toBe('08.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });

    it.each([
        ['insertCompositionText', '02:30 PM'],
        ['insertText', '02:30 PM'],
        ['jenisTakDikenal', '02:30 PM'],
    ])(
        'D-768: %s berisi "%s" ke isian kosong tampil dan keluar apa adanya',
        (inputType, text) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            edit(
                text,
                text.length,
                inputType,
                inputType === 'insertText' ? undefined : text,
            );

            expect(field().value).toBe(text);
            expect(onChange).toHaveBeenLastCalledWith(text);
        },
    );

    it('D-768: komposisi karakter demi karakter "0", "8", "3", "0", "1" menjadi "08.30" dan keluar 08:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        for (const character of ['0', '8', '3', '0', '1']) {
            const value = field().value;

            edit(
                value + character,
                value.length + 1,
                'insertCompositionText',
                value + character,
            );
        }

        expect(field().value).toBe('08.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });

    it('D-768: komposisi karakter demi karakter "1", "a", "4" menjadi "14."', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        for (const character of ['1', 'a', '4']) {
            const value = field().value;

            edit(
                value + character,
                value.length + 1,
                'insertCompositionText',
                value + character,
            );
        }

        expect(field().value).toBe('14.');
        expect(onChange).toHaveBeenLastCalledWith('14.');
    });

    it.each([['.'], [':']])(
        'D-768: "08.30|" lalu mengetik "%s" tidak mengubah teks, kursor, atau nilai',
        (separator) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);
            typedWithCaretAt('0830', 5);

            typeAt(separator, 5);

            expect(shown()).toBe('08.30|');
            expect(onChange).toHaveBeenLastCalledWith('08:30');
        },
    );

    it('D-768: mengetik "14:30:00" menghasilkan "14.30" dan nilai 14:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        for (const character of '14:30:00') {
            typeAt(character, field().selectionStart ?? field().value.length);
        }

        expect(field().value).toBe('14.30');
        expect(onChange).toHaveBeenLastCalledWith('14:30');
    });

    it.each([['a'], [' ']])(
        'D-768: "08|.30" lalu mengetik %j tidak mengubah teks dan kursor tetap di tempatnya',
        (character) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);
            typedWithCaretAt('0830', 2);

            typeAt(character, 2);

            expect(shown()).toBe('08|.30');
            expect(onChange).toHaveBeenLastCalledWith('08:30');
        },
    );

    it('D-768: mengetik di teks yang sudah memuat huruf dipakai apa adanya, bukan ditolak', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        browserPaste('2:30 PM');

        typeAt('x', 7);

        expect(field().value).toBe('2:30 PMx');
        expect(onChange).toHaveBeenLastCalledWith('2:30 PMx');
    });

    it('D-768: tempel "14:30:00" menjadi 14.30 dan nilai 14:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        browserPaste('14:30:00');

        expect(field().value).toBe('14.30');
        expect(onChange).toHaveBeenLastCalledWith('14:30');
    });

    it.each([['17.12.36'], ['14.30.00'], ['14:30:75']])(
        'D-768: tempel "%s" tampil dan keluar apa adanya',
        (pasted) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            browserPaste(pasted);

            expect(field().value).toBe(pasted);
            expect(onChange).toHaveBeenLastCalledWith(pasted);
        },
    );

    it.each([
        [':15', 5, '08.30:15'],
        ['14:', 0, '14:08.30'],
    ])(
        'D-768: "08.30" lalu menempel "%s" di posisi %i tampil dan keluar apa adanya, bukan jam sah',
        (pasted, position, expected) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);
            typedWithCaretAt('0830', position);

            browserPaste(pasted);

            expect(field().value).toBe(expected);
            expect(onChange).toHaveBeenLastCalledWith(expected);
        },
    );

    // D-768, temuan peninjau 7: urungkan dan ulangi yang hanya angka tampil apa adanya; komposisi satu karakter harus teks lama ditambah satu
    // karakter; emoji yang ditolak tidak menggeser kursor.
    it.each([
        ['historyUndo', '1414'],
        ['historyRedo', '1414'],
        ['historyRedo', '0808'],
        ['historyUndo', '830'],
        ['historyRedo', ' 1414'],
    ])(
        'D-768: %s yang mengembalikan "%s" tampil angka saja tanpa titik dan keluar bukan jam sah',
        (inputType, restored) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            edit(restored, restored.length, inputType);

            expect(field().value).toBe(restored.trim());
            expect(onChange).toHaveBeenLastCalledWith(restored.trim());
        },
    );

    it('D-768: "14.30" diurungkan ke "1414" lalu diulang tidak membentuk 14.14', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typeChars('1430');
        edit('', 0, 'deleteContentBackward');
        edit('1414', 4, 'historyUndo');
        edit('1414', 4, 'historyRedo');

        expect(field().value).toBe('1414');
        expect(onChange).toHaveBeenLastCalledWith('1414');
    });

    it.each([
        ['historyUndo', '14:30', '14.30', '14:30'],
        ['historyRedo', '08.30', '08.30', '08:30'],
    ])(
        'D-768: %s yang mengembalikan "%s" yang berpemisah tetap dirapikan menjadi "%s"',
        (inputType, restored, shownText, value) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);

            edit(restored, restored.length, inputType);

            expect(field().value).toBe(shownText);
            expect(onChange).toHaveBeenLastCalledWith(value);
        },
    );

    it.each([['2:30PM'], ['14:30x']])(
        'D-768: isian "08.30" diganti "%s" lewat komposisi tampil apa adanya, bukan tetap "08.30"',
        (composed) => {
            const onChange = vi.fn();
            render(<Controlled onChange={onChange} />);
            typedWithCaretAt('0830', 5);

            edit(composed, composed.length, 'insertCompositionText', composed);

            expect(field().value).toBe(composed);
            expect(onChange).toHaveBeenLastCalledWith(composed);
        },
    );

    it('D-768: komposisi karakter demi karakter "0", "8", "3", "0" menjadi "08.30" dan keluar 08:30', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        for (const character of ['0', '8', '3', '0']) {
            const value = field().value;

            edit(
                value + character,
                value.length + 1,
                'insertCompositionText',
                value + character,
            );
        }

        expect(field().value).toBe('08.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });

    it('D-768: "08|.30" lalu mengetik emoji tidak mengubah teks dan kursor tetap di depan titik', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);
        typedWithCaretAt('0830', 2);

        edit('08\u{1F600}.30', 4, 'insertText', '\u{1F600}');

        expect(shown()).toBe('08|.30');
        expect(onChange).toHaveBeenLastCalledWith('08:30');
    });
});
