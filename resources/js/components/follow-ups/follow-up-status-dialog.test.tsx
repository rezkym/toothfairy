import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { staffFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { FollowUpStatusDialog } from '@/components/follow-ups/follow-up-status-dialog';

const patch = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { patch } }));

// Harapan: design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat, "Kembali" outline + aksi; destructive untuk batal;
// fokus awal "Kembali"; 422 di dalam dialog), kontrak D-188 (PATCH `staff.follow-ups.update` {status}; completed/cancelled
// final; 422 key `status`), teks D-190 (b)(d).
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    patch.mockReset();
    onOpenChange.mockReset();
});

function renderDialog(kind: 'complete' | 'cancel') {
    return render(
        <FollowUpStatusDialog
            visitId={12}
            target={{ followUp: staffFollowUp(), kind }}
            patientName="Siti Aminah"
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('FollowUpStatusDialog (D-188, D-190)', () => {
    it('tandai selesai: judul, akibat, "Kembali" fokus awal + "Tandai selesai" utama → PATCH status completed', () => {
        renderDialog('complete');

        expect(
            screen.getByText('Tandai jadwal kontrol Siti Aminah selesai?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Jadwal yang sudah selesai tidak dapat diubah lagi.',
            ),
        ).not.toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        const confirm = screen.getByRole('button', { name: 'Tandai selesai' });
        expect(confirm.getAttribute('data-variant')).toBe('default');

        fireEvent.click(confirm);
        expect(patch).toHaveBeenCalledWith(
            '/staff/follow-ups/4',
            { status: 'completed', base_version: 1 },
            expect.anything(),
        );
    });

    it('batalkan: judul, akibat menyebut notifikasi, aksi destructive → PATCH status cancelled', () => {
        renderDialog('cancel');

        expect(
            screen.getByText('Batalkan jadwal kontrol Siti Aminah?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Pasien akan menerima notifikasi. Jadwal yang dibatalkan tidak dapat diubah lagi.',
            ),
        ).not.toBeNull();
        const confirm = screen.getByRole('button', {
            name: 'Batalkan jadwal kontrol',
        });
        expect(confirm.getAttribute('data-variant')).toBe('destructive');

        fireEvent.click(confirm);
        expect(patch).toHaveBeenCalledWith(
            '/staff/follow-ups/4',
            { status: 'cancelled', base_version: 1 },
            expect.anything(),
        );
    });

    it('422 tampil sebagai alert di dalam dialog; sukses menutup dialog', () => {
        renderDialog('cancel');
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan jadwal kontrol' }),
        );
        const options = patch.mock.calls[0][2];

        act(() => {
            options.onStart();
            options.onError({
                status: 'Tindak lanjut yang sudah selesai atau dibatalkan tidak dapat diubah.',
            });
            options.onFinish();
        });
        expect(screen.getByRole('alert').textContent).toContain(
            'Tindak lanjut yang sudah selesai atau dibatalkan tidak dapat diubah.',
        );

        act(() => {
            options.onSuccess(savedPage(4));
        });
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });
});

const VERSION_CONFLICT =
    'Catatan sudah diubah orang lain. Salin isian Anda bila masih diperlukan, lalu muat ulang.';
const UNCERTAIN =
    'Belum pasti tersimpan. Salin isian Anda bila masih diperlukan, lalu muat ulang untuk memeriksanya.';

function savedPage(followUpId: number) {
    return {
        flash: {
            saved_version: {
                kind: 'follow_up',
                visit_id: 12,
                tooth_number: null,
                follow_up_id: followUpId,
                version: 4,
            },
        },
    };
}

const conflict = () =>
    document.querySelector<HTMLElement>('[data-test="follow-up-status-error"]');

// Harapan: domains/06-clinical-records/spec.md §4.18, ui.md §2.3 (D-985).
describe('FollowUpStatusDialog: versi yang dipegang (PK-40, D-985)', () => {
    function complete() {
        fireEvent.click(screen.getByRole('button', { name: 'Tandai selesai' }));
    }

    it('tolakan versi tampil dengan "Muat ulang" dan dialog tetap terbuka', () => {
        renderDialog('complete');
        complete();
        act(() => {
            patch.mock.calls[0][2].onStart();
            patch.mock.calls[0][2].onError({ base_version: VERSION_CONFLICT });
            patch.mock.calls[0][2].onFinish();
        });

        expect(conflict()?.textContent).toBe(`${VERSION_CONFLICT}Muat ulang`);
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('sukses tanpa saved_version yang cocok tidak menutup dialog', () => {
        renderDialog('complete');
        complete();
        act(() => {
            patch.mock.calls[0][2].onSuccess({ flash: {} });
        });

        expect(onOpenChange).not.toHaveBeenCalled();
        expect(conflict()?.textContent).toBe(`${UNCERTAIN}Muat ulang`);
    });
});
