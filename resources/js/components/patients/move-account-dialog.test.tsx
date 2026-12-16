import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { MoveAccountDialog } from '@/components/patients/move-account-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari D-134 (kontrak domains/01-auth-account/backend.md §2: body move `account_user_id`, `reason`, `relationship_to_account`,
// galat 422 per field, toast dari server) dan teks/pola D-135 (design/04-components/05-overlays-feedback.md §1, design/05-ux-writing.md §4, §8.2): dialog bernama pasien,
// satu kalimat akibat, pencarian akun (komponen walk-in D-129), hubungan, alasan wajib, "Kembali" + "Pindahkan pasien".
// Tidak ada saran/penautan akun berdasarkan kesamaan HP [OQ-12].
const RELATIONSHIPS = [
    { value: 'self', label: 'Diri sendiri' },
    { value: 'child', label: 'Anak' },
    { value: 'spouse', label: 'Pasangan' },
    { value: 'parent', label: 'Orang tua' },
    { value: 'other', label: 'Lainnya' },
];

const ACCOUNT = { id: 3, name: 'Hendra Gunawan', phone: '0813 1111 2222' };

const fetchMock = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    post.mockReset();
    fetchMock.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderDialog() {
    return render(
        <MoveAccountDialog
            patient={{ id: 7, name: 'Siti Aminah' }}
            relationships={RELATIONSHIPS}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

async function chooseAccount(): Promise<void> {
    fetchMock.mockResolvedValueOnce({
        ok: true,
        json: async () => ({ data: [ACCOUNT] }),
    });
    fireEvent.change(screen.getByLabelText('Cari akun keluarga'), {
        target: { value: 'Hendra' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Cari akun' }));
    fireEvent.click(
        await waitFor(() => {
            const row = document.querySelector(
                '[data-test="walk-in-account-3"]',
            );
            expect(row).not.toBeNull();

            return row as Element;
        }),
    );
}

function fillForm(reason: string): void {
    // Radix Select di dalam <form> menyediakan <select> native tersembunyi (jsdom tidak membuka popover Radix).
    fireEvent.change(document.querySelector('select') as HTMLSelectElement, {
        target: { value: 'child' },
    });
    fireEvent.change(screen.getByLabelText('Alasan pemindahan'), {
        target: { value: reason },
    });
}

describe('MoveAccountDialog (D-134, D-135)', () => {
    it('judul menyebut pasien, satu kalimat akibat, field akun/hubungan/alasan, tombol "Kembali" dan "Pindahkan pasien"', () => {
        renderDialog();

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Pindahkan Siti Aminah ke akun lain?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'No. RM dan seluruh riwayat ikut pindah. Akun lama langsung kehilangan akses ke pasien ini.',
            ),
        ).not.toBeNull();
        expect(screen.getByLabelText('Cari akun keluarga')).not.toBeNull();
        expect(
            screen.getByLabelText('Hubungan dengan pemilik akun'),
        ).not.toBeNull();
        expect(screen.getByText('Pilih hubungan')).not.toBeNull();
        const reason = screen.getByLabelText('Alasan pemindahan');
        expect(reason.getAttribute('maxlength')).toBe('255');
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        ).not.toBeNull();
        expect(screen.queryByRole('checkbox')).toBeNull();
    });

    it('fokus awal di kolom cari akun (aksi bukan merusak, D-135 butir D)', async () => {
        renderDialog();

        await waitFor(() =>
            expect(document.activeElement?.id).toBe('walk-in-account-search'),
        );
    });

    it('belum ada akun yang disarankan: daftar hasil kosong sebelum petugas mencari [OQ-12]', () => {
        renderDialog();

        expect(
            screen.queryByRole('list', { name: 'Hasil pencarian akun' }),
        ).toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('submit kosong tetap dikirim ke server (galat 422 per field datang dari server): POST staff.patients.move-account', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/patients/7/move-account');
        expect(post.mock.calls[0][1]).toEqual({
            account_user_id: null,
            relationship_to_account: '',
            reason: '',
        });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('akun dipilih lewat pencarian + hubungan + alasan → body persis kontrak D-134', async () => {
        renderDialog();
        await chooseAccount();
        fillForm('Anak sudah dewasa dan punya akun sendiri');
        fireEvent.click(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        );

        expect(fetchMock.mock.calls[0][0]).toContain('/staff/walk-in/accounts');
        expect(post.mock.calls[0][1]).toEqual({
            account_user_id: 3,
            relationship_to_account: 'child',
            reason: 'Anak sudah dewasa dan punya akun sendiri',
        });
    });

    it('galat 422 tampil di bawah field (aria-invalid + aria-describedby), fokus ke field galat pertama', async () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        );
        const options = post.mock.calls[0][2];

        act(() => {
            options.onError({
                account_user_id:
                    'Akun tujuan tidak tersedia. Pilih akun pasien yang aktif.',
                relationship_to_account:
                    'Pilih hubungan pasien dengan pemilik akun.',
                reason: 'Alasan pemindahan wajib diisi.',
            });
        });

        expect(
            screen.getByText(
                'Akun tujuan tidak tersedia. Pilih akun pasien yang aktif.',
            ),
        ).not.toBeNull();
        expect(
            document.getElementById('relationship_to_account-error')
                ?.textContent,
        ).toBe('Pilih hubungan pasien dengan pemilik akun.');
        expect(document.getElementById('reason-error')?.textContent).toBe(
            'Alasan pemindahan wajib diisi.',
        );
        const reason = screen.getByLabelText('Alasan pemindahan');
        expect(reason.getAttribute('aria-invalid')).toBe('true');
        expect(reason.getAttribute('aria-describedby')).toBe(
            'reason-error reason-hint',
        );
        expect(document.getElementById('reason-hint')).not.toBeNull();
        expect(
            screen
                .getByLabelText('Hubungan dengan pemilik akun')
                .getAttribute('aria-describedby'),
        ).toBe('relationship_to_account-error');
        // Urutan tampilan: akun tujuan paling atas → fokus ke kolom cari akun.
        expect(document.activeElement?.id).toBe('walk-in-account-search');
    });

    it('D-220 (3): petunjuk "Jangan menulis NIK, alamat, atau data medis." di bawah "Alasan pemindahan", terhubung aria-describedby', () => {
        renderDialog();

        const hint = screen.getByText(
            'Jangan menulis NIK, alamat, atau data medis.',
        );
        expect(hint.id).toBe('reason-hint');
        expect(hint.className).toContain('text-muted-foreground');
        expect(
            screen
                .getByLabelText('Alasan pemindahan')
                .getAttribute('aria-describedby'),
        ).toBe('reason-hint');
    });

    it('galat selain field (mis. izin/status) tampil sebagai alert danger di atas field', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        );

        act(() => {
            post.mock.calls[0][2].onError({
                patient:
                    'Pasien ini belum memiliki akun. Gunakan Tautkan ke akun.',
            });
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Pasien ini belum memiliki akun. Gunakan Tautkan ke akun.',
        );
    });

    it('memproses: tombol "Pindahkan pasien" nonaktif sampai selesai; sukses menutup dialog (toast dari server)', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        );
        const options = post.mock.calls[0][2];

        // Saat memproses ada spinner (role status "Loading") di dalam tombol, jadi nama tombol dicocokkan sebagian.
        act(() => {
            options.onStart();
        });
        expect(
            (
                screen.getByRole('button', {
                    name: /Pindahkan pasien/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(
            (
                screen.getByRole('button', {
                    name: /Pindahkan pasien/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(false);
    });
});
