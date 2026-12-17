import { describe, expect, it } from 'vite-plus/test';

import { toDisplay, toTyped, toValue } from '@/lib/time-input-text';

// Karakterisasi (06-testing.md §Refaktor tanpa perubahan perilaku): fungsi-fungsi ini dipindah dari `components/time-input.tsx` tanpa mengubah
// perilaku, jadi test ini sudah hijau sebelum dan sesudah pemindahan dan bukan bukti merah → hijau. Harapannya diambil dari
// design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir), D-766, dan D-767, bukan dari keluaran kode.

describe('toDisplay (D-766)', () => {
    it.each([
        ['14:30', '14.30'],
        ['08:30', '08.30'],
        ['8:30', '08.30'],
        ['', ''],
        ['25:99', '25:99'],
        ['24:00', '24:00'],
        ['08.', '08.'],
    ])('nilai "%s" tampil "%s"', (value, shown) => {
        expect(toDisplay(value)).toBe(shown);
    });
});

describe('toValue (D-766, D-767)', () => {
    it.each([
        ['14.30', '14:30'],
        ['08.30', '08:30'],
        ['1.30', '01:30'],
        ['0.30', '00:30'],
        ['', ''],
        ['24.00', '24.00'],
        ['23.60', '23.60'],
        ['08.', '08.'],
        ['08.3', '08.3'],
    ])('teks "%s" keluar "%s"', (text, value) => {
        expect(toValue(text)).toBe(value);
    });
});

function typed(
    raw: string,
    caret: number,
    previous: string,
    inputType: string,
) {
    return toTyped(raw, caret, previous, inputType);
}

describe('toTyped: menyisipkan (D-766, D-767)', () => {
    it.each([
        ['8', 1, '08.', 3],
        ['830', 3, '08.30', 5],
        ['2', 1, '2', 1],
        ['23', 2, '23.', 3],
        ['083', 3, '08.3', 4],
        ['2400', 4, '24.00', 5],
        ['1:', 2, '1.', 2],
        ['1.30', 4, '1.30', 4],
        ['8.', 2, '08.', 3],
        ['08..', 4, '08.', 3],
        ['0a8.30', 2, '08.30', 1],
    ])(
        'raw "%s" dengan kursor %i menjadi "%s" dan kursor %i',
        (raw, caret, text, expectedCaret) => {
            expect(typed(raw, caret, '', 'insertText')).toEqual({
                text,
                caret: expectedCaret,
            });
        },
    );

    it('angka jam kedua di depan titik memindahkan kursor ke belakang titik: "0|.30" + 9 menjadi "09.|30"', () => {
        expect(typed('09.30', 2, '0.30', 'insertText')).toEqual({
            text: '09.30',
            caret: 3,
        });
    });

    it.each([
        ['8:30', '08.30', 5],
        ['0830', '08.30', 5],
        ['24.00', '24.00', 5],
    ])(
        'perubahan lewat program (tempel atau fill, tanpa inputType) "%s" menjadi "%s"',
        (raw, text, caret) => {
            expect(typed(raw, raw.length, '', '')).toEqual({ text, caret });
        },
    );
});

describe('toTyped: Backspace (D-767)', () => {
    it.each([
        ['0830', 2, '08.30', '0.30', 1],
        ['08', 2, '08.', '0', 1],
        ['2345', 2, '23.45', '2.45', 1],
        ['130', 1, '1.30', '.30', 0],
    ])(
        'Backspace di belakang titik (raw "%s", kursor %i, teks semula "%s") menjadi "%s"',
        (raw, caret, previous, text, expectedCaret) => {
            expect(
                typed(raw, caret, previous, 'deleteContentBackward'),
            ).toEqual({ text, caret: expectedCaret });
        },
    );

    it.each([
        ['08.0', 3, '08.30', '08.0', 3],
        ['8.30', 0, '08.30', '8.30', 0],
    ])(
        'Backspace di tempat lain (raw "%s", kursor %i, teks semula "%s") menjadi "%s" tanpa nol baru dan kursor tetap',
        (raw, caret, previous, text, expectedCaret) => {
            expect(
                typed(raw, caret, previous, 'deleteContentBackward'),
            ).toEqual({ text, caret: expectedCaret });
        },
    );
});

describe('toTyped: Delete maju di depan titik (D-767)', () => {
    it.each([
        ['0830', 2, '08.30'],
        ['030', 1, '0.30'],
        ['130', 1, '1.30'],
        ['1', 1, '1.'],
        ['08', 2, '08.'],
    ])(
        'Delete di depan titik (raw "%s", kursor %i) tidak mengubah teks semula "%s" dan kursor tetap',
        (raw, caret, previous) => {
            expect(typed(raw, caret, previous, 'deleteContentForward')).toEqual(
                { text: previous, caret },
            );
        },
    );

    it('Delete di depan angka biasa menghapus angka itu', () => {
        expect(typed('08.0', 3, '08.30', 'deleteContentForward')).toEqual({
            text: '08.0',
            caret: 3,
        });
    });
});

describe('toTyped: menghapus seleksi (D-767)', () => {
    it.each([
        ['08', 2, '08.30', '08.', 3],
        ['08.', 3, '08.30', '08.', 3],
        ['.30', 0, '08.30', '.30', 0],
    ])(
        'menghapus seleksi (raw "%s", kursor %i, teks semula "%s") menjadi "%s"',
        (raw, caret, previous, text, expectedCaret) => {
            expect(
                typed(raw, caret, previous, 'deleteContentBackward'),
            ).toEqual({ text, caret: expectedCaret });
        },
    );
});
