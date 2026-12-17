import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RemoveSessionDelayDialog } from '@/components/queue/remove-session-delay-dialog';

const del = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { delete: del } }));

// Harapan dari domains/05-queue/ui.md §2 dan §4 (tombol "Hapus" pada baris tanda), D-715 (05-queue/spec.md §7: teks konfirmasi), domains/05-queue/backend.md §7
// (DELETE staff.queue.delay.destroy; galat 422 `status`; toast sukses dari flash server), design/04-components/05-overlays-feedback.md §1 (aksi merusak: fokus awal di
// "Kembali", varian destructive hanya di dialog) dan §7 (galat bisnis = alert danger di dalam dialog), design/05-ux-writing.md §4 dan §8.
const onOpenChange = vi.fn();
const onRemoved = vi.fn();

afterEach(() => {
    cleanup();
    del.mockReset();
    onOpenChange.mockReset();
    onRemoved.mockReset();
});

function renderDialog() {
    return render(
        <RemoveSessionDelayDialog
            target={{ sessionId: 5 }}
            open
            onOpenChange={onOpenChange}
            onRemoved={onRemoved}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function confirm() {
    fireEvent.click(screen.getByRole('button', { name: /^Hapus/ }));
}

describe('RemoveSessionDelayDialog (D-715)', () => {
    it('judul "Hapus jadwal mundur?", satu kalimat akibat, "Kembali" outline dan "Hapus" destructive', () => {
        renderDialog();

        expect(screen.getByText('Hapus jadwal mundur?')).not.toBeNull();
        expect(
            screen.getByText(
                'Pasien di sesi ini tidak lagi melihat perkiraan mundur. Sesi lain tidak berubah.',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Hapus' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
    });

    it('aksi merusak: fokus awal di "Kembali"', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement).toBe(
                screen.getByRole('button', { name: 'Kembali' }),
            ),
        );
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(del).not.toHaveBeenCalled();
    });

    it('"Hapus" → DELETE /staff/queue/{id}/delay dengan preserveScroll', () => {
        renderDialog();
        confirm();

        expect(del).toHaveBeenCalledTimes(1);
        expect(del.mock.calls[0][0]).toBe('/staff/queue/5/delay');
        expect(del.mock.calls[0][1]).toMatchObject({ preserveScroll: true });
    });

    it('memproses: "Hapus" nonaktif; sukses memberi tahu onRemoved dan menutup dialog', () => {
        renderDialog();
        confirm();
        const options = del.mock.calls[0][1];

        act(() => {
            options.onStart();
        });
        expect(
            (screen.getByRole('button', { name: /Hapus/ }) as HTMLButtonElement)
                .disabled,
        ).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onRemoved).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422 status → alert danger di dalam dialog dan dialog tetap terbuka', () => {
        renderDialog();
        confirm();
        const options = del.mock.calls[0][1];
        const message = 'Jadwal mundur sesi ini sudah tidak aktif.';

        act(() => {
            options.onStart();
            options.onError({ status: message });
            options.onFinish();
        });

        const alert = screen.getByRole('alert');

        expect(alert.getAttribute('data-test')).toBe(
            'remove-session-delay-error',
        );
        expect(alert.textContent).toContain(message);
        expect(screen.getByRole('dialog').contains(alert)).toBe(true);
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(onRemoved).not.toHaveBeenCalled();
    });
});
