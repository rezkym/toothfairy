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

import { LinkAccountDialog } from '@/components/patients/link-account-dialog';
import { MoveAccountDialog } from '@/components/patients/move-account-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari D-145 (kontrak domains/01-auth-account/backend.md §2: POST `staff.patients.move-new-account`, body `name`, `phone`, `reason`,
// `relationship_to_account`; galat 422 per field) dan butir tambahan D-145 AUTH19-B (jawaban orchestrator `msg_8ea91d4289f6`):
// pilihan "Akun tujuan" (segmented) "Akun yang sudah ada" (default) / "Buat akun baru"; mode baru = judul kecil "Pemilik akun
// baru", "Nama lengkap" + "Nomor HP" (teks walk-in D-129) menggantikan pencarian akun, baris bantu tanpa menyebut password;
// hubungan & alasan tetap; tombol tetap "Pindahkan pasien". Tidak ada saran akun dari kesamaan HP [OQ-12].
const RELATIONSHIPS = [
    { value: 'self', label: 'Diri sendiri' },
    { value: 'child', label: 'Anak' },
    { value: 'spouse', label: 'Pasangan' },
    { value: 'parent', label: 'Orang tua' },
    { value: 'other', label: 'Lainnya' },
];

const ACCOUNT = { id: 3, name: 'Hendra Gunawan', phone: '0813 1111 2222' };
const NEW_URL = '/staff/patients/7/move-new-account';
const HELPER =
    'Akun sementara dibuat otomatis. Pasien diminta mengganti password saat login pertama.';

const fetchMock = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    // Radix Checkbox (dialog tautkan) memakai ResizeObserver; jsdom tidak punya.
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

function chooseNewAccount(): void {
    fireEvent.click(screen.getByRole('radio', { name: 'Buat akun baru' }));
}

function submit(): void {
    fireEvent.click(screen.getByRole('button', { name: 'Pindahkan pasien' }));
}

async function chooseExistingAccount(): Promise<void> {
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

describe('MoveAccountDialog — pilihan "Buat akun baru" (D-145, AUTH19-B)', () => {
    it('pilihan "Akun tujuan": "Akun yang sudah ada" terpilih lebih dulu, perilaku lama (pencarian akun) tetap', () => {
        renderDialog();

        const group = screen.getByRole('radiogroup', { name: 'Akun tujuan' });
        const existing = screen.getByRole('radio', {
            name: 'Akun yang sudah ada',
        });
        const created = screen.getByRole('radio', { name: 'Buat akun baru' });

        expect(group.contains(existing) && group.contains(created)).toBe(true);
        expect(existing.getAttribute('aria-checked')).toBe('true');
        expect(created.getAttribute('aria-checked')).toBe('false');
        expect(screen.getByLabelText('Cari akun keluarga')).not.toBeNull();
        expect(screen.queryByLabelText('Nama lengkap')).toBeNull();
        expect(screen.queryByLabelText('Nomor HP')).toBeNull();
        expect(screen.queryByText('Pemilik akun baru')).toBeNull();
    });

    it('dialog tautkan tidak punya pilihan ini (tautkan ke akun baru di luar lingkup)', () => {
        render(
            <LinkAccountDialog
                patient={{ id: 7, name: 'Siti Aminah' }}
                relationships={RELATIONSHIPS}
                open
                onOpenChange={onOpenChange}
                onCloseAutoFocus={() => {}}
            />,
        );

        expect(screen.queryByRole('radio')).toBeNull();
        expect(screen.queryByText('Akun tujuan')).toBeNull();
        expect(screen.queryByText('Buat akun baru')).toBeNull();
    });

    it('memilih "Buat akun baru": judul "Pemilik akun baru", Nama lengkap + Nomor HP, baris bantu; pencarian akun hilang; hubungan, alasan, tombol tetap', async () => {
        renderDialog();
        chooseNewAccount();

        expect(
            screen
                .getByRole('radio', { name: 'Buat akun baru' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(screen.getByText('Pemilik akun baru')).not.toBeNull();
        const name = screen.getByLabelText('Nama lengkap');
        const phone = screen.getByLabelText('Nomor HP');
        expect(name.getAttribute('maxlength')).toBe('150');
        expect(name.getAttribute('autocomplete')).toBe('off');
        expect(phone.getAttribute('inputmode')).toBe('tel');
        expect(phone.getAttribute('autocomplete')).toBe('off');
        expect(screen.getByText(HELPER)).not.toBeNull();
        // Baris bantu tidak menyebut passwordnya.
        expect(document.body.textContent).not.toContain('12345678');
        expect(screen.queryByLabelText('Cari akun keluarga')).toBeNull();
        expect(
            screen.getByLabelText('Hubungan dengan pemilik akun'),
        ).not.toBeNull();
        expect(screen.getByLabelText('Alasan pemindahan')).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Pindahkan pasien' }),
        ).not.toBeNull();
        // Fokus pindah ke "Nama lengkap" saat petugas beralih.
        await waitFor(() => expect(document.activeElement).toBe(name));
    });

    it('submit kosong tetap dikirim (galat 422 dari server): POST staff.patients.move-new-account, tanpa account_user_id', () => {
        renderDialog();
        chooseNewAccount();
        submit();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(NEW_URL);
        expect(post.mock.calls[0][1]).toEqual({
            name: '',
            phone: '',
            relationship_to_account: '',
            reason: '',
        });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('isian lengkap → body persis kontrak D-145 (name, phone, reason, relationship_to_account)', () => {
        renderDialog();
        chooseNewAccount();
        fireEvent.change(screen.getByLabelText('Nama lengkap'), {
            target: { value: 'Rina Anak Siti' },
        });
        fireEvent.change(screen.getByLabelText('Nomor HP'), {
            target: { value: '0812 4000 9876' },
        });
        // Radix Select di dalam <form> menyediakan <select> native tersembunyi (jsdom tidak membuka popover Radix).
        fireEvent.change(
            document.querySelector('select') as HTMLSelectElement,
            { target: { value: 'child' } },
        );
        fireEvent.change(screen.getByLabelText('Alasan pemindahan'), {
            target: { value: 'Anak sudah dewasa dan punya HP sendiri' },
        });
        submit();

        expect(post.mock.calls[0][0]).toBe(NEW_URL);
        expect(post.mock.calls[0][1]).toEqual({
            name: 'Rina Anak Siti',
            phone: '0812 4000 9876',
            relationship_to_account: 'child',
            reason: 'Anak sudah dewasa dan punya HP sendiri',
        });
    });

    it('galat 422 per field di bawah field (aria-invalid + aria-describedby); fokus ke field galat pertama menurut urutan tampil', () => {
        renderDialog();
        chooseNewAccount();
        submit();

        act(() => {
            post.mock.calls[0][2].onError({
                name: 'Nama lengkap wajib diisi.',
                phone: 'Nomor HP sudah dipakai.',
                relationship_to_account:
                    'Pilih hubungan pasien dengan pemilik akun.',
                reason: 'Alasan pemindahan wajib diisi.',
            });
        });

        expect(document.getElementById('name-error')?.textContent).toBe(
            'Nama lengkap wajib diisi.',
        );
        expect(document.getElementById('phone-error')?.textContent).toBe(
            'Nomor HP sudah dipakai.',
        );
        expect(
            document.getElementById('relationship_to_account-error')
                ?.textContent,
        ).toBe('Pilih hubungan pasien dengan pemilik akun.');
        expect(document.getElementById('reason-error')?.textContent).toBe(
            'Alasan pemindahan wajib diisi.',
        );
        const name = screen.getByLabelText('Nama lengkap');
        const phone = screen.getByLabelText('Nomor HP');
        expect(name.getAttribute('aria-invalid')).toBe('true');
        expect(name.getAttribute('aria-describedby')).toBe('name-error');
        expect(phone.getAttribute('aria-invalid')).toBe('true');
        expect(phone.getAttribute('aria-describedby')).toBe('phone-error');
        expect(document.activeElement).toBe(name);
    });

    it('hanya HP bentrok → fokus ke Nomor HP; hanya hubungan/alasan → fokus ke hubungan', () => {
        renderDialog();
        chooseNewAccount();
        submit();

        act(() => {
            post.mock.calls[0][2].onError({ phone: 'Nomor HP sudah dipakai.' });
        });
        expect(document.activeElement).toBe(screen.getByLabelText('Nomor HP'));

        act(() => {
            post.mock.calls[0][2].onError({
                reason: 'Alasan pemindahan wajib diisi.',
            });
        });
        expect(document.activeElement?.id).toBe('reason');
    });

    it('galat selain field (pasien belum punya akun) tampil sebagai alert danger', () => {
        renderDialog();
        chooseNewAccount();
        submit();

        act(() => {
            post.mock.calls[0][2].onError({
                account_user_id:
                    'Pasien ini belum memiliki akun. Gunakan Tautkan ke akun.',
            });
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Pasien ini belum memiliki akun. Gunakan Tautkan ke akun.',
        );
    });

    it('ganti pilihan: galat dikosongkan; hubungan & alasan dipertahankan; nama/HP dan akun terpilih tidak dibawa antarmode', async () => {
        renderDialog();
        chooseNewAccount();
        fireEvent.change(screen.getByLabelText('Nama lengkap'), {
            target: { value: 'Rina' },
        });
        fireEvent.change(screen.getByLabelText('Nomor HP'), {
            target: { value: '08124' },
        });
        fireEvent.change(
            document.querySelector('select') as HTMLSelectElement,
            { target: { value: 'child' } },
        );
        fireEvent.change(screen.getByLabelText('Alasan pemindahan'), {
            target: { value: 'Alasan awal' },
        });
        submit();
        act(() => {
            post.mock.calls[0][2].onError({
                phone: 'Nomor HP sudah dipakai.',
                reason: 'Alasan pemindahan wajib diisi.',
            });
        });
        expect(document.getElementById('phone-error')).not.toBeNull();

        // Kembali ke "Akun yang sudah ada": galat hilang, nama/HP tidak ada, alasan + hubungan tetap.
        fireEvent.click(
            screen.getByRole('radio', { name: 'Akun yang sudah ada' }),
        );
        expect(document.getElementById('reason-error')).toBeNull();
        expect(screen.queryByLabelText('Nama lengkap')).toBeNull();
        expect(
            (screen.getByLabelText('Alasan pemindahan') as HTMLInputElement)
                .value,
        ).toBe('Alasan awal');
        expect(
            (document.querySelector('select') as HTMLSelectElement).value,
        ).toBe('child');
        await waitFor(() =>
            expect(document.activeElement?.id).toBe('walk-in-account-search'),
        );

        // Akun dipilih lalu pindah ke "Buat akun baru" dan kembali: pilihan akun hilang, kirim `account_user_id: null`.
        await chooseExistingAccount();
        expect(screen.getByText('Hendra Gunawan')).not.toBeNull();
        chooseNewAccount();
        expect(
            (screen.getByLabelText('Nama lengkap') as HTMLInputElement).value,
        ).toBe('');
        expect(
            (screen.getByLabelText('Nomor HP') as HTMLInputElement).value,
        ).toBe('');
        fireEvent.click(
            screen.getByRole('radio', { name: 'Akun yang sudah ada' }),
        );
        expect(screen.queryByText('Hendra Gunawan')).toBeNull();
        post.mockClear();
        submit();

        expect(post.mock.calls[0][0]).toBe('/staff/patients/7/move-account');
        expect(post.mock.calls[0][1]).toEqual({
            account_user_id: null,
            relationship_to_account: 'child',
            reason: 'Alasan awal',
        });
    });

    it('memproses: tombol nonaktif; sukses menutup dialog (toast + pesan akun sementara datang dari server)', () => {
        renderDialog();
        chooseNewAccount();
        submit();
        const options = post.mock.calls[0][2];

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
    });

    it('tidak ada pencarian/saran akun di mode baru [OQ-12]: tidak ada request', () => {
        renderDialog();
        chooseNewAccount();

        expect(fetchMock).not.toHaveBeenCalled();
        expect(
            screen.queryByRole('list', { name: 'Hasil pencarian akun' }),
        ).toBeNull();
    });
});
