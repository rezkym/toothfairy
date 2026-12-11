import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { ToothConditionSheet } from '@/components/admin/tooth-condition-sheet';
import type { ToothCondition } from '@/components/admin/tooth-condition-sheet';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: state.errors })}</form>
    ),
}));

beforeEach(() => {
    state.errors = {};
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const CONDITION: ToothCondition = {
    id: 3,
    code: 'caries',
    label: 'Karies (berlubang)',
    symbol: 'KRS',
    color: '#D97706',
    is_active: true,
};

function renderSheet(condition: ToothCondition | null = null) {
    return render(
        <ToothConditionSheet
            condition={condition}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

function input(id: string): HTMLInputElement {
    return document.querySelector(`#${id}`) as HTMLInputElement;
}

function swatches(): number {
    return document.querySelectorAll(
        '[role="dialog"] [data-test="tooth-condition-swatch"]',
    ).length;
}

const WARNING =
    'Perubahan label dan simbol juga tampil pada catatan odontogram lama.';

// Harapan dipindah dari Browser (D-402): ODONTO-02, D-215 (teks sheet tambah/ubah: judul, label, bantuan, status aktif bawaan,
// Simpan + Kembali, Tutup, peringatan surut hanya saat ubah, nilai saat ini), pratinjau warna mengikuti isian, dan design/04-components/01-buttons-forms.md §5
// (galat di bawah field, `aria-invalid`, `aria-describedby`, fokus ke field galat pertama). Pesan galat Indonesia dari server:
// Feature `ToothConditionManagementTest`. Rupa piksel kotak warna (rgb terhitung) tetap di Browser.
describe('ToothConditionSheet tambah (ODONTO-02, D-215)', () => {
    it('judul, label, bantuan, status aktif bawaan, Simpan + Kembali, Tutup, tanpa peringatan surut', () => {
        renderSheet();

        expect(text('[data-slot="sheet-title"]')).toBe('Tambah kondisi');
        expect(text('label[for="label"]')).toBe('Label');
        expect(text('label[for="symbol"]')).toBe('Simbol (opsional)');
        expect(text('[role="dialog"]')).toContain(
            'Singkatan di grafik odontogram. Disarankan 3 huruf, maksimal 4.',
        );
        expect(input('symbol').getAttribute('maxlength')).toBe('4');
        expect(text('label[for="color"]')).toBe('Warna (opsional)');
        expect(text('[role="dialog"]')).toContain(
            'Contoh: #D97706. Kosongkan bila belum diatur.',
        );
        expect(text('label[for="is_active"]')).toBe('Kondisi aktif');
        expect(text('[role="dialog"]')).toContain(
            'Kondisi nonaktif tidak bisa dipilih untuk catatan baru. Catatan lama tetap tampil.',
        );
        expect(input('is_active').getAttribute('aria-checked')).toBe('true');
        expect(text('[data-test="save-tooth-condition-button"]')).toBe(
            'Simpan',
        );
        expect(text('[data-test="cancel-tooth-condition-button"]')).toBe(
            'Kembali',
        );
        expect(text('[role="dialog"] button .sr-only')).toBe('Tutup');
        expect(screen.queryByText(WARNING)).toBeNull();
    });

    it('label wajib: label "Label" tanpa "(opsional)"', () => {
        renderSheet();

        expect(text('label[for="label"]')).not.toContain('(opsional)');
    });

    it('pratinjau warna: tanpa isian tidak ada kotak, mengikuti isian sah, hilang bila nilai tidak sah', () => {
        renderSheet();
        expect(swatches()).toBe(0);

        fireEvent.change(input('color'), { target: { value: '#d97706' } });
        expect(swatches()).toBe(1);

        fireEvent.change(input('color'), { target: { value: 'merah' } });
        expect(swatches()).toBe(0);
    });
});

describe('ToothConditionSheet ubah (ODONTO-02, D-12, D-215)', () => {
    it('judul memuat label, peringatan surut, nilai saat ini, status aktif', () => {
        renderSheet(CONDITION);

        expect(text('[data-slot="sheet-title"]')).toBe(
            'Ubah kondisi Karies (berlubang)',
        );
        expect(screen.getByText(WARNING)).not.toBeNull();
        expect(input('label').value).toBe('Karies (berlubang)');
        expect(input('symbol').value).toBe('KRS');
        expect(input('color').value).toBe('#D97706');
        expect(input('is_active').getAttribute('aria-checked')).toBe('true');
        expect(swatches()).toBe(1);
    });

    it('kondisi nonaktif membuka sheet dengan kotak "Kondisi aktif" tidak tercentang; klik mengubah nilai terkirim', () => {
        renderSheet({ ...CONDITION, is_active: false });
        const hidden = document.querySelector(
            'input[type="hidden"][name="is_active"]',
        ) as HTMLInputElement;

        expect(input('is_active').getAttribute('aria-checked')).toBe('false');
        expect(hidden.value).toBe('0');

        fireEvent.click(input('is_active'));

        expect(input('is_active').getAttribute('aria-checked')).toBe('true');
        expect(hidden.value).toBe('1');
    });

    it('simbol dan warna kosong: isian kosong, tanpa kotak warna', () => {
        renderSheet({ ...CONDITION, symbol: null, color: null });

        expect(input('symbol').value).toBe('');
        expect(input('color').value).toBe('');
        expect(swatches()).toBe(0);
    });
});

describe('ToothConditionSheet galat (design/04-components/01-buttons-forms.md §5)', () => {
    it('galat di bawah field, aria-invalid, aria-describedby, fokus ke field galat pertama', () => {
        state.errors = {
            label: 'Label sudah dipakai kondisi lain.',
            color: 'Warna harus berformat #RRGGBB, contoh #D97706.',
        };
        renderSheet();

        expect(text('#label-error')).toBe('Label sudah dipakai kondisi lain.');
        expect(text('#color-error')).toBe(
            'Warna harus berformat #RRGGBB, contoh #D97706.',
        );
        expect(input('label').getAttribute('aria-invalid')).toBe('true');
        expect(input('label').getAttribute('aria-describedby')).toBe(
            'label-error',
        );
        expect(input('color').getAttribute('aria-invalid')).toBe('true');
        expect(input('color').getAttribute('aria-describedby')).toBe(
            'color-error',
        );
        expect(document.activeElement).toBe(input('label'));
    });

    it('hanya warna yang galat: fokus pindah ke Warna', () => {
        state.errors = { color: 'Warna harus berformat #RRGGBB.' };
        renderSheet();

        expect(document.activeElement).toBe(input('color'));
    });

    it('tanpa galat: field tidak ditandai invalid', () => {
        renderSheet();

        expect(input('label').getAttribute('aria-invalid')).toBeNull();
        expect(text('#label-error')).toBeUndefined();
    });
});
