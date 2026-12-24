import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { TreatmentSheet } from '@/components/admin/treatment-sheet';
import type { Treatment } from '@/components/admin/treatment-sheet';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    Form: ({
        action,
        method,
        children,
    }: {
        action: string;
        method: string;
        children: (state: object) => ReactNode;
    }) => (
        <form action={action} method={method}>
            {children({ processing: false, errors: state.errors })}
        </form>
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

// Harapan: domains/06-clinical-records/ui.md §7.3 dan §7.4, backend.md §9.2 (isi permintaan).
const TIMUR = { id: 1, name: 'Cabang Timur' };
const BARAT = { id: 2, name: 'Cabang Barat' };
const OWN: Treatment = {
    id: 9,
    name: 'Paket scaling anak',
    origin: 'branch',
    branch: TIMUR,
    is_active: true,
    can_rename: true,
    can_update: true,
};
const BUILT_IN: Treatment = {
    id: 4,
    name: 'Scaling',
    origin: 'built_in',
    branch: null,
    is_active: true,
    can_rename: false,
    can_update: true,
};

function renderSheet(
    treatment: Treatment | null = null,
    createBranches: { id: number; name: string }[] = [],
) {
    render(
        <TreatmentSheet
            treatment={treatment}
            createBranches={createBranches}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function form(): HTMLFormElement {
    return document.querySelector('[role="dialog"] form')!;
}

function sent(): string[] {
    return [...new FormData(form()).keys()];
}

function text(selector: string): string | null | undefined {
    return document.querySelector(selector)?.textContent;
}

function field(id: string): HTMLElement | null {
    return document.getElementById(id);
}

describe('TreatmentSheet tambah', () => {
    it('tanpa pilihan cabang: judul, nama paling panjang 100, tanpa isian Cabang dan tanpa centang; kirim POST hanya nama', () => {
        renderSheet();

        expect(text('[data-slot="sheet-title"]')).toBe('Tambah tindakan');
        expect(text('label[for="name"]')).toBe('Nama tindakan');
        expect(field('name')?.getAttribute('maxlength')).toBe('100');
        expect(field('branch_id')).toBeNull();
        expect(field('is_active')).toBeNull();
        expect(sent()).toEqual(['name']);
        expect(form().getAttribute('action')).toBe('/admin/treatments');
        expect(form().getAttribute('method')).toBe('post');
        expect(text('[data-test="save-treatment-button"]')).toBe('Simpan');
        expect(text('[data-test="cancel-treatment-button"]')).toBe('Kembali');
    });

    it('satu cabang aktif: isian Cabang tidak tampil dan branch_id tidak dikirim', () => {
        renderSheet(null, [TIMUR]);

        expect(field('branch_id')).toBeNull();
        expect(sent()).toEqual(['name']);
    });

    it('dua cabang: isian Cabang tanpa pilihan awal, placeholder "Pilih cabang", ikut terkirim; tetap tanpa centang', () => {
        renderSheet(null, [TIMUR, BARAT]);

        expect(text('label[for="branch_id"]')).toBe('Cabang');
        expect(text('#branch_id')).toBe('Pilih cabang');
        expect(sent()).toEqual(['name', 'branch_id']);
        expect(new FormData(form()).get('branch_id')).toBe('');
        expect(field('is_active')).toBeNull();
    });
});

describe('TreatmentSheet ubah', () => {
    it('tindakan yang boleh diganti namanya: nama dan centang; PATCH tanpa branch_id dan code', () => {
        renderSheet(OWN, [TIMUR, BARAT]);

        expect(text('[data-slot="sheet-title"]')).toBe(
            'Ubah tindakan Paket scaling anak',
        );
        expect((field('name') as HTMLInputElement).value).toBe(
            'Paket scaling anak',
        );
        expect(field('name')?.hasAttribute('readonly')).toBe(false);
        expect(field('branch_id')).toBeNull();
        expect(text('label[for="is_active"]')).toBe('Tindakan aktif');
        expect(text('#is_active-help')).toBe(
            'Tindakan nonaktif tidak bisa dipilih lagi, tetapi tetap tampil di rekam medis yang sudah memakainya.',
        );
        expect(field('is_active')?.getAttribute('aria-describedby')).toBe(
            'is_active-help',
        );
        expect(sent()).toEqual(['name', 'is_active']);
        expect(new FormData(form()).get('is_active')).toBe('1');
        expect(form().getAttribute('action')).toBe(
            '/admin/treatments/9?_method=PATCH',
        );
        expect(form().getAttribute('method')).toBe('post');
    });

    it('tindakan nonaktif: centang kosong dan is_active terkirim 0', () => {
        renderSheet({ ...OWN, is_active: false });

        expect(field('is_active')?.getAttribute('aria-checked')).toBe('false');
        expect(new FormData(form()).get('is_active')).toBe('0');
    });

    it('bawaan: nama hanya-baca berbantuan dan tidak ikut terkirim', () => {
        renderSheet(BUILT_IN);
        const name = field('name') as HTMLInputElement;

        expect(name.value).toBe('Scaling');
        expect(name.readOnly).toBe(true);
        expect(name.hasAttribute('name')).toBe(false);
        expect(name.className).toContain('bg-muted');
        expect(name.getAttribute('aria-describedby')).toBe('name-help');
        expect(text('#name-help')).toBe(
            'Nama tindakan bawaan tidak bisa diganti.',
        );
        expect(sent()).toEqual(['is_active']);
    });

    it('tidak ada aksi hapus', () => {
        renderSheet(OWN);

        expect(text('[role="dialog"]')).not.toContain('Hapus');
    });
});

describe('TreatmentSheet galat (design/04-components/01-buttons-forms.md §5)', () => {
    it('galat nama terhubung dan fokus ke nama', () => {
        state.errors = {
            name: 'Nama ini sudah dipakai tindakan di Cabang Timur.',
        };
        renderSheet();

        expect(text('#name-error')).toBe(
            'Nama ini sudah dipakai tindakan di Cabang Timur.',
        );
        expect(field('name')?.getAttribute('aria-invalid')).toBe('true');
        expect(field('name')?.getAttribute('aria-describedby')).toBe(
            'name-error',
        );
        expect(document.activeElement).toBe(field('name'));
    });

    it('galat cabang terhubung dan fokus ke pemicu cabang', () => {
        state.errors = { branch_id: 'Cabang wajib dipilih.' };
        renderSheet(null, [TIMUR, BARAT]);

        expect(text('#branch_id-error')).toBe('Cabang wajib dipilih.');
        expect(field('branch_id')?.getAttribute('aria-invalid')).toBe('true');
        expect(field('branch_id')?.getAttribute('aria-describedby')).toBe(
            'branch_id-error',
        );
        expect(document.activeElement).toBe(field('branch_id'));
    });

    it('galat status tampil di bawah centang, dibaca sebelum bantuan, dan menerima fokus', () => {
        state.errors = {
            is_active: 'Nama ini sudah dipakai tindakan di Cabang Timur.',
        };
        renderSheet(BUILT_IN);

        expect(text('#is_active-error')).toBe(
            'Nama ini sudah dipakai tindakan di Cabang Timur.',
        );
        expect(field('is_active')?.getAttribute('aria-describedby')).toBe(
            'is_active-error is_active-help',
        );
        expect(document.activeElement).toBe(field('is_active'));
    });

    it('beberapa galat: fokus ke yang pertama menurut urutan tampil', () => {
        state.errors = {
            branch_id: 'Cabang wajib dipilih.',
            name: 'Nama tindakan wajib diisi.',
        };
        renderSheet(null, [TIMUR, BARAT]);

        expect(document.activeElement).toBe(field('name'));
    });
});
