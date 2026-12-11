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

import { RevokeInviteDialog } from '@/components/assistants/revoke-invite-dialog';

const del = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { delete: del } }));

// MT-T10.5-02 bagian 1 (jalur M11, D-249; D-237 butir 4, D-241 butir 1, design/04-components/05-overlays-feedback.md §1): dialog "Batalkan undangan?" —
// menyebut cabang dan kedaluwarsa tanpa kode; DELETE staff/assistant-invites/{id} tanpa body; galat `invite` tampil di dalam dialog.
const TARGET = {
    id: 12,
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Jakarta',
    expires_at: '2036-11-15T05:00:00.000Z',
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
    del.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderDialog() {
    return render(
        <RevokeInviteDialog
            target={TARGET}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('RevokeInviteDialog (D-237 butir 4)', () => {
    it('judul "Batalkan undangan?", kalimat akibat menyebut cabang dan kedaluwarsa, tanpa kode', () => {
        renderDialog();

        expect(
            screen.getByRole('heading', { name: 'Batalkan undangan?' }),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Undangan untuk Cabang Cempaka (berlaku sampai 15 Nov 2036, 12.00 WIB) tidak dapat dipakai lagi. Kode yang sudah Anda berikan menjadi tidak berlaku.',
            ),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Batalkan undangan' }),
        ).not.toBeNull();
    });

    it('fokus awal di "Kembali" dan "Kembali" menutup tanpa mengirim', () => {
        renderDialog();

        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(del).not.toHaveBeenCalled();
    });

    it('konfirmasi mengirim DELETE ke URL undangan tanpa body', () => {
        renderDialog();

        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan undangan' }),
        );

        expect(del).toHaveBeenCalledTimes(1);
        expect(del.mock.calls[0][0]).toBe('/staff/assistant-invites/12');
        expect(del.mock.calls[0][1].data).toBeUndefined();
    });

    it('sukses menutup dialog (toast dari flash server)', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan undangan' }),
        );

        act(() => {
            del.mock.calls[0][1].onSuccess();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422 `invite` tampil sebagai alert di dalam dialog dan dialog tetap terbuka', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan undangan' }),
        );

        act(() => {
            del.mock.calls[0][1].onError({
                invite: 'Undangan ini tidak dapat dicabut.',
            });
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Undangan ini tidak dapat dicabut.',
        );
        expect(onOpenChange).not.toHaveBeenCalledWith(false);
    });
});

// D-330: query halaman `staff/assistants` ikut permintaan DELETE agar server kembali ke segmen/halaman/cari yang sama.
describe('RevokeInviteDialog — query halaman (D-330)', () => {
    it('query halaman ditambahkan ke alamat DELETE; tanpa query alamat polos', () => {
        const { unmount } = render(
            <RevokeInviteDialog
                target={TARGET}
                open
                onOpenChange={onOpenChange}
                onCloseAutoFocus={() => {}}
                query={{ tab: 'undangan', q: 'cempaka', invites_page: '2' }}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan undangan' }),
        );

        expect(del.mock.calls[0][0]).toBe(
            '/staff/assistant-invites/12?tab=undangan&q=cempaka&invites_page=2',
        );
        unmount();
        del.mockReset();

        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan undangan' }),
        );

        expect(del.mock.calls[0][0]).toBe('/staff/assistant-invites/12');
    });
});
