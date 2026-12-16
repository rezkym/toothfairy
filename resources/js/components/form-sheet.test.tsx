import { cleanup, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    errorProps,
    FocusFirstError,
    focusTrigger,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const FIELDS = ['name', 'phone'];

function Fields({
    errors,
    processing = false,
}: {
    errors: Partial<Record<string, string>>;
    processing?: boolean;
}) {
    return (
        <>
            <input id="name" />
            <input id="phone" />
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
        </>
    );
}

// design/04-components/01-buttons-forms.md §5: setelah submit gagal, fokus pindah ke field error pertama (urutan tampilan).
describe('FocusFirstError', () => {
    it('memfokuskan field error pertama menurut urutan fields, bukan urutan error', () => {
        render(<Fields errors={{ phone: 'salah', name: 'salah' }} />);

        expect(document.activeElement?.id).toBe('name');
    });

    it('memfokuskan field berikutnya bila field pertama tanpa error', () => {
        render(<Fields errors={{ phone: 'salah' }} />);

        expect(document.activeElement?.id).toBe('phone');
    });

    it('tidak memindahkan fokus saat masih memproses atau tanpa error', () => {
        const { rerender } = render(
            <Fields errors={{ name: 'salah' }} processing />,
        );

        expect(document.activeElement).toBe(document.body);

        rerender(<Fields errors={{}} />);

        expect(document.activeElement).toBe(document.body);
    });
});

describe('errorProps', () => {
    it('menautkan aria-invalid dan aria-describedby ke pesan error saat ada error', () => {
        expect(errorProps({ name: 'wajib' }, 'name')).toEqual({
            'aria-invalid': true,
            'aria-describedby': 'name-error',
        });
        expect(errorProps({}, 'name')).toEqual({
            'aria-invalid': undefined,
            'aria-describedby': undefined,
        });
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; bantuan tidak hilang saat galat.
    it('tanpa galat dan tanpa bantuan: tanpa aria-describedby dan aria-invalid', () => {
        expect(errorProps({}, 'valid_days')).toEqual({
            'aria-invalid': undefined,
            'aria-describedby': undefined,
        });
    });

    it('tanpa galat dengan bantuan: hanya id bantuan, tanpa aria-invalid', () => {
        expect(errorProps({}, 'valid_days', 'valid_days-help')).toEqual({
            'aria-invalid': undefined,
            'aria-describedby': 'valid_days-help',
        });
    });

    it('dengan galat tanpa bantuan: hanya id galat', () => {
        expect(errorProps({ valid_days: 'salah' }, 'valid_days')).toEqual({
            'aria-invalid': true,
            'aria-describedby': 'valid_days-error',
        });
    });

    it('dengan galat dan bantuan: galat lalu bantuan', () => {
        expect(
            errorProps(
                { valid_days: 'salah' },
                'valid_days',
                'valid_days-help',
            ),
        ).toEqual({
            'aria-invalid': true,
            'aria-describedby': 'valid_days-error valid_days-help',
        });
    });

    it('beberapa id bantuan mempertahankan urutan, galat paling depan', () => {
        const helpIds = ['capacity-hint', 'capacity-max-help'];

        expect(
            errorProps({ capacity: 'salah' }, 'capacity', helpIds)[
                'aria-describedby'
            ],
        ).toBe('capacity-error capacity-hint capacity-max-help');
        expect(errorProps({}, 'capacity', helpIds)['aria-describedby']).toBe(
            'capacity-hint capacity-max-help',
        );
    });

    it('daftar bantuan kosong dihitung tanpa bantuan', () => {
        expect(errorProps({}, 'capacity', [])['aria-describedby']).toBe(
            undefined,
        );
    });
});

describe('SheetActions', () => {
    it('menampilkan Simpan dan Kembali dengan data-test dari pemanggil', () => {
        render(
            <FormSheet open onOpenChange={() => {}} title="Tambah contoh">
                <SheetActions
                    processing={false}
                    saveTestId="save-x"
                    cancelTestId="cancel-x"
                />
            </FormSheet>,
        );

        const save = screen.getByRole('button', { name: 'Simpan' });
        const cancel = screen.getByRole('button', { name: 'Kembali' });

        expect(save.getAttribute('data-test')).toBe('save-x');
        expect(cancel.getAttribute('data-test')).toBe('cancel-x');
        expect(save.hasAttribute('disabled')).toBe(false);
    });

    it('menonaktifkan Simpan saat memproses', () => {
        render(
            <FormSheet open onOpenChange={() => {}} title="Tambah contoh">
                <SheetActions
                    processing
                    saveTestId="save-x"
                    cancelTestId="cancel-x"
                />
            </FormSheet>,
        );

        // Saat memproses, spinner bernama "Loading" ikut ke nama tombol.
        expect(
            screen
                .getByRole('button', { name: /Simpan/ })
                .hasAttribute('disabled'),
        ).toBe(true);
    });
});

// design/04-components/05-overlays-feedback.md §2: sheet berjudul; deskripsi opsional.
describe('FormSheet', () => {
    it('menampilkan judul dan deskripsi di dalam dialog', () => {
        render(
            <FormSheet
                open
                onOpenChange={() => {}}
                title="Lengkapi identitas Siti"
                description="No. RM 000001"
            >
                <p>isi</p>
            </FormSheet>,
        );

        const dialog = screen.getByRole('dialog');

        expect(dialog.textContent).toContain('Lengkapi identitas Siti');
        expect(dialog.textContent).toContain('No. RM 000001');
        expect(dialog.textContent).toContain('isi');
    });

    it('tanpa deskripsi dialog tidak menautkan aria-describedby', () => {
        render(
            <FormSheet open onOpenChange={() => {}} title="Tambah contoh">
                <p>isi</p>
            </FormSheet>,
        );

        expect(
            screen.getByRole('dialog').hasAttribute('aria-describedby'),
        ).toBe(false);
    });

    it('tertutup tidak merender dialog', () => {
        render(
            <FormSheet
                open={false}
                onOpenChange={() => {}}
                title="Tambah contoh"
            >
                <p>isi</p>
            </FormSheet>,
        );

        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

// design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Fokus keyboard: sheet dibuka lewat state, jadi fokus dikembalikan manual ke pemicu.
describe('focusTrigger', () => {
    it('mencegah fokus otomatis Radix dan memfokuskan pemicu berdasarkan data-test', () => {
        render(<button data-test="add-x">Tambah</button>);

        const event = new Event('focus', { cancelable: true });

        focusTrigger(event, 'add-x');

        expect(event.defaultPrevented).toBe(true);
        expect(document.activeElement?.getAttribute('data-test')).toBe('add-x');
    });

    it('tidak error bila pemicu tidak ada', () => {
        const event = new Event('focus', { cancelable: true });

        expect(() => focusTrigger(event, 'tidak-ada')).not.toThrow();
        expect(event.defaultPrevented).toBe(true);
    });
});
