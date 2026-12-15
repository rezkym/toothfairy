import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DoctorBranchesSheet } from '@/components/doctors/doctor-branches-sheet';

const put = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { put } }));
vi.mock('sonner', () => ({ toast }));

// Harapan: kontrak D-229 (domains/02-access-organization/backend.md §1.1 dan §2 (ubah cabang praktik dan status dokter)): `PUT
// /admin/doctors/{doctor}/branches` body {branch_ids} = himpunan LENGKAP cabang aktif, `[]` boleh (harus terkirim sebagai
// JSON), 422 key `branch_ids` (satu pesan) atau `branch_ids.<i>`; D-231 (a)/(d): judul "Ubah cabang praktik {nama tampil}",
// legend "Cabang praktik", nilai awal = cabang dokter, "Simpan" + "Kembali", tanpa cabang aktif memakai kalimat D-79;
// design/04-components/01-buttons-forms.md §5 (galat di bawah grup + fokus ke kotak pertama), design/04-components/05-overlays-feedback.md §7 (galat bisnis bukan toast).
const BRANCHES = [
    { id: 1, name: 'Cabang Cempaka' },
    { id: 2, name: 'Cabang Melati' },
    { id: 3, name: 'Cabang Mawar' },
];

const DOCTOR = {
    id: 5,
    display_name: 'drg. Heidi Mariska',
    branches: [BRANCHES[1]],
};

const onOpenChange = vi.fn();

beforeEach(() => {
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
    put.mockReset();
    onOpenChange.mockReset();
    toast.success.mockReset();
    toast.error.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet(branches = BRANCHES) {
    return render(
        <DoctorBranchesSheet
            doctor={DOCTOR}
            branches={branches}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function submit() {
    fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
}

function lastOptions() {
    return put.mock.calls[0][2];
}

function checked(label: string): string | null {
    return screen.getByLabelText(label).getAttribute('aria-checked');
}

describe('DoctorBranchesSheet — praktik nonaktif (D-628)', () => {
    it('cabang dengan praktik nonaktif tidak tercentang awal sehingga dapat dihubungkan lagi oleh Admin cabang', () => {
        render(
            <DoctorBranchesSheet
                doctor={{
                    ...DOCTOR,
                    branches: [
                        { ...BRANCHES[0], practice_active: false },
                        { ...BRANCHES[1], practice_active: true },
                    ],
                }}
                branches={BRANCHES}
                open
                onOpenChange={onOpenChange}
                onCloseAutoFocus={() => {}}
            />,
        );

        expect(checked('Cabang Cempaka')).toBe('false');
        expect(checked('Cabang Melati')).toBe('true');
    });
});

describe('DoctorBranchesSheet (D-229, D-231)', () => {
    it('judul menyebut nama tampil, legend "Cabang praktik", "Simpan" + "Kembali", tanpa teks bantuan', () => {
        renderSheet();

        expect(
            screen.getByRole('dialog', {
                name: 'Ubah cabang praktik drg. Heidi Mariska',
            }),
        ).not.toBeNull();
        expect(
            screen.getByRole('group', { name: 'Cabang praktik' }),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Simpan' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen.getAllByRole('checkbox').map((box) => box.dataset.test),
        ).toEqual(['branch-option-1', 'branch-option-2', 'branch-option-3']);
    });

    it('nilai awal kotak centang = cabang dokter itu', () => {
        renderSheet();

        expect(checked('Cabang Cempaka')).toBe('false');
        expect(checked('Cabang Melati')).toBe('true');
        expect(checked('Cabang Mawar')).toBe('false');
    });

    it('kirim PUT JSON branch_ids urut pilihan server setelah centang dan lepas', () => {
        renderSheet();

        fireEvent.click(screen.getByLabelText('Cabang Mawar'));
        fireEvent.click(screen.getByLabelText('Cabang Cempaka'));
        submit();

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe('/admin/doctors/5/branches');
        expect(put.mock.calls[0][1]).toEqual({ branch_ids: [1, 2, 3] });
        expect(lastOptions()).toMatchObject({ preserveScroll: true });
    });

    it('melepas semua tetap mengirim branch_ids sebagai array kosong', () => {
        renderSheet();

        fireEvent.click(screen.getByLabelText('Cabang Melati'));
        submit();

        expect(put.mock.calls[0][1]).toEqual({ branch_ids: [] });
    });

    it('tanpa cabang aktif: kalimat D-79 dan "Simpan" tetap ada, mengirim []', () => {
        renderSheet([]);

        expect(
            screen.getByText('Belum ada cabang aktif. Tambah cabang dulu.'),
        ).not.toBeNull();
        submit();

        expect(put.mock.calls[0][1]).toEqual({ branch_ids: [] });
    });

    it('422 branch_ids: satu pesan di bawah grup, aria + fokus ke kotak pertama, tanpa toast, sheet tetap terbuka', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                branch_ids:
                    'Cabang Cabang Melati masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.',
            });
            lastOptions().onFinish();
        });

        expect(document.getElementById('branch_ids-error')?.textContent).toBe(
            'Cabang Cabang Melati masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.',
        );
        const first = screen.getByLabelText('Cabang Cempaka');
        expect(first.getAttribute('id')).toBe('branch_ids');
        expect(first.getAttribute('aria-invalid')).toBe('true');
        expect(first.getAttribute('aria-describedby')).toBe('branch_ids-error');
        expect(document.activeElement).toBe(first);
        expect(toast.error).not.toHaveBeenCalled();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('design/04-components/01-buttons-forms.md §5 (dipindah dari Browser, D-402): galat branch_ids memindahkan fokus dari tombol Simpan ke kotak centang pertama', () => {
        renderSheet();
        submit();
        const save = screen.getByRole('button', { name: 'Simpan' });
        save.focus();
        expect(document.activeElement).toBe(save);

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                branch_ids:
                    'Cabang Cabang Melati masih memiliki jadwal rutin aktif.',
            });
            lastOptions().onFinish();
        });

        expect(document.activeElement).toBe(
            screen.getByLabelText('Cabang Cempaka'),
        );
    });

    it('422 branch_ids.<i> tampil di bawah grup yang sama', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                'branch_ids.0': 'Cabang yang dipilih tidak valid.',
            });
            lastOptions().onFinish();
        });

        expect(document.getElementById('branch_ids-error')?.textContent).toBe(
            'Cabang yang dipilih tidak valid.',
        );
    });

    it('sukses menutup sheet; toast dari flash server (tanpa toast klien)', () => {
        renderSheet();
        submit();

        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(toast.success).not.toHaveBeenCalled();
    });
});
