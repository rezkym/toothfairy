import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterAll,
    afterEach,
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { MedicalRecordForm } from '@/components/visits/medical-record-form';
import {
    medicalRecordFields,
    staffMedicalRecord,
    treatmentOptions,
} from '@/test-support/visits/staff-visit-fixture';

type SavedPage = { flash: { saved_version?: Record<string, unknown> } };
type FormCallbacks = {
    transform?: (data: Record<string, unknown>) => Record<string, unknown>;
    onStart?: () => void;
    onSuccess?: (page: SavedPage) => void;
};

const { post, visit, form } = vi.hoisted(() => ({
    post: vi.fn(),
    visit: vi.fn(),
    form: {
        callbacks: {} as FormCallbacks,
        errors: {} as Record<string, string>,
    },
}));

vi.mock('@inertiajs/react', () => ({
    router: { post, visit },
    Form: ({
        children,
        options: _options,
        transform,
        onStart,
        onSuccess,
        ...props
    }: FormCallbacks & {
        children: (state: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        options?: unknown;
    }) => {
        form.callbacks = { transform, onStart, onSuccess };

        return (
            <form {...props}>
                {children({ processing: false, errors: form.errors })}
            </form>
        );
    },
}));

// Harapan: domains/06-clinical-records/ui.md §2.1 baris `staff/visits/show` ("Dokter/delegasi: Simpan. Asisten tanpa delegasi: Ajukan perubahan"),
// design/04-components/01-buttons-forms.md §11 (satu tombol utama), kontrak D-175/D-176 (POST `staff.visits.medical-record.change-requests.store` body
// `{proposed_values, reason}`; `can.update_medical_record` dan `can.request_change` bisa sama-sama true), D-177 a1/a2
// (asisten tanpa delegasi: form + "Ajukan perubahan" utama → dialog alasan, body hanya field yang berubah, tanpa
// perubahan → alert danger teks lang "Tidak ada perubahan catatan medis yang diajukan." tanpa dialog, sukses → form
// kembali ke catatan aktif; asisten berdelegasi: "Simpan" utama + "Ajukan perubahan" outline). D-167: asisten membaca
// catatan internal.
// Popover dan cmdk (MultiCombobox) memakai API yang tidak ada di jsdom.
beforeAll(() => {
    HTMLElement.prototype.scrollIntoView = () => {};
});

afterAll(() => {
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollIntoView');
});

beforeEach(() => {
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
    vi.unstubAllGlobals();
    cleanup();
    post.mockReset();
    visit.mockReset();
    form.errors = {};
});

function renderForm(canSave: boolean, canRequestChange: boolean) {
    return render(
        <MedicalRecordForm
            visitId={12}
            patientName="Siti Aminah"
            fields={medicalRecordFields()}
            medicalRecord={staffMedicalRecord()}
            treatmentOptions={treatmentOptions()}
            canSave={canSave}
            canRequestChange={canRequestChange}
        />,
    );
}

function textarea(id: string): HTMLTextAreaElement {
    return document.getElementById(id) as HTMLTextAreaElement;
}

describe('MedicalRecordForm (D-168, D-177)', () => {
    it('dokter: hanya "Simpan", tanpa "Ajukan perubahan"', () => {
        renderForm(true, false);

        expect(screen.getByRole('button', { name: 'Simpan' })).not.toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Ajukan perubahan' }),
        ).toBeNull();
    });

    it('asisten berdelegasi: "Simpan" utama + "Ajukan perubahan" outline sekunder', () => {
        renderForm(true, true);

        const save = screen.getByRole('button', { name: 'Simpan' });
        const request = screen.getByRole('button', {
            name: 'Ajukan perubahan',
        });
        expect(save.getAttribute('type')).toBe('submit');
        expect(request.getAttribute('type')).toBe('button');
        expect(request.className).toContain('border');
        expect(request.getAttribute('data-variant')).not.toBe('default');
    });

    it('asisten tanpa delegasi: isian terisi catatan aktif termasuk catatan internal, satu tombol utama "Ajukan perubahan", tanpa "Simpan"', () => {
        renderForm(false, true);

        expect(textarea('complaint').value).toBe('Gigi geraham kiri nyeri');
        expect(textarea('internal_note').value).toBe('Catatan privat fiktif');
        expect(textarea('findings').value).toBe('');
        expect(screen.queryByRole('button', { name: 'Simpan' })).toBeNull();
        const request = screen.getByRole('button', {
            name: 'Ajukan perubahan',
        });
        expect(request.getAttribute('type')).toBe('submit');
        expect(request.getAttribute('data-variant')).toBe('default');
    });

    it('tanpa perubahan: alert danger teks lang, dialog tidak dibuka, tidak ada POST', () => {
        renderForm(false, true);

        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );

        const alert = document.querySelector(
            '[data-test="request-change-empty"]',
        );
        expect(alert?.textContent).toBe(
            'Tidak ada perubahan catatan medis yang diajukan.',
        );
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(screen.queryByRole('dialog')).toBeNull();
        expect(post).not.toHaveBeenCalled();
    });

    it('ada perubahan: dialog memuat chip field yang berubah saja; kirim body hanya field berubah + alasan; sukses → form kembali ke catatan aktif', () => {
        renderForm(false, true);

        fireEvent.change(textarea('complaint'), {
            target: { value: 'Gigi nyeri saat minum dingin' },
        });
        fireEvent.change(textarea('internal_note'), {
            target: { value: '' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );

        const dialog = screen.getByRole('dialog', {
            name: 'Ajukan perubahan catatan medis Siti Aminah?',
        });
        expect(
            [
                ...dialog.querySelectorAll(
                    '[data-test="request-change-fields"] [data-slot="badge"]',
                ),
            ].map((chip) => chip.textContent),
        ).toEqual(['Keluhan', 'Catatan internal']);

        fireEvent.change(screen.getByLabelText('Alasan perubahan'), {
            target: { value: 'Pasien menyebut keluhan tambahan.' },
        });
        fireEvent.click(
            dialog.querySelector<HTMLButtonElement>(
                '[data-test="confirm-request-change-button"]',
            )!,
        );

        expect(post.mock.calls[0][0]).toBe(
            '/staff/visits/12/medical-record/change-requests',
        );
        expect(post.mock.calls[0][1]).toEqual({
            proposed_values: {
                complaint: 'Gigi nyeri saat minum dingin',
                internal_note: '',
            },
            reason: 'Pasien menyebut keluhan tambahan.',
        });

        act(() => {
            post.mock.calls[0][2].onSuccess();
        });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(textarea('complaint').value).toBe('Gigi geraham kiri nyeri');
        expect(textarea('internal_note').value).toBe('Catatan privat fiktif');
    });

    it('asisten berdelegasi: "Ajukan perubahan" membuka dialog dari isian form yang sama', () => {
        renderForm(true, true);

        fireEvent.change(textarea('internal_note'), {
            target: { value: 'Catatan baru' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );

        expect(
            [
                ...document.querySelectorAll(
                    '[data-test="request-change-fields"] [data-slot="badge"]',
                ),
            ].map((chip) => chip.textContent),
        ).toEqual(['Catatan internal']);
    });
});

const VERSION_CONFLICT =
    'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';
const UNCERTAIN =
    'Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya.';

// Harapan: domains/06-clinical-records/spec.md §4.18, backend.md §3.5, ui.md §2.1 (D-985): versi dipegang dari saat layar
// dibuka, diganti hanya dari `saved_version` simpanan sendiri; ditolak atau belum pasti → pesan dengan "Muat ulang".
describe('MedicalRecordForm: versi yang dipegang (PK-40, D-985)', () => {
    const element = (medicalRecord = staffMedicalRecord()) => (
        <MedicalRecordForm
            visitId={12}
            patientName="Siti Aminah"
            fields={medicalRecordFields()}
            medicalRecord={medicalRecord}
            treatmentOptions={treatmentOptions()}
            canSave
            canRequestChange
        />
    );
    const sentVersion = () =>
        form.callbacks.transform?.({ complaint: 'x' }).base_version;
    const savedPage = (version: number): SavedPage => ({
        flash: {
            saved_version: {
                kind: 'medical_record',
                visit_id: 12,
                tooth_number: null,
                follow_up_id: null,
                version,
            },
        },
    });
    const latest = () =>
        staffMedicalRecord({
            version: 5,
            complaint: 'Diubah dokter',
            diagnosis: 'Pulpitis',
        });
    const alert = () =>
        document.querySelector<HTMLElement>(
            '[data-test="medical-record-conflict"]',
        );

    it('mengirim versi saat layar dibuka; 0 bila catatan belum ada', () => {
        const view = render(element());

        expect(sentVersion()).toBe(1);
        expect(form.callbacks.transform?.({ complaint: 'x' }).complaint).toBe(
            'x',
        );

        view.unmount();
        render(element(staffMedicalRecord({ version: null })));
        expect(sentVersion()).toBe(0);
    });

    it('ditolak lalu props berubah: versi lama tetap dikirim, isian yang diketik tidak ikut berubah, pesan di atas tombol dengan "Muat ulang"', () => {
        const view = render(element());
        fireEvent.change(textarea('complaint'), {
            target: { value: 'Ketikan asisten' },
        });
        act(() => {
            form.callbacks.onStart?.();
        });
        form.errors = { base_version: VERSION_CONFLICT };
        view.rerender(element(latest()));

        expect(sentVersion()).toBe(1);
        expect(textarea('complaint').value).toBe('Ketikan asisten');
        // Isian yang tidak disentuh mengikuti isi terbaru; simpan tetap ditolak karena versinya lama.
        expect(textarea('diagnosis').value).toBe('Pulpitis');
        expect(alert()?.textContent).toBe(`${VERSION_CONFLICT}Muat ulang`);
        expect(document.activeElement).toBe(alert());
        expect(
            alert()?.nextElementSibling?.querySelector(
                '[data-test="save-medical-record-button"]',
            ),
        ).not.toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }));
        expect(visit).toHaveBeenCalledWith(
            window.location.href,
            expect.objectContaining({
                preserveState: false,
                preserveScroll: true,
                replace: true,
            }),
        );
    });

    it('sukses memakai versi dari flash walau props berisi versi lebih baru', () => {
        const view = render(element());
        act(() => {
            form.callbacks.onSuccess?.(savedPage(2));
        });
        view.rerender(element(latest()));

        expect(sentVersion()).toBe(2);
        expect(alert()).toBeNull();
    });

    it('sukses tanpa saved_version yang cocok: pesan belum pasti dan versi lama', () => {
        render(element());
        act(() => {
            form.callbacks.onSuccess?.({ flash: {} });
        });

        expect(alert()?.textContent).toBe(`${UNCERTAIN}Muat ulang`);
        expect(sentVersion()).toBe(1);
    });

    it('sesudah "Ajukan perubahan" isi dan versi sama-sama terbaru', () => {
        const view = render(element());
        fireEvent.change(textarea('complaint'), {
            target: { value: 'Ketikan asisten' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Ajukan perubahan' }),
        );
        fireEvent.change(screen.getByLabelText('Alasan perubahan'), {
            target: { value: 'Keluhan tambahan.' },
        });
        fireEvent.click(
            document.querySelector<HTMLButtonElement>(
                '[data-test="confirm-request-change-button"]',
            )!,
        );
        view.rerender(element(latest()));
        act(() => {
            post.mock.calls[0][2].onSuccess();
        });

        expect(textarea('complaint').value).toBe('Diubah dokter');
        expect(sentVersion()).toBe(5);
    });
});

// Harapan: domains/06-clinical-records/spec.md §4.3 dan §4.5 (pilihan dibandingkan sebagai himpunan, tanpa kiriman =
// tidak berubah, `[]` melepas semua, pilihan terpilih boleh tetap walau nonaktif), ui.md §2.1 (D-1032), D-1025.
describe('MedicalRecordForm: bagian Tindakan (D-1032)', () => {
    const SCALING = { id: 4, name: 'Scaling' };
    const TAMBAL = { id: 7, name: 'Tambal gigi' };
    const record = (choices = [TAMBAL]) =>
        staffMedicalRecord({ treatment_choices: choices });
    const element = ({
        medicalRecord = record(),
        canSave = true,
        canRequestChange = true,
    } = {}) => (
        <MedicalRecordForm
            visitId={12}
            patientName="Siti Aminah"
            fields={medicalRecordFields()}
            medicalRecord={medicalRecord}
            treatmentOptions={treatmentOptions()}
            canSave={canSave}
            canRequestChange={canRequestChange}
        />
    );
    const trigger = () =>
        document.getElementById('treatment_ids') as HTMLButtonElement;
    const toggle = (name: string) => {
        if (screen.queryByRole('listbox') === null) {
            fireEvent.click(trigger());
        }

        fireEvent.click(screen.getByRole('option', { name }));
    };
    const release = (name: string) =>
        fireEvent.click(screen.getByRole('button', { name: `Lepas ${name}` }));
    const chosen = () => {
        const list = screen.queryByRole('list', {
            name: 'Tindakan terpilih',
            hidden: true,
        });

        return list
            ? within(list)
                  .getAllByRole('listitem', { hidden: true })
                  .map((item) => item.textContent)
            : [];
    };
    const payload = () => form.callbacks.transform!({ treatment: 'x' });
    const requestDialog = () => {
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Ajukan perubahan',
                hidden: true,
            }),
        );

        return document.querySelector<HTMLElement>(
            '[data-test="request-change-dialog"]',
        );
    };
    const chips = () =>
        [
            ...document.querySelectorAll(
                '[data-test="request-change-fields"] [data-slot="badge"]',
            ),
        ].map((chip) => chip.textContent);
    const submitRequest = () => {
        fireEvent.change(screen.getByLabelText('Alasan perubahan'), {
            target: { value: 'Tindakan tambahan.' },
        });
        fireEvent.click(
            document.querySelector<HTMLButtonElement>(
                '[data-test="confirm-request-change-button"]',
            )!,
        );
    };

    it('pilihan yang tidak disentuh tidak dikirim', () => {
        render(element());

        expect(chosen()).toEqual(['Tambal gigi']);
        expect('treatment_ids' in payload()).toBe(false);
        expect(payload().treatment).toBe('x');
    });

    it('pilihan yang disentuh dikirim sebagai angka menurut urutan dipilih', () => {
        render(element({ medicalRecord: record([]) }));

        toggle('Tambal gigi');
        toggle('Scaling');

        expect(payload().treatment_ids).toEqual([7, 4]);
    });

    it('semua dilepas dikirim sebagai daftar kosong', () => {
        render(element());

        release('Tambal gigi');

        expect(payload().treatment_ids).toEqual([]);
    });

    it('yang tidak disentuh mengikuti isi terbaru; yang disentuh tetap', () => {
        const view = render(element());

        view.rerender(element({ medicalRecord: record([SCALING]) }));
        expect(chosen()).toEqual(['Scaling']);

        toggle('Tambal sementara');
        view.rerender(element({ medicalRecord: record([TAMBAL]) }));
        expect(chosen()).toEqual(['Scaling', 'Tambal sementara']);
        expect(payload().treatment_ids).toEqual([4, 8]);
    });

    it('tindakan terpilih yang sudah nonaktif tetap tampil dan ikut dikirim bila pilihan disentuh', () => {
        render(
            element({
                medicalRecord: record([{ id: 99, name: 'Tindakan lama' }]),
            }),
        );

        expect(chosen()).toEqual(['Tindakan lama']);
        toggle('Scaling');
        expect(payload().treatment_ids).toEqual([99, 4]);
    });

    it('galat treatment_ids di bawah kotak pilihan dan fokus ke pemicunya, didahulukan dari catatan', () => {
        const view = render(element());
        form.errors = {
            treatment_ids: 'Tindakan Scaling sudah nonaktif.',
            treatment: 'Catatan tindakan harus berupa teks.',
        };
        view.rerender(element());

        expect(trigger().getAttribute('aria-invalid')).toBe('true');
        expect(trigger().getAttribute('aria-describedby')).toBe(
            'treatment_ids-error',
        );
        expect(
            document.getElementById('treatment_ids-error')?.textContent,
        ).toBe('Tindakan Scaling sudah nonaktif.');
        expect(textarea('treatment').getAttribute('aria-describedby')).toBe(
            'treatment-error',
        );
        expect(document.activeElement).toBe(trigger());
    });

    it('memilih tindakan saat masih ada galat tidak merebut fokus dari kotak cari', () => {
        const view = render(element());
        form.errors = { treatment_ids: 'Tindakan Scaling sudah nonaktif.' };
        view.rerender(element());

        fireEvent.click(trigger());
        const search = screen.getByRole('combobox', { name: 'Cari tindakan' });
        fireEvent.click(screen.getByRole('option', { name: 'Scaling' }));

        expect(document.activeElement).toBe(search);
    });

    it('ajukan pilihan saja: proposed_values hanya treatment_ids, chip "Tindakan"', () => {
        render(element({ canSave: false }));

        toggle('Scaling');
        expect(requestDialog()).not.toBeNull();
        expect(chips()).toEqual(['Tindakan']);
        submitRequest();

        expect(post.mock.calls[0][1].proposed_values).toEqual({
            treatment_ids: [7, 4],
        });
    });

    it('ajukan catatan saja: proposed_values hanya treatment', () => {
        render(element({ canSave: false }));

        fireEvent.change(textarea('treatment'), {
            target: { value: 'gigi 16' },
        });
        requestDialog();
        submitRequest();

        expect(post.mock.calls[0][1].proposed_values).toEqual({
            treatment: 'gigi 16',
        });
    });

    it('ajukan keduanya: satu chip "Tindakan"; sukses mengembalikan pilihan yang berlaku', () => {
        render(element({ canSave: false }));

        toggle('Scaling');
        fireEvent.change(textarea('treatment'), {
            target: { value: 'gigi 16' },
        });
        requestDialog();
        expect(chips()).toEqual(['Tindakan']);
        submitRequest();
        expect(post.mock.calls[0][1].proposed_values).toEqual({
            treatment: 'gigi 16',
            treatment_ids: [7, 4],
        });
        act(() => {
            post.mock.calls[0][2].onSuccess();
        });

        expect(chosen()).toEqual(['Tambal gigi']);
        expect(textarea('treatment').value).toBe('');
    });

    it('urutan berbeda bukan perubahan; peringatan hilang begitu pilihan diubah', () => {
        render(
            element({
                medicalRecord: record([TAMBAL, SCALING]),
                canSave: false,
            }),
        );

        release('Tambal gigi');
        toggle('Tambal gigi');
        expect(requestDialog()).toBeNull();
        const warning = () =>
            document.querySelector('[data-test="request-change-empty"]');
        expect(warning()).not.toBeNull();

        release('Scaling');
        expect(warning()).toBeNull();
    });
});
