import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import {
    draftEntry,
    staffOdontogram,
} from '@/components/odontogram/odontogram-fixture';
import { ToothConditionDialog } from '@/components/odontogram/tooth-condition-dialog';

// Harapan: design/04 §12 (klik gigi membuka dialog: pilih kondisi, permukaan `ToothSurface` atau "seluruh gigi",
// catatan), glossary §6.1 (label permukaan; null = seluruh gigi), PRD ODONTO-03/05, design/07 §2 ("Kembali"), D-178
// (pasangan gigi+permukaan unik), D-180 b (daftar entri gigi + "Ubah"/"Hapus entri", "Terapkan" hanya mengubah draf,
// hanya-baca tanpa form).
const onApply = vi.fn();
const onOpenChange = vi.fn();
const { conditions, surfaces } = staffOdontogram();

afterEach(() => {
    cleanup();
    onApply.mockReset();
    onOpenChange.mockReset();
});

beforeEach(() => {
    // jsdom tidak punya ResizeObserver yang dipakai Radix Tooltip (pola link-account-dialog.test).
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

/** Elemen `[data-test]` (konvensi proyek, bukan `data-testid`). */
function byTest(id: string, root: ParentNode = document): HTMLElement {
    const element = root.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function queryByTest(id: string): HTMLElement | null {
    return document.querySelector<HTMLElement>(`[data-test="${id}"]`);
}

function renderDialog(entries = [draftEntry()], editable = true) {
    return render(
        <ToothConditionDialog
            open
            toothNumber={36}
            entries={entries}
            conditions={conditions}
            surfaces={surfaces}
            editable={editable}
            onApply={onApply}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('ToothConditionDialog', () => {
    it('judul "Gigi 36", daftar entri gigi itu, isian Kondisi/Permukaan/Catatan', () => {
        renderDialog();

        expect(screen.getByRole('heading', { name: 'Gigi 36' })).toBeTruthy();
        expect(
            screen.getByText('Pilih kondisi, permukaan, dan catatan.'),
        ).toBeTruthy();
        expect(byTest('tooth-entry-occlusal').textContent).toContain(
            'Karies (berlubang) · Oklusal/Insisal',
        );
        expect(
            screen
                .getAllByRole('radio', { name: /./ })
                .filter((radio) => radio.getAttribute('name') === 'surface')
                .map((radio) => radio.closest('label')?.textContent),
        ).toEqual([
            'Seluruh gigi',
            'Mesial',
            'Distal',
            'Oklusal/Insisal',
            'Bukal/Labial',
            'Lingual/Palatal',
        ]);
        expect(
            screen.getByRole('radio', { name: 'CAR Karies (berlubang)' }),
        ).toBeTruthy();
        expect(screen.getByLabelText('Catatan')).toBeTruthy();
    });

    it('"Terapkan" menambah entri baru ke daftar gigi (draf), tanpa menyimpan ke server', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('radio', { name: 'TMB Tambalan' }));
        fireEvent.click(screen.getByRole('radio', { name: 'Mesial' }));
        fireEvent.change(screen.getByLabelText('Catatan'), {
            target: { value: 'Komposit' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));

        // Urutan kanonik D-178: permukaan menurut urutan enum (mesial sebelum oklusal).
        expect(onApply).toHaveBeenCalledWith(36, [
            draftEntry({
                surface: 'mesial',
                surface_label: 'Mesial',
                tooth_condition_id: 3,
                condition_label: 'Tambalan',
                note: 'Komposit',
            }),
            draftEntry(),
        ]);
    });

    it('permukaan yang sudah ada diganti (bukan duplikat); "Ubah" mengisi form dari entri', () => {
        renderDialog([draftEntry({ note: 'Lama' })]);
        fireEvent.click(screen.getByRole('button', { name: 'Ubah' }));

        expect(
            (screen.getByLabelText('Catatan') as HTMLTextAreaElement).value,
        ).toBe('Lama');
        expect(
            (
                screen.getByRole('radio', {
                    name: 'Oklusal/Insisal',
                }) as HTMLInputElement
            ).checked,
        ).toBe(true);

        fireEvent.click(screen.getByRole('radio', { name: 'TMB Tambalan' }));
        fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));

        expect(onApply).toHaveBeenCalledWith(36, [
            draftEntry({
                tooth_condition_id: 3,
                condition_label: 'Tambalan',
                note: 'Lama',
            }),
        ]);
    });

    it('"Hapus entri" mengeluarkan entri dari draf saat diterapkan; "Kembali" tanpa perubahan', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Hapus entri' }));
        expect(queryByTest('tooth-entry-occlusal')).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Terapkan' }));
        expect(onApply).toHaveBeenCalledWith(36, []);

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));
        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onApply).toHaveBeenCalledTimes(1);
    });

    it('hanya-baca: daftar entri + "Kembali", tanpa isian dan tanpa "Terapkan"', () => {
        renderDialog([draftEntry()], false);

        expect(byTest('tooth-entry-occlusal').textContent).toContain(
            'Karies (berlubang)',
        );
        expect(screen.queryByRole('radio')).toBeNull();
        expect(screen.queryByRole('button', { name: 'Terapkan' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Ubah' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).toBeTruthy();
    });

    it('gigi tanpa entri: teks kosong', () => {
        renderDialog([]);

        expect(
            screen.getByText('Belum ada kondisi gigi yang dicatat.'),
        ).toBeTruthy();
    });
});
