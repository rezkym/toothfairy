import { describe, expect, it } from 'vite-plus/test';

import {
    effectiveInputType,
    toDisplay,
    toTyped,
    toValue,
} from '@/lib/time-input-text';

// Karakterisasi (06-testing.md §Refaktor tanpa perubahan perilaku): fungsi-fungsi ini dipindah dari `components/time-input.tsx` tanpa mengubah
// perilaku. Perilaku sebelum dan sesudah pemindahan dijaga `components/time-input.test.tsx`; berkas ini adalah test karakterisasi fungsi yang
// dipindah, jadi bukan bukti merah → hijau. Harapannya diambil dari design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di
// formulir), D-766, dan D-767, bukan dari keluaran kode.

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
            expect(toTyped(raw, caret, '', 'insertText')).toEqual({
                text,
                caret: expectedCaret,
            });
        },
    );

    it('angka jam kedua di depan titik memindahkan kursor ke belakang titik: "0|.30" + 9 menjadi "09.|30"', () => {
        expect(toTyped('09.30', 2, '0.30', 'insertText')).toEqual({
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
            expect(toTyped(raw, raw.length, '', '')).toEqual({ text, caret });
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
                toTyped(raw, caret, previous, 'deleteContentBackward'),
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
                toTyped(raw, caret, previous, 'deleteContentBackward'),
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
            expect(
                toTyped(raw, caret, previous, 'deleteContentForward'),
            ).toEqual({ text: previous, caret });
        },
    );

    it('Delete di depan angka biasa menghapus angka itu', () => {
        expect(toTyped('08.0', 3, '08.30', 'deleteContentForward')).toEqual({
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
                toTyped(raw, caret, previous, 'deleteContentBackward'),
            ).toEqual({ text, caret: expectedCaret });
        },
    );
});

// D-768 (keputusan orchestrator 17 Des 2026 dalam aturan D-766): teks berhuruf yang masuk sekaligus atau yang menyunting teks berhuruf tidak
// disaring menjadi jam lain. Harapan dari design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir), D-768.
describe('toTyped: karakter selain angka, titik, dan titik dua (D-768)', () => {
    // Teks yang memuat karakter lain dipakai apa adanya bila teks semula juga begitu; teks tanpa karakter lain dirapikan.
    it.each([
        ['2:30 PM', '2:30 PM'],
        ['14.30 pagi', '14.30 pagi'],
        ['08.30 ', '08.30 '],
        ['14:30', '14.30'],
        ['08.30', '08.30'],
        ['830', '08.30'],
        ['', ''],
    ])('teks "%s" tampil "%s"', (text, shown) => {
        expect(
            toTyped(text, text.length, text, 'deleteContentBackward').text,
        ).toBe(shown);
    });
});

describe('toTyped: tempelan berhuruf (D-768)', () => {
    it.each([
        ['insertFromPaste'],
        ['insertFromDrop'],
        ['insertReplacementText'],
    ])(
        '%s yang memuat huruf tampil apa adanya, tidak disaring',
        (inputType) => {
            expect(toTyped('2:30 PM', 7, '', inputType)).toEqual({
                text: '2:30 PM',
                caret: 7,
            });
            expect(toTyped('14.30 pagi', 10, '', inputType)).toEqual({
                text: '14.30 pagi',
                caret: 10,
            });
            expect(toTyped('02:30 PM', 8, '', inputType)).toEqual({
                text: '02:30 PM',
                caret: 8,
            });
        },
    );

    it.each([
        ['14:30', 5, '14.30', 5],
        ['08.30', 5, '08.30', 5],
        ['830', 3, '08.30', 5],
    ])(
        'tempelan "%s" tanpa huruf tetap dirapikan seperti sekarang menjadi "%s"',
        (raw, caret, text, expectedCaret) => {
            expect(toTyped(raw, caret, '', 'insertFromPaste')).toEqual({
                text,
                caret: expectedCaret,
            });
        },
    );

    it('huruf yang diketik satu per satu tetap diabaikan', () => {
        expect(toTyped('1a', 2, '1', 'insertText')).toEqual({
            text: '1',
            caret: 1,
        });
    });

    it.each([
        ['02:30 PM', '02:30 PM'],
        ['08.00-12.00', '08.00-12.00'],
        ['0a8-3 0', '0a8-3 0'],
    ])(
        'perubahan sekaligus tanpa inputType (skrip, ekstensi, pengelola isian) "%s" tampil apa adanya, tidak disaring',
        (raw, text) => {
            expect(toTyped(raw, raw.length, '', '')).toEqual({
                text,
                caret: raw.length,
            });
        },
    );

    it('perubahan sekaligus tanpa inputType yang tanpa huruf tetap dirapikan: "14:30" menjadi "14.30"', () => {
        expect(toTyped('14:30', 5, '', '')).toEqual({
            text: '14.30',
            caret: 5,
        });
    });
});

describe('toTyped: menyunting teks berhuruf (D-768)', () => {
    it.each([
        ['2:30 P', 6, '2:30 PM'],
        ['2:30 ', 5, '2:30 P'],
        [':30 PM', 0, '2:30 PM'],
    ])(
        'Backspace pada teks berhuruf (raw "%s", kursor %i, teks semula "%s") dipakai apa adanya, tidak disaring menjadi jam',
        (raw, caret, previous) => {
            expect(
                toTyped(raw, caret, previous, 'deleteContentBackward'),
            ).toEqual({ text: raw, caret });
        },
    );

    it('Delete pada teks berhuruf dipakai apa adanya', () => {
        expect(toTyped('2:30 M', 5, '2:30 PM', 'deleteContentForward')).toEqual(
            { text: '2:30 M', caret: 5 },
        );
    });

    it('huruf yang diketik di teks yang sudah berhuruf juga dipakai apa adanya', () => {
        expect(toTyped('2:30 PMx', 8, '2:30 PM', 'insertText')).toEqual({
            text: '2:30 PMx',
            caret: 8,
        });
    });

    it('begitu huruf habis karena dihapus petugas, teks diproses seperti biasa', () => {
        expect(toTyped('2:30', 4, '2:30 P', 'deleteContentBackward')).toEqual({
            text: '2.30',
            caret: 4,
        });
    });

    it('seleksi semua teks berhuruf diganti satu angka diproses seperti biasa', () => {
        expect(toTyped('8', 1, '2:30 PM', 'insertText')).toEqual({
            text: '08.',
            caret: 3,
        });
    });
});

describe('effectiveInputType (D-768)', () => {
    it.each([
        ['insertText', '2:30 PM', 'insertFromPaste'],
        ['insertText', '09:00', 'insertFromPaste'],
        ['insertText', '1', 'insertText'],
        ['insertText', 'a', 'insertText'],
        ['insertText', null, 'insertFromPaste'],
        ['insertFromPaste', '2:30 PM', 'insertFromPaste'],
        ['deleteContentBackward', null, 'deleteContentBackward'],
        ['', null, ''],
    ])(
        'jenis "%s" dengan data "%s" dibaca sebagai "%s"',
        (inputType, data, expected) => {
            expect(effectiveInputType(inputType, data, '', '')).toBe(expected);
        },
    );

    it.each([
        ['insertCompositionText', '0', '0', '', 'insertText'],
        ['insertCompositionText', '0830', '08.3', '08.', 'insertText'],
        [
            'insertCompositionText',
            '02:30 PM',
            '02:30 PM',
            '',
            'insertCompositionText',
        ],
        ['insertCompositionText', '08', '08', '08.', 'insertCompositionText'],
        [
            'insertCompositionText',
            '08.',
            '08.',
            '08.30',
            'insertCompositionText',
        ],
        ['historyUndo', null, '12:15 AM', '', 'historyUndo'],
        ['historyRedo', null, '12:15 AM', '', 'historyRedo'],
        ['insertFromYank', 'abc', 'abc', '', 'insertFromYank'],
    ])(
        'jenis "%s" dengan data "%s", teks baru "%s", dan teks semula "%s" dibaca sebagai "%s"',
        (inputType, data, raw, previous, expected) => {
            expect(effectiveInputType(inputType, data, raw, previous)).toBe(
                expected,
            );
        },
    );

    it('satu karakter dihitung per code point: satu emoji adalah ketikan, dua code point bukan', () => {
        expect(effectiveInputType('insertText', '😀', '😀', '')).toBe(
            'insertText',
        );
        expect(effectiveInputType('insertText', '🇮🇩', '🇮🇩', '')).toBe(
            'insertFromPaste',
        );
    });
});

describe('toTyped: batas empat angka ditegakkan di kode, bukan atribut maxLength (D-768)', () => {
    it.each([
        ['08.301', 6, '08.30', 5],
        ['018.30', 2, '08.30', 1],
        ['1.3005', 6, '1.300', 5],
        ['08.30a', 6, '08.30', 5],
    ])(
        'ketikan yang membuat angka lebih dari empat (raw "%s", kursor %i, teks semula "%s") diabaikan: teks tetap, kursor kembali ke kursor %i',
        (raw, caret, previous, expectedCaret) => {
            expect(toTyped(raw, caret, previous, 'insertText')).toEqual({
                text: previous,
                caret: expectedCaret,
            });
        },
    );

    it('ketikan dengan empat angka atau kurang tetap diterima', () => {
        expect(toTyped('1.305', 5, '1.30', 'insertText')).toEqual({
            text: '1.305',
            caret: 5,
        });
        expect(toTyped('1.3.0', 5, '1.3.', 'insertText')).toEqual({
            text: '1.3.0',
            caret: 5,
        });
    });

    it.each([
        ['14:30:00', 8, '14.30', 5],
        ['14.30.00', 8, '14.30.00', 8],
        ['8:30:15', 7, '08.30', 5],
    ])(
        'tempelan jam dengan detik "%s" menjadi "%s"',
        (raw, caret, text, expectedCaret) => {
            expect(toTyped(raw, caret, '', 'insertFromPaste')).toEqual({
                text,
                caret: expectedCaret,
            });
        },
    );

    it.each([['08.00-12.00'], ['08.00:12.00'], ['08305'], ['1430:00:00']])(
        'teks sekaligus "%s" dengan lebih dari empat angka tampil apa adanya, tidak dipotong menjadi jam',
        (raw) => {
            for (const inputType of [
                'insertFromPaste',
                'insertFromDrop',
                'insertReplacementText',
            ]) {
                expect(toTyped(raw, raw.length, '', inputType)).toEqual({
                    text: raw,
                    caret: raw.length,
                });
            }
        },
    );
});

describe('toTyped: spasi di tepi teks sekaligus dibuang (D-768)', () => {
    it.each([
        ['insertFromPaste'],
        ['insertFromDrop'],
        ['insertReplacementText'],
        [''],
    ])(
        '%s: spasi putih di awal dan akhir dibuang sebelum aturan lain',
        (inputType) => {
            for (const raw of [
                ' 14:30',
                '14:30 ',
                '14:30\n',
                '\t14:30\r\n',
                '\u00a014:30\u00a0',
            ]) {
                expect(toTyped(raw, raw.length, '', inputType)).toEqual({
                    text: '14.30',
                    caret: 5,
                });
            }
        },
    );

    it('teks berhuruf tetap ditolak dan hanya tepinya dirapikan: " 2:30 PM " menjadi "2:30 PM"', () => {
        expect(toTyped(' 2:30 PM ', 9, '', 'insertFromPaste')).toEqual({
            text: '2:30 PM',
            caret: 7,
        });
    });

    it.each([
        ['08 14 .30', 6, '08.30'],
        [' 014.30', 7, '14.30'],
        ['08. 30 ', 7, '08.'],
    ])(
        'tempelan berspasi di tengah teks yang ada (raw "%s", kursor %i, teks semula "%s") tidak menjadi jam lain',
        (raw, caret, previous) => {
            const { text } = toTyped(raw, caret, previous, 'insertFromPaste');

            expect(toValue(text)).not.toMatch(/^\d\d:\d\d$/);
            expect(text).toBe(raw.trim());
        },
    );

    it('spasi yang diketik tetap diabaikan dan tidak membuang apa pun', () => {
        expect(toTyped('08.30 ', 6, '08.30', 'insertText')).toEqual({
            text: '08.30',
            caret: 5,
        });
    });
});

// D-768, temuan peninjau 6: yang disaring hanya ketikan satu karakter; semua jenis ubahan lain adalah teks sekaligus. Harapan dari
// design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir), D-768.
describe('toTyped: jenis ubahan selain ketikan dan penghapusan adalah teks sekaligus (D-768)', () => {
    it.each([
        ['historyUndo'],
        ['historyRedo'],
        ['insertCompositionText'],
        ['insertFromComposition'],
        ['insertFromYank'],
        ['jenisTakDikenal'],
        [''],
    ])('%s yang memuat huruf tampil apa adanya', (inputType) => {
        for (const text of ['12:15 AM', '2:30 PM', '02:30 PM']) {
            expect(toTyped(text, text.length, '', inputType)).toEqual({
                text,
                caret: text.length,
            });
        }
    });

    it.each([['historyUndo'], ['historyRedo']])(
        '%s yang mengembalikan "08.30" tampil "08.30" dan keluar 08:30',
        (inputType) => {
            const { text } = toTyped('08.30', 5, '', inputType);

            expect(text).toBe('08.30');
            expect(toValue(text)).toBe('08:30');
        },
    );

    it('insertText tanpa data atau berdata lebih dari satu karakter lewat effectiveInputType menjadi teks sekaligus yang tampil apa adanya', () => {
        for (const data of [null, '02:30 PM']) {
            const inputType = effectiveInputType(
                'insertText',
                data,
                '02:30 PM',
                '',
            );

            expect(toTyped('02:30 PM', 8, '', inputType)).toEqual({
                text: '02:30 PM',
                caret: 8,
            });
        }
    });

    it('komposisi karakter demi karakter "0", "8", "3", "0", "1" menjadi "08.30" dan angka kelima diabaikan', () => {
        let text = '';

        for (const character of ['0', '8', '3', '0', '1']) {
            const raw = text + character;
            const inputType = effectiveInputType(
                'insertCompositionText',
                raw,
                raw,
                text,
            );

            text = toTyped(raw, raw.length, text, inputType).text;
        }

        expect(text).toBe('08.30');
        expect(toValue(text)).toBe('08:30');
    });

    it('komposisi karakter demi karakter "1", "a", "4" menjadi "14."', () => {
        let text = '';

        for (const character of ['1', 'a', '4']) {
            const raw = text + character;
            const inputType = effectiveInputType(
                'insertCompositionText',
                raw,
                raw,
                text,
            );

            text = toTyped(raw, raw.length, text, inputType).text;
        }

        expect(text).toBe('14.');
    });
});

describe('toTyped: ketikan satu karakter yang ditolak mengembalikan teks dan kursor semula (D-768)', () => {
    it.each([
        ['08.30.', 6, '08.30', 5],
        ['08.30:', 6, '08.30', 5],
        ['08.:30', 4, '08.30', 3],
    ])(
        'pemisah kedua pada isian berisi empat angka (raw "%s", kursor %i, teks semula "%s") diabaikan, kursor kembali ke %i',
        (raw, caret, previous, expectedCaret) => {
            expect(toTyped(raw, caret, previous, 'insertText')).toEqual({
                text: previous,
                caret: expectedCaret,
            });
        },
    );

    it('mengetik "14:30:00" per karakter menghasilkan "14.30"', () => {
        let text = '';
        let caret = 0;

        for (const character of '14:30:00') {
            const raw = text.slice(0, caret) + character + text.slice(caret);

            ({ text, caret } = toTyped(raw, caret + 1, text, 'insertText'));
        }

        expect(text).toBe('14.30');
        expect(toValue(text)).toBe('14:30');
    });

    it.each([
        ['08a.30', 3, '08.30', 2],
        ['08 .30', 3, '08.30', 2],
        ['08.30a', 6, '08.30', 5],
        ['08-.30', 3, '08.30', 2],
    ])(
        'huruf, spasi, atau simbol yang tidak menggantikan seleksi (raw "%s", kursor %i, teks semula "%s") diabaikan, kursor kembali ke %i',
        (raw, caret, previous, expectedCaret) => {
            expect(toTyped(raw, caret, previous, 'insertText')).toEqual({
                text: previous,
                caret: expectedCaret,
            });
        },
    );

    it('huruf yang menggantikan seleksi tetap seperti sekarang: seleksi hilang dan huruf dibuang', () => {
        expect(toTyped('8a', 2, '08.30', 'insertText')).toEqual({
            text: '08.',
            caret: 3,
        });
    });

    it('isian yang sudah memuat huruf diperiksa lebih dulu: mengetik di teks itu dipakai apa adanya, bukan ditolak', () => {
        expect(toTyped('2:30 PMx', 8, '2:30 PM', 'insertText')).toEqual({
            text: '2:30 PMx',
            caret: 8,
        });
        expect(toTyped('2:3a0 PM', 4, '2:30 PM', 'insertText')).toEqual({
            text: '2:3a0 PM',
            caret: 4,
        });
        expect(toTyped('2:30 PM.', 8, '2:30 PM', 'insertText')).toEqual({
            text: '2:30 PM.',
            caret: 8,
        });
    });
});

describe('toTyped: jam berdetik hanya dengan titik dua di kedua pemisah dan detik 00–59 (D-768)', () => {
    it.each([
        ['14:30:00', '14.30'],
        ['8:30:15', '08.30'],
        ['14:30:59', '14.30'],
    ])('tempel "%s" menjadi "%s"', (raw, text) => {
        expect(toTyped(raw, raw.length, '', 'insertFromPaste').text).toBe(text);
    });

    it.each([
        ['17.12.36'],
        ['14.30.00'],
        ['14:30:75'],
        ['14:30:60'],
        ['14.30:00'],
        ['14:30.00'],
    ])('tempel "%s" tampil apa adanya dan bukan jam sah', (raw) => {
        const { text } = toTyped(raw, raw.length, '', 'insertFromPaste');

        expect(text).toBe(raw);
        expect(toValue(text)).not.toMatch(/^\d\d:\d\d$/);
    });

    it('":15" ditempel di akhir "08.30" dan "14:" ditempel di depannya tampil apa adanya', () => {
        expect(toTyped('08.30:15', 8, '08.30', 'insertFromPaste')).toEqual({
            text: '08.30:15',
            caret: 8,
        });
        expect(toTyped('14:08.30', 3, '08.30', 'insertFromPaste')).toEqual({
            text: '14:08.30',
            caret: 3,
        });
    });
});

// D-768, temuan peninjau 7: teks urungkan dan ulangi yang hanya angka tampil apa adanya (riwayat peramban bisa mengirim "1414" untuk "14.30");
// komposisi hanya dianggap ketikan bila teks baru = teks lama + tepat satu karakter; emoji yang ditolak tidak menggeser kursor. Harapan dari
// design/04-components/01-buttons-forms.md §9 (Isian tanggal dan jam di formulir), D-768.
describe('toTyped: urungkan dan ulangi yang hanya angka tampil apa adanya (D-768)', () => {
    it.each([['historyUndo'], ['historyRedo']])(
        '%s: teks angka saja tidak diberi titik dan nol, dan bukan jam sah',
        (inputType) => {
            for (const [raw, caret, text, expectedCaret] of [
                ['1414', 4, '1414', 4],
                ['0808', 4, '0808', 4],
                ['830', 3, '830', 3],
                ['14', 2, '14', 2],
                [' 1414', 5, '1414', 4],
                ['1414\n', 5, '1414', 4],
            ] as const) {
                const typed = toTyped(raw, caret, '', inputType);

                expect(typed).toEqual({ text, caret: expectedCaret });
                expect(toValue(typed.text)).not.toMatch(/^\d\d:\d\d$/);
            }
        },
    );

    it.each([['historyUndo'], ['historyRedo']])(
        '%s: teks berpemisah atau berhuruf tetap seperti sebelumnya ("08.30" tetap 08:30, "14:30" menjadi "14.30", "2:30 PM" apa adanya)',
        (inputType) => {
            expect(toTyped('08.30', 5, '', inputType)).toEqual({
                text: '08.30',
                caret: 5,
            });
            expect(toTyped('14:30', 5, '', inputType)).toEqual({
                text: '14.30',
                caret: 5,
            });
            expect(toTyped('2:30 PM', 7, '', inputType)).toEqual({
                text: '2:30 PM',
                caret: 7,
            });
            expect(toTyped('', 0, '14.30', inputType)).toEqual({
                text: '',
                caret: 0,
            });
        },
    );

    it('tempelan angka saja tetap dirapikan: "830" menjadi "08.30"', () => {
        expect(toTyped('830', 3, '', 'insertFromPaste')).toEqual({
            text: '08.30',
            caret: 5,
        });
    });
});

describe('effectiveInputType: komposisi satu karakter harus teks lama ditambah tepat satu karakter (D-768)', () => {
    it.each([
        ['2:30PM', '08.30', 'insertCompositionText'],
        ['14:30x', '08.30', 'insertCompositionText'],
        ['08.31', '08.30', 'insertCompositionText'],
        ['0830', '830', 'insertText'],
        ['08.30', '0.30', 'insertText'],
        ['08.3', '08.', 'insertText'],
        ['0', '', 'insertText'],
    ])(
        'komposisi "%s" pada teks semula "%s" dibaca sebagai "%s"',
        (raw, previous, expected) => {
            expect(
                effectiveInputType('insertCompositionText', raw, raw, previous),
            ).toBe(expected);
        },
    );

    it('komposisi "2:30PM" pada isian "08.30" tampil "2:30PM", bukan tetap "08.30"', () => {
        const inputType = effectiveInputType(
            'insertCompositionText',
            '2:30PM',
            '2:30PM',
            '08.30',
        );

        expect(toTyped('2:30PM', 6, '08.30', inputType)).toEqual({
            text: '2:30PM',
            caret: 6,
        });
    });

    it('komposisi karakter demi karakter "0", "8", "3", "0" menjadi "08.30"', () => {
        let text = '';

        for (const character of ['0', '8', '3', '0']) {
            const raw = text + character;
            const inputType = effectiveInputType(
                'insertCompositionText',
                raw,
                raw,
                text,
            );

            text = toTyped(raw, raw.length, text, inputType).text;
        }

        expect(text).toBe('08.30');
    });
});

describe('toTyped: emoji yang ditolak mengembalikan kursor sepanjang emoji itu (D-768)', () => {
    it.each([
        ['08\u{1F600}.30', 4, 2],
        ['\u{1F600}08.30', 2, 0],
        ['08.3\u{1F600}0', 6, 4],
        ['08.30\u{1F600}', 7, 5],
    ])(
        'emoji diketik (raw "%s", kursor %i) di "08.30": teks tetap dan kursor kembali ke %i',
        (raw, caret, expectedCaret) => {
            expect(toTyped(raw, caret, '08.30', 'insertText')).toEqual({
                text: '08.30',
                caret: expectedCaret,
            });
        },
    );
});
