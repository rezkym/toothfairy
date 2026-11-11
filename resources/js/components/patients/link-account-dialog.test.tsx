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

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari D-134 (body link `account_user_id`, `relationship_to_account`, `identity_verified` wajib setuju; UI
// mengirim `true` hanya dari kotak centang) dan teks/pola D-135 butir C/D. Tanpa kolom alasan (kontrak link tidak punya).
// Tidak ada saran/penautan akun berdasarkan kesamaan HP [OQ-12, AUTH-12].
const RELATIONSHIPS = [
    { value: 'self', label: 'Diri sendiri' },
    { value: 'child', label: 'Anak' },
    { value: 'other', label: 'Lainnya' },
];

const fetchMock = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
    // jsdom tidak punya ResizeObserver yang dipakai Radix Checkbox.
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
        <LinkAccountDialog
            patient={{ id: 9, name: 'Pasien Offline' }}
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
        json: async () => ({
            data: [{ id: 3, name: 'Hendra Gunawan', phone: '0813 1111 2222' }],
        }),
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

describe('LinkAccountDialog (D-134, D-135)', () => {
    it('judul menyebut pasien, satu kalimat akibat, akun/hubungan, kotak centang identitas, tombol "Kembali" dan "Tautkan pasien", tanpa alasan', () => {
        renderDialog();

        expect(
            screen.getByText('Tautkan Pasien Offline ke akun?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Pasien akan muncul di akun yang dipilih beserta seluruh riwayatnya.',
            ),
        ).not.toBeNull();
        expect(screen.getByLabelText('Cari akun keluarga')).not.toBeNull();
        expect(
            screen.getByLabelText('Hubungan dengan pemilik akun'),
        ).not.toBeNull();
        const checkbox = screen.getByRole('checkbox', {
            name: 'Identitas pasien sudah diperiksa',
        });
        expect(checkbox.getAttribute('aria-checked')).toBe('false');
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Tautkan pasien' }),
        ).not.toBeNull();
        expect(screen.queryByLabelText('Alasan pemindahan')).toBeNull();
    });

    it('fokus awal di kolom cari akun; belum ada akun yang disarankan [OQ-12]', async () => {
        renderDialog();

        await waitFor(() =>
            expect(document.activeElement?.id).toBe('walk-in-account-search'),
        );
        expect(
            screen.queryByRole('list', { name: 'Hasil pencarian akun' }),
        ).toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('submit tanpa isian: POST staff.patients.link-account dengan identity_verified false (server yang menolak)', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Tautkan pasien' }));

        expect(post.mock.calls[0][0]).toBe('/staff/patients/9/link-account');
        expect(post.mock.calls[0][1]).toEqual({
            account_user_id: null,
            relationship_to_account: '',
            identity_verified: false,
        });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('akun dipilih + hubungan + kotak centang → body persis kontrak D-134 dengan identity_verified true', async () => {
        renderDialog();
        await chooseAccount();
        fireEvent.change(
            document.querySelector('select') as HTMLSelectElement,
            {
                target: { value: 'child' },
            },
        );
        fireEvent.click(
            screen.getByRole('checkbox', {
                name: 'Identitas pasien sudah diperiksa',
            }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'Tautkan pasien' }));

        expect(post.mock.calls[0][1]).toEqual({
            account_user_id: 3,
            relationship_to_account: 'child',
            identity_verified: true,
        });
    });

    it('galat identity_verified dan hubungan tampil di bawah field dengan aria; fokus ke field galat pertama', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Tautkan pasien' }));

        act(() => {
            post.mock.calls[0][2].onError({
                relationship_to_account:
                    'Pilih hubungan pasien dengan pemilik akun.',
                identity_verified:
                    'Konfirmasi bahwa identitas pasien sudah diperiksa.',
            });
        });

        expect(
            document.getElementById('relationship_to_account-error')
                ?.textContent,
        ).toBe('Pilih hubungan pasien dengan pemilik akun.');
        expect(
            document.getElementById('identity_verified-error')?.textContent,
        ).toBe('Konfirmasi bahwa identitas pasien sudah diperiksa.');
        const checkbox = screen.getByRole('checkbox', {
            name: 'Identitas pasien sudah diperiksa',
        });
        expect(checkbox.getAttribute('aria-invalid')).toBe('true');
        expect(checkbox.getAttribute('aria-describedby')).toBe(
            'identity_verified-error',
        );
        // Tanpa galat akun: field galat pertama = hubungan.
        expect(document.activeElement?.id).toBe('relationship_to_account');
    });

    it('galat selain field tampil sebagai alert danger; sukses menutup dialog', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Tautkan pasien' }));
        const options = post.mock.calls[0][2];

        act(() => {
            options.onError({
                patient:
                    'Pasien ini sudah memiliki akun. Gunakan Pindahkan ke akun lain.',
            });
        });
        expect(screen.getByRole('alert').textContent).toContain(
            'Pasien ini sudah memiliki akun. Gunakan Pindahkan ke akun lain.',
        );

        act(() => {
            options.onSuccess();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});
