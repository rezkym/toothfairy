import {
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

import { DeleteOpeningExceptionDialog } from '@/components/branches/delete-opening-exception-dialog';

const router = vi.hoisted(() => ({ delete: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router }));

// PK-15, D-621 (design/04-components/05-overlays-feedback.md §1, design/05-ux-writing.md §8.2): konfirmasi hapus pengecualian — judul menyebut tanggal,
// satu kalimat akibat, "Kembali" (fokus awal) dan "Hapus pengecualian" (destruktif); galat 422 tampil di dalam dialog, bukan toast ganda.
const onDeleted = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
});

afterEach(() => {
    cleanup();
    router.delete.mockReset();
    onDeleted.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderDialog() {
    return render(
        <DeleteOpeningExceptionDialog
            branch={{ id: 4, name: 'Cabang Alpha' }}
            exception={{ id: 12, date: '2026-12-25' }}
            open
            onOpenChange={onOpenChange}
            onDeleted={onDeleted}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('DeleteOpeningExceptionDialog (D-621)', () => {
    it('judul menyebut tanggal, satu kalimat akibat, tombol Kembali dan Hapus pengecualian (destruktif)', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', {
                name: 'Hapus pengecualian 25 Des 2026?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Jam buka tanggal itu kembali mengikuti jam buka mingguan.',
            ),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Hapus pengecualian' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
    });

    it('fokus awal di tombol "Kembali"', async () => {
        renderDialog();

        await waitFor(() =>
            expect(document.activeElement).toBe(
                screen.getByRole('button', { name: 'Kembali' }),
            ),
        );
    });

    it('Hapus pengecualian mengirim DELETE ke admin/branches/{id}/opening-exceptions/{id}; sukses menutup dan memanggil onDeleted', () => {
        renderDialog();

        fireEvent.click(
            screen.getByRole('button', { name: 'Hapus pengecualian' }),
        );

        expect(router.delete).toHaveBeenCalledTimes(1);
        expect(router.delete.mock.calls[0][0]).toBe(
            '/admin/branches/4/opening-exceptions/12',
        );
        router.delete.mock.calls[0][1].onSuccess();
        expect(onDeleted).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat bisnis (tanggal sudah lewat) tampil sebagai alert di dalam dialog', async () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Hapus pengecualian' }),
        );

        router.delete.mock.calls[0][1].onError({
            date: 'Pengecualian yang tanggalnya sudah lewat tidak dapat diubah atau dihapus.',
        });

        const alert = await screen.findByRole('alert');
        expect(alert.textContent).toContain(
            'Pengecualian yang tanggalnya sudah lewat tidak dapat diubah atau dihapus.',
        );
    });
});
