import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { DoctorPracticeDialog } from '@/components/doctors/doctor-practice-dialog';

const patch = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { patch } }));

// Harapan: MT-T10.4-02, D-242 butir 3b, D-222 butir 1, P9: `PATCH /admin/doctors/{doctor}/branches/{branch}/status` body
// {is_active}; judul menyebut dokter dan cabang; nonaktifkan memperingatkan bahwa Admin tidak dapat mengoperasikan praktik itu
// sampai diaktifkan lagi (P9); "Kembali" fokus awal + aksi destructive hanya untuk nonaktifkan; 422 `is_active` = alert di dalam
// dialog tanpa toast (design/04-components/05-overlays-feedback.md §7).
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    patch.mockReset();
    onOpenChange.mockReset();
});

function renderDialog(active = true) {
    return render(
        <DoctorPracticeDialog
            target={{
                doctorId: 5,
                doctorName: 'drg. Heidi Mariska',
                branchId: 2,
                branchName: 'Cabang Alpha',
                active,
            }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('DoctorPracticeDialog (P9)', () => {
    it('aktif: judul dokter + cabang, peringatan P9, Kembali fokus awal, aksi "Nonaktifkan praktik" destructive', () => {
        renderDialog(true);

        expect(
            screen.getByRole('dialog', {
                name: 'Nonaktifkan praktik drg. Heidi Mariska di Cabang Alpha?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Dokter ini tidak lagi tampil di jadwal pasien cabang ini dan tidak dibuatkan sesi baru di sana. Anda tidak dapat mengoperasikan praktik ini sampai diaktifkan lagi.',
            ),
        ).not.toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        expect(
            screen.getByRole('button', { name: 'Nonaktifkan praktik' }),
        ).not.toBeNull();
    });

    it('nonaktif: judul aktifkan kembali + kalimat akibat + aksi "Aktifkan kembali"', () => {
        renderDialog(false);

        expect(
            screen.getByRole('dialog', {
                name: 'Aktifkan kembali praktik drg. Heidi Mariska di Cabang Alpha?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Dokter ini tampil lagi di jadwal pasien cabang ini dan sesi baru diterbitkan sesuai jadwalnya.',
            ),
        ).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Aktifkan kembali' }),
        ).not.toBeNull();
    });

    it('konfirmasi mengirim PATCH ke route per cabang dengan is_active kebalikan; galat is_active tampil di dalam dialog', () => {
        renderDialog(true);
        fireEvent.click(
            screen.getByRole('button', { name: 'Nonaktifkan praktik' }),
        );

        expect(patch.mock.calls[0][0]).toBe(
            '/admin/doctors/5/branches/2/status',
        );
        expect(patch.mock.calls[0][1]).toEqual({ is_active: false });
        act(() => {
            patch.mock.calls[0][2].onError({
                is_active:
                    'Cabang Cabang Alpha masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.',
            });
        });
        expect(
            screen.getByText(
                'Cabang Cabang Alpha masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu.',
            ),
        ).not.toBeNull();
    });
});
