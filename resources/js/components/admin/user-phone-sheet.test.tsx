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

import type { AdminUser } from '@/components/admin/user-options';
import { UserPhoneSheet } from '@/components/admin/user-phone-sheet';

const patch = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { patch } }));

// MT-T10.7-02 (jalur M11, D-248; D-237 butir 2, D-220 butir 3, design/04-components/01-buttons-forms.md §5, design/04-components/05-overlays-feedback.md §2): sheet "Ganti nomor HP {nama}" —
// `PATCH /admin/users/{user}/phone` body {phone, reason}; 422 key phone/reason/account_status tampil di bawah field
// (account_status = alert di dalam sheet); fokus ke galat pertama; petunjuk D-220 (3) terhubung ke kolom alasan.
function user(overrides: Partial<AdminUser> = {}): AdminUser {
    return {
        id: 7,
        name: 'Budi Pasien',
        phone: '6281234567890',
        roles: [{ name: 'patient', label: 'Pasien' }],
        branches: [],
        account_status: 'inactive',
        account_status_label: 'Nonaktif',
        last_login_at: null,
        can_update_access: true,
        can_update_status: true,
        can_reset_password: true,
        can_change_phone: true,
        ...overrides,
    };
}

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
    patch.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderSheet() {
    return render(
        <UserPhoneSheet
            user={user()}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function fill(phone: string, reason: string) {
    fireEvent.change(screen.getByLabelText('Nomor HP baru'), {
        target: { value: phone },
    });
    fireEvent.change(screen.getByLabelText('Alasan'), {
        target: { value: reason },
    });
}

function submit() {
    fireEvent.click(screen.getByRole('button', { name: 'Simpan' }));
}

describe('UserPhoneSheet (D-237 butir 2, D-220 butir 3)', () => {
    it('judul memuat nama, dua kolom berlabel, contoh format, petunjuk, "Simpan" + "Kembali"', () => {
        renderSheet();

        expect(screen.getByText('Ganti nomor HP Budi Pasien')).not.toBeNull();
        expect(screen.getByLabelText('Nomor HP baru')).not.toBeNull();
        expect(screen.getByLabelText('Alasan')).not.toBeNull();
        expect(screen.getByText('Contoh: 0812 3456 7890')).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Simpan' })).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
    });

    it('petunjuk "Jangan menulis NIK, alamat, atau data medis." terhubung lewat aria-describedby ke kolom Alasan', () => {
        renderSheet();

        const reason = screen.getByLabelText('Alasan');
        const hint = screen.getByText(
            'Jangan menulis NIK, alamat, atau data medis.',
        );

        expect(hint.id).toBe('reason-hint');
        expect(reason.getAttribute('aria-describedby')).toContain(
            'reason-hint',
        );
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan, bantuan tetap di DOM.
    it('galat 422: aria-describedby Nomor HP baru dan Alasan berurutan galat lalu bantuan', () => {
        renderSheet();
        expect(
            screen
                .getByLabelText('Nomor HP baru')
                .getAttribute('aria-describedby'),
        ).toBe('phone-help');
        fill('12345', '');
        submit();

        act(() => {
            patch.mock.calls[0][2].onError({
                phone: 'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
                reason: 'Alasan wajib diisi.',
            });
        });

        expect(
            screen
                .getByLabelText('Nomor HP baru')
                .getAttribute('aria-describedby'),
        ).toBe('phone-error phone-help');
        expect(
            screen.getByLabelText('Alasan').getAttribute('aria-describedby'),
        ).toBe('reason-error reason-hint');
        expect(document.getElementById('phone-help')).not.toBeNull();
        expect(document.getElementById('reason-hint')).not.toBeNull();
    });

    it('kirim PATCH ke URL akun dengan payload {phone, reason}', () => {
        renderSheet();
        fill('0813 0000 2222', 'Pasien meminta nomor baru');

        submit();

        expect(patch).toHaveBeenCalledTimes(1);
        expect(patch.mock.calls[0][0]).toBe('/admin/users/7/phone');
        expect(patch.mock.calls[0][1]).toEqual({
            phone: '0813 0000 2222',
            reason: 'Pasien meminta nomor baru',
        });
    });

    it('sukses menutup sheet (toast datang dari flash server)', () => {
        renderSheet();
        fill('0813 0000 2222', 'Alasan');
        submit();

        act(() => {
            patch.mock.calls[0][2].onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422 phone dan reason tampil di bawah field masing-masing dan fokus ke galat pertama (phone)', () => {
        renderSheet();
        fill('12345', '');
        submit();

        act(() => {
            patch.mock.calls[0][2].onError({
                phone: 'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
                reason: 'Alasan wajib diisi.',
            });
        });

        expect(
            screen.getByText('Nomor HP tidak valid. Contoh: 0812 3456 7890.'),
        ).not.toBeNull();
        expect(screen.getByText('Alasan wajib diisi.')).not.toBeNull();
        expect(
            screen.getByLabelText('Nomor HP baru').getAttribute('aria-invalid'),
        ).toBe('true');
        expect(document.activeElement).toBe(
            screen.getByLabelText('Nomor HP baru'),
        );
    });

    it('galat account_status tampil sebagai alert di dalam sheet (akun tidak lagi nonaktif)', () => {
        renderSheet();
        fill('0813 0000 2222', 'Alasan');
        submit();

        act(() => {
            patch.mock.calls[0][2].onError({
                account_status:
                    'Nomor HP hanya dapat diganti untuk akun yang nonaktif.',
            });
        });

        expect(
            screen.getByText(
                'Nomor HP hanya dapat diganti untuk akun yang nonaktif.',
            ),
        ).not.toBeNull();
        expect(screen.getByRole('alert')).not.toBeNull();
    });

    // Dipindah dari Browser (D-402), design/04-components/01-buttons-forms.md §5: fokus pengguna ada di tombol Simpan saat galat tiba, lalu pindah ke field galat.
    it('galat phone memindahkan fokus dari tombol Simpan ke kolom nomor', () => {
        renderSheet();
        fill('12345', 'Uji');
        screen.getByRole('button', { name: 'Simpan' }).focus();
        submit();

        act(() => {
            patch.mock.calls[0][2].onError({
                phone: 'Nomor HP tidak valid. Contoh: 0812 3456 7890.',
            });
        });

        expect(document.activeElement).toBe(
            screen.getByLabelText('Nomor HP baru'),
        );
    });

    it('galat hanya reason memindahkan fokus ke kolom Alasan', () => {
        renderSheet();
        fill('0813 0000 2222', '');
        screen.getByRole('button', { name: 'Simpan' }).focus();
        submit();

        act(() => {
            patch.mock.calls[0][2].onError({ reason: 'Alasan wajib diisi.' });
        });

        expect(document.activeElement).toBe(screen.getByLabelText('Alasan'));
    });
});
