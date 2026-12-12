import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DoctorStatusDialog } from '@/components/doctors/doctor-status-dialog';

const patch = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { patch } }));
vi.mock('sonner', () => ({ toast }));

// Harapan: kontrak D-229 (`PATCH /admin/doctors/{doctor}/status` body {is_active: boolean}; 422 key `is_active` tampil
// DI DALAM dialog), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat, "Kembali" outline + aksi destructive hanya
// untuk nonaktifkan, fokus awal "Kembali"), §9.4 (galat bisnis = alert inline tanpa toast ganda) dan teks baru D-231 (b).
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    patch.mockReset();
    onOpenChange.mockReset();
    toast.success.mockReset();
    toast.error.mockReset();
});

function renderDialog(isActive = true) {
    return render(
        <DoctorStatusDialog
            target={{
                id: 5,
                display_name: 'drg. Heidi Mariska',
                is_active: isActive,
            }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function lastOptions() {
    return patch.mock.calls[0][2];
}

describe('DoctorStatusDialog (D-229, D-231 b)', () => {
    it('dokter aktif: judul menyebut nama, kalimat akibat, "Kembali" fokus awal + "Nonaktifkan dokter" destructive', () => {
        renderDialog(true);

        expect(
            screen.getByRole('dialog', {
                name: 'Nonaktifkan dokter drg. Heidi Mariska?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Dokter ini tidak lagi tampil di jadwal pasien dan tidak dibuatkan sesi baru. Akun dan jadwalnya tetap tersimpan.',
            ),
        ).not.toBeNull();
        const confirm = screen.getByRole('button', {
            name: 'Nonaktifkan dokter',
        });
        expect(confirm.getAttribute('data-variant')).toBe('destructive');
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
    });

    it('dokter nonaktif: judul "Aktifkan kembali dokter …?" dan tombol "Aktifkan kembali" bukan destructive', () => {
        renderDialog(false);

        expect(
            screen.getByRole('dialog', {
                name: 'Aktifkan kembali dokter drg. Heidi Mariska?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Dokter ini tampil lagi di jadwal pasien dan sesi baru diterbitkan sesuai jadwalnya.',
            ),
        ).not.toBeNull();
        const confirm = screen.getByRole('button', {
            name: 'Aktifkan kembali',
        });
        expect(confirm.getAttribute('data-variant')).not.toBe('destructive');
        expect(
            screen.queryByRole('button', { name: 'Nonaktifkan dokter' }),
        ).toBeNull();
    });

    it('nonaktifkan mengirim PATCH is_active false; aktifkan kembali mengirim true', () => {
        renderDialog(true);
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan dokter' }),
        );

        expect(patch).toHaveBeenCalledTimes(1);
        expect(patch.mock.calls[0][0]).toBe('/admin/doctors/5/status');
        expect(patch.mock.calls[0][1]).toEqual({ is_active: false });
        expect(lastOptions()).toMatchObject({ preserveScroll: true });

        cleanup();
        patch.mockReset();
        renderDialog(false);
        fireEvent.click(
            screen.getByRole('button', { name: 'Aktifkan kembali' }),
        );

        expect(patch.mock.calls[0][1]).toEqual({ is_active: true });
    });

    it('422 is_active tampil sebagai alert di dalam dialog, tanpa toast, dialog tetap terbuka', () => {
        renderDialog(true);
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan dokter' }),
        );

        act(() => {
            lastOptions().onStart();
            lastOptions().onError({
                is_active:
                    'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.',
            });
            lastOptions().onFinish();
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Dokter ini masih memiliki pendaftaran pada sesi yang belum selesai.',
        );
        expect(
            document.querySelector('[data-test="doctor-status-error"]'),
        ).not.toBeNull();
        expect(toast.error).not.toHaveBeenCalled();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('sukses menutup dialog; toast dari flash server (tanpa toast klien)', () => {
        renderDialog(true);
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan dokter' }),
        );

        act(() => {
            lastOptions().onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(toast.success).not.toHaveBeenCalled();
    });
});
