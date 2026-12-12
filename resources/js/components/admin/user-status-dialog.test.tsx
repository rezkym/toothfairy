import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { UserStatusDialog } from '@/components/admin/user-status-dialog';

const patch = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { patch } }));
vi.mock('sonner', () => ({ toast }));

// Harapan: domains/02-access-organization/ui.md §2.3 ("Nonaktifkan = dialog", aktifkan kembali lewat route status yang sama, D-213), kontrak D-213
// (`PATCH /admin/users/{user}/status` body {account_status}; 422 key `account_status` tampil DI DALAM dialog), design/04-components/05-overlays-feedback.md §1
// (judul menyebut objek, satu kalimat akibat, "Kembali" outline + aksi destructive hanya untuk nonaktifkan, fokus awal
// "Kembali", galat bisnis = alert inline tanpa toast ganda §9.4) dan teks baru D-214 (e) butir 6–7.
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    patch.mockReset();
    onOpenChange.mockReset();
    toast.success.mockReset();
    toast.error.mockReset();
});

function renderDialog(status: 'active' | 'inactive' = 'active') {
    return render(
        <UserStatusDialog
            target={{ id: 7, name: 'Citra Petugas', account_status: status }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function lastOptions() {
    return patch.mock.calls[0][2];
}

describe('UserStatusDialog (D-213, D-214 d)', () => {
    it('akun aktif: judul menyebut nama, kalimat akibat, "Kembali" fokus awal + "Nonaktifkan akun" destructive', () => {
        renderDialog('active');

        expect(
            screen.getByRole('dialog', {
                name: 'Nonaktifkan akun Citra Petugas?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Akun ini tidak akan bisa masuk dan semua sesi masuknya diakhiri. Data dan riwayatnya tetap tersimpan.',
            ),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        const confirm = screen.getByRole('button', {
            name: 'Nonaktifkan akun',
        });
        expect(confirm.getAttribute('data-variant')).toBe('destructive');
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
    });

    it('akun nonaktif: judul "Aktifkan kembali akun …?" dan tombol "Aktifkan kembali" bukan destructive', () => {
        renderDialog('inactive');

        expect(
            screen.getByRole('dialog', {
                name: 'Aktifkan kembali akun Citra Petugas?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Akun ini dapat masuk lagi dengan password yang sama.',
            ),
        ).not.toBeNull();
        const confirm = screen.getByRole('button', {
            name: 'Aktifkan kembali',
        });
        expect(confirm.getAttribute('data-variant')).not.toBe('destructive');
        expect(
            screen.queryByRole('button', { name: 'Nonaktifkan akun' }),
        ).toBeNull();
    });

    it('nonaktifkan mengirim PATCH status inactive; aktifkan kembali mengirim active', () => {
        renderDialog('active');
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan akun' }),
        );

        expect(patch).toHaveBeenCalledTimes(1);
        expect(patch.mock.calls[0][0]).toBe('/admin/users/7/status');
        expect(patch.mock.calls[0][1]).toEqual({ account_status: 'inactive' });
        expect(lastOptions()).toMatchObject({ preserveScroll: true });

        cleanup();
        patch.mockReset();
        renderDialog('inactive');
        fireEvent.click(
            screen.getByRole('button', { name: 'Aktifkan kembali' }),
        );

        expect(patch.mock.calls[0][1]).toEqual({ account_status: 'active' });
    });

    it('422 account_status tampil sebagai alert di dalam dialog, tanpa toast, dialog tetap terbuka', () => {
        renderDialog('active');
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan akun' }),
        );

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                account_status:
                    'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.',
            });
            lastOptions().onFinish();
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai.',
        );
        expect(toast.error).not.toHaveBeenCalled();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('sukses menutup dialog; toast dari flash server (tanpa toast klien)', () => {
        renderDialog('active');
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan akun' }),
        );

        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(toast.success).not.toHaveBeenCalled();
    });
});
