import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { CancelAppointmentDialog } from '@/components/appointments/cancel-appointment-dialog';
import type { CancelTarget } from '@/components/appointments/cancel-appointment-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari domains/04-booking/backend.md §2 (D-130: POST patient.appointments.cancel tanpa input klien, galat 422 key
// `appointment_session_id`/`status`, toast sukses dari flash server), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu kalimat
// akibat, "Kembali" outline kiri + aksi destructive kanan, fokus awal "Kembali"), design/04-components/05-overlays-feedback.md §7 (galat bisnis = alert
// inline, bukan toast), design/05-ux-writing.md §4 dan §8 serta teks D-140 (jawaban orchestrator `msg_1984376d0145`).
const onOpenChange = vi.fn();
const onCancelled = vi.fn();

afterEach(() => {
    cleanup();
    post.mockReset();
    onOpenChange.mockReset();
    onCancelled.mockReset();
});

function renderDialog(
    target: CancelTarget = {
        id: 7,
        patientName: 'Siti Aminah',
        status: 'registered',
    },
) {
    return render(
        <CancelAppointmentDialog
            target={target}
            open
            onOpenChange={onOpenChange}
            onCancelled={onCancelled}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('CancelAppointmentDialog (D-130, D-140)', () => {
    it('registered: judul menyebut pasien, satu kalimat akibat, tombol "Kembali" dan "Batalkan pendaftaran"', () => {
        renderDialog();

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Batalkan pendaftaran Siti Aminah?'),
        ).not.toBeNull();
        expect(
            screen.getByText('Kuota sesi akan dibuka untuk pasien lain.'),
        ).not.toBeNull();
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        ).not.toBeNull();
        // Pasien tidak mengisi alasan (D-130: input alasan diabaikan server).
        expect(screen.queryByRole('textbox')).toBeNull();
    });

    it('pending_approval: judul "Tarik pendaftaran …?", kalimat akibat dan tombol "Tarik pendaftaran"', () => {
        renderDialog({
            id: 8,
            patientName: 'Dodi Pemilik',
            status: 'pending_approval',
        });

        expect(
            screen.getByText('Tarik pendaftaran Dodi Pemilik?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Permintaan pendaftaran ini tidak akan diproses petugas.',
            ),
        ).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Tarik pendaftaran' }),
        ).not.toBeNull();
        expect(
            screen.queryByRole('button', { name: 'Batalkan pendaftaran' }),
        ).toBeNull();
    });

    it('tombol aksi berupa varian destructive, "Kembali" outline (design/04-components/01-buttons-forms.md §1, design/04-components/05-overlays-feedback.md §1)', () => {
        renderDialog();

        expect(
            screen
                .getByRole('button', { name: 'Batalkan pendaftaran' })
                .getAttribute('data-variant'),
        ).toBe('destructive');
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
    });

    it('fokus awal di "Kembali" (aksi merusak, design/04-components/05-overlays-feedback.md §1)', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement?.getAttribute('data-test')).toBe(
                'cancel-appointment-back',
            ),
        );
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('aksi → POST /appointments/{id}/cancel tanpa input klien, preserveScroll', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/appointments/7/cancel');
        expect(post.mock.calls[0][1]).toEqual({});
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('memproses: tombol aksi nonaktif; sukses menutup dialog dan memberi tahu induk (toast dari server)', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        );
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
        // Saat memproses ada spinner (role status) di dalam tombol, jadi nama dicocokkan sebagian.
        expect(
            (
                screen.getByRole('button', {
                    name: /Batalkan pendaftaran/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onCancelled).toHaveBeenCalledTimes(1);
    });

    it.each([
        [
            'appointment_session_id',
            'Pembatalan mandiri paling lambat 60 menit sebelum sesi dimulai. Silakan hubungi klinik.',
        ],
        [
            'status',
            'Pendaftaran hanya dapat ditarik saat menunggu persetujuan atau dibatalkan saat terdaftar.',
        ],
    ])(
        'galat 422 key %s → alert danger di dalam dialog, dialog tetap terbuka, tanpa menandai sukses',
        (key, message) => {
            renderDialog();
            fireEvent.click(
                screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
            );
            const options = post.mock.calls[0][2];

            act(() => {
                options.onStart();
                options.onError({ [key]: message });
                options.onFinish();
            });

            const alert = screen.getByRole('alert');
            expect(alert.textContent).toContain(message);
            expect(alert.getAttribute('data-test')).toBe('cancel-error');
            expect(onOpenChange).not.toHaveBeenCalled();
            expect(onCancelled).not.toHaveBeenCalled();
            expect(screen.getByRole('dialog')).not.toBeNull();
            // Tombol aktif lagi setelah selesai.
            expect(
                (
                    screen.getByRole('button', {
                        name: 'Batalkan pendaftaran',
                    }) as HTMLButtonElement
                ).disabled,
            ).toBe(false);
        },
    );

    it('galat lama dibersihkan saat mencoba lagi', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
        );
        act(() => {
            post.mock.calls[0][2].onError({ status: 'Galat lama.' });
        });
        expect(screen.getByRole('alert')).not.toBeNull();

        act(() => {
            post.mock.calls[0][2].onStart();
        });
        expect(screen.queryByRole('alert')).toBeNull();
    });

    it('target null → tidak merender isi dialog', () => {
        render(
            <CancelAppointmentDialog
                target={null}
                open
                onOpenChange={onOpenChange}
                onCancelled={onCancelled}
                onCloseAutoFocus={() => {}}
            />,
        );

        expect(screen.queryByText(/pendaftaran/i)).toBeNull();
    });
});
