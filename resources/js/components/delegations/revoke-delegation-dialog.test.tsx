import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RevokeDelegationDialog } from '@/components/delegations/revoke-delegation-dialog';

const destroy = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { delete: destroy } }));

// Harapan: design/04-components/05-overlays-feedback.md §1 (cabut delegasi wajib dialog; judul menyebut objek, satu kalimat akibat, "Kembali" outline kiri +
// aksi destructive kanan, fokus awal "Kembali"), kontrak D-169 (DELETE staff.delegations.destroy; 422 key `delegation`
// "Delegasi ini sudah dicabut."; toast dari flash server), teks D-171 (c) (pola D-87).
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    destroy.mockReset();
    onOpenChange.mockReset();
});

function renderDialog() {
    return render(
        <RevokeDelegationDialog
            target={{
                id: 5,
                assistant_name: 'Sari Asisten',
                branch_name: 'Cabang Makassar',
            }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('RevokeDelegationDialog (D-169, D-171)', () => {
    it('judul menyebut asisten, satu kalimat akibat menyebut cabang, "Kembali" outline + "Cabut delegasi" destructive', () => {
        renderDialog();

        expect(screen.getByText('Cabut delegasi Sari Asisten?')).not.toBeNull();
        expect(
            screen.getByText(
                'Sari Asisten tidak dapat lagi mengubah catatan medis lewat delegasi ini di Cabang Makassar.',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Cabut delegasi' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
    });

    it('fokus awal di "Kembali" (aksi merusak, design/04-components/05-overlays-feedback.md §1)', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('data-test')).toBe(
                'cancel-revoke-delegation-button',
            ),
        );
    });

    it('"Kembali" menutup tanpa mengirim apa pun', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(destroy).not.toHaveBeenCalled();
    });

    it('"Cabut delegasi" mengirim DELETE /staff/delegations/{id} dan menutup dialog saat sukses', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Cabut delegasi' }));

        expect(destroy).toHaveBeenCalledTimes(1);
        const [url, options] = destroy.mock.calls[0];
        expect(url).toBe('/staff/delegations/5');
        act(() => {
            options.onSuccess();
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422 key delegation tampil sebagai alert di dalam dialog, dialog tetap terbuka', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Cabut delegasi' }));
        const [, options] = destroy.mock.calls[0];
        act(() => {
            options.onStart();
            options.onError({ delegation: 'Delegasi ini sudah dicabut.' });
            options.onFinish();
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Delegasi ini sudah dicabut.',
        );
        expect(onOpenChange).not.toHaveBeenCalled();
    });
});
