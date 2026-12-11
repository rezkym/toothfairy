import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { SelectedAppointmentsDialog } from '@/components/appointments/selected-appointments-dialog';
import type { SelectedAction } from '@/components/appointments/selected-appointments-text';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Sumber harapan: D-271 butir 2-3 (konfirmasi Batal/Lanjutkan sebelum aksi, sebagian gagal dilaporkan lewat toast flash
// server), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat akibat, "Kembali" + aksi, fokus awal "Kembali"), §7
// (galat bisnis/validasi = alert inline), jawaban orchestrator jalur H.
const ACTION: SelectedAction = {
    buttonLabel: 'Setujui yang dipilih',
    title: (count) => `Setujui ${count} pendaftaran?`,
    description:
        'Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan.',
    confirmLabel: 'Setujui',
    confirmVariant: 'default',
    url: '/staff/appointments/approve-selected',
};

const onOpenChange = vi.fn();
const onDone = vi.fn();

afterEach(() => {
    cleanup();
    post.mockReset();
    onOpenChange.mockReset();
    onDone.mockReset();
});

function renderDialog(action: SelectedAction = ACTION) {
    return render(
        <SelectedAppointmentsDialog
            action={action}
            ids={[4, 9, 12]}
            open
            onOpenChange={onOpenChange}
            onDone={onDone}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function confirm() {
    fireEvent.click(screen.getByRole('button', { name: 'Setujui' }));
}

describe('SelectedAppointmentsDialog (D-271)', () => {
    it('judul menyebut jumlah, satu kalimat akibat, "Kembali" outline dan aksi default', () => {
        renderDialog();

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(screen.getByText('Setujui 3 pendaftaran?')).not.toBeNull();
        expect(
            screen.getByText(
                'Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan.',
            ),
        ).not.toBeNull();
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Setujui' })
                .getAttribute('data-variant'),
        ).not.toBe('destructive');
    });

    it('aksi merusak memakai tombol destructive', () => {
        renderDialog({
            ...ACTION,
            confirmLabel: 'Tandai Tidak Hadir',
            confirmVariant: 'destructive',
        });

        expect(
            screen
                .getByRole('button', { name: 'Tandai Tidak Hadir' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
    });

    it('fokus awal di "Kembali"', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('data-test')).toBe(
                'selected-appointments-back',
            ),
        );
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('aksi → POST ke url aksi dengan ids, preserveScroll', () => {
        renderDialog();
        confirm();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(
            '/staff/appointments/approve-selected',
        );
        expect(post.mock.calls[0][1]).toEqual({ ids: [4, 9, 12] });
        expect(post.mock.calls[0][2].preserveScroll).toBe(true);
    });

    it('memproses: tombol aksi nonaktif dengan spinner, sukses menutup dialog dan memanggil onDone', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });

        const button = screen.getByRole('button', {
            name: /Setujui/,
        }) as HTMLButtonElement;
        expect(button.disabled).toBe(true);
        expect(button.querySelector('svg')).not.toBeNull();

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onDone).toHaveBeenCalledTimes(1);
        expect(button.disabled).toBe(false);
    });

    it('galat validasi tampil sebagai alert danger di dalam dialog, dialog tetap terbuka', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onError({
                ids: 'Pendaftaran yang dipilih tidak boleh berisi lebih dari 20 item.',
            });
            options.onFinish();
        });

        const alert = document.querySelector(
            '[data-test="selected-appointments-error"]',
        );
        expect(alert?.textContent).toContain(
            'Pendaftaran yang dipilih tidak boleh berisi lebih dari 20 item.',
        );
        expect(alert?.getAttribute('role')).toBe('alert');
        expect(onOpenChange).not.toHaveBeenCalledWith(false);
        expect(onDone).not.toHaveBeenCalled();
    });
});
