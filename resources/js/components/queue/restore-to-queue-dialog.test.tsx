import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { restorePositionOptions } from '@/components/queue/queue-options';
import type { QueueAppointment } from '@/components/queue/queue-options';
import { RestoreToQueueDialog } from '@/components/queue/restore-to-queue-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

// Harapan dari domains/05-queue/backend.md §2, §3 dan §7, domains/05-queue/spec.md §Tidak Hadir dan pemulihan D-152 (POST staff.appointments.restore body `{after_appointment_id}`, null =
// paling akhir; acuan = baris lain berstatus registered/waiting/in_service/late; galat 422 `after_appointment_id` dan
// `status`; toast sukses dari flash server), design/04-components/01-buttons-forms.md §5 (galat di bawah field + aria-describedby + fokus), design/04-components/05-overlays-feedback.md §1,
// design/04-components/05-overlays-feedback.md §7, design/05-ux-writing.md §4 ("Pulihkan ke antrean", "Kembali") dan teks D-154 butir 3 (opsi "Setelah nomor N · nama").
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    post.mockReset();
    onOpenChange.mockReset();
});

const NO_ACTIONS = {
    check_in: false,
    call: false,
    complete: false,
    mark_no_show: false,
    restore: false,
};

function row(
    id: number,
    status: string,
    name: string,
    queueNumber = id,
): QueueAppointment {
    return {
        id,
        queue_number: queueNumber,
        sort_order: queueNumber,
        patient_name: name,
        medical_record_number: `RM-2026-0000${id}`,
        status,
        status_label: status,
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: NO_ACTIONS,
    };
}

const TARGET = row(5, 'no_show', 'Siti Aminah');
const ROWS = [
    row(1, 'completed', 'Eka Putri'),
    row(2, 'in_service', 'Cici Rahma'),
    row(3, 'waiting', 'Budi Santoso'),
    TARGET,
    row(4, 'registered', 'Ani Lestari', 7),
    row(6, 'late', 'Dodi Pratama'),
    row(8, 'no_show', 'Lina Marlina'),
];

function renderDialog() {
    return render(
        <RestoreToQueueDialog
            target={TARGET}
            appointments={ROWS}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function confirm() {
    fireEvent.click(
        screen.getByRole('button', { name: 'Pulihkan ke antrean' }),
    );
}

describe('restorePositionOptions (D-152, D-154 butir 3)', () => {
    it('"Paling akhir" lalu "Setelah nomor N · nama" untuk baris lain registered/waiting/in_service/late, urut tampilan', () => {
        expect(restorePositionOptions(ROWS, TARGET.id)).toEqual([
            { value: 'last', label: 'Paling akhir' },
            { value: '2', label: 'Setelah nomor 2 · Cici Rahma' },
            { value: '3', label: 'Setelah nomor 3 · Budi Santoso' },
            { value: '4', label: 'Setelah nomor 7 · Ani Lestari' },
            { value: '6', label: 'Setelah nomor 6 · Dodi Pratama' },
        ]);
    });

    it('baris itu sendiri tidak menjadi acuan', () => {
        const late = row(6, 'late', 'Dodi Pratama');

        expect(
            restorePositionOptions([late, row(3, 'waiting', 'Budi')], 6),
        ).toEqual([
            { value: 'last', label: 'Paling akhir' },
            { value: '3', label: 'Setelah nomor 3 · Budi' },
        ]);
    });
});

describe('RestoreToQueueDialog (D-152, D-154 butir 3)', () => {
    it('judul menyebut pasien, satu kalimat akibat, pemilih "Posisi di antrean" berisi "Paling akhir", tombol "Kembali" dan "Pulihkan ke antrean" utama', () => {
        renderDialog();

        expect(
            screen.getByText('Pulihkan Siti Aminah ke antrean?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Status menjadi Menunggu. Nomor antrean tidak berubah.',
            ),
        ).not.toBeNull();
        const field = screen.getByLabelText('Posisi di antrean');
        expect(field.textContent).toContain('Paling akhir');
        expect(
            screen
                .getByRole('button', { name: 'Kembali' })
                .getAttribute('data-variant'),
        ).toBe('outline');
        expect(
            screen
                .getByRole('button', { name: 'Pulihkan ke antrean' })
                .getAttribute('data-variant'),
        ).toBe('default');
    });

    it('fokus awal di pemilih posisi (bukan aksi merusak)', async () => {
        renderDialog();

        await vi.waitFor(() =>
            expect(document.activeElement?.id).toBe('after_appointment_id'),
        );
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(post).not.toHaveBeenCalled();
    });

    it('default "Paling akhir" → POST /staff/appointments/{id}/restore dengan {after_appointment_id: null}', () => {
        renderDialog();
        confirm();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/appointments/5/restore');
        expect(post.mock.calls[0][1]).toEqual({ after_appointment_id: null });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('memproses: tombol aksi nonaktif; sukses menutup dialog', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
        expect(
            (
                screen.getByRole('button', {
                    name: /Pulihkan ke antrean/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            options.onSuccess();
            options.onFinish();
        });

        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat 422 after_appointment_id → pesan di bawah pemilih, terhubung, fokus ke pemilih, dialog tetap terbuka', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];
        const message = 'Pilih pasien lain yang masih ada di antrean sesi ini.';

        act(() => {
            options.onStart();
            options.onError({ after_appointment_id: message });
            options.onFinish();
        });

        const field = screen.getByLabelText('Posisi di antrean');
        expect(
            document.getElementById('after_appointment_id-error')?.textContent,
        ).toBe(message);
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'after_appointment_id-error',
        );
        expect(document.activeElement).toBe(field);
        expect(
            document.querySelector('[data-test="restore-error"]'),
        ).toBeNull();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('galat 422 status → alert danger di dalam dialog', () => {
        renderDialog();
        confirm();
        const options = post.mock.calls[0][2];
        const message =
            'Status pendaftaran tidak dapat diubah dari "Menunggu" ke "Menunggu".';

        act(() => {
            options.onStart();
            options.onError({ status: message });
            options.onFinish();
        });

        const alert = screen.getByRole('alert');
        expect(alert.textContent).toContain(message);
        expect(alert.getAttribute('data-test')).toBe('restore-error');
        expect(screen.getByRole('dialog')).not.toBeNull();
    });

    // D-640 (domains/05-queue/spec.md §Tidak Hadir dan pemulihan, domains/05-queue/ui.md): sesi penuh = dialog konfirmasi "Sesi sudah penuh"
    // dengan pesan server apa adanya, "Kembali" (outline, fokus awal) dan "Tetap pulihkan" (satu-satunya utama).
    describe('sesi sudah penuh (D-640)', () => {
        const FULL =
            'Kuota sesi ini sudah penuh. Konfirmasi untuk tetap memulihkan Siti Aminah ke antrean.';

        function openFullConfirmation() {
            renderDialog();
            confirm();
            const options = post.mock.calls[0][2];

            act(() => {
                options.onStart();
                options.onError({ confirm_full_session: FULL });
                options.onFinish();
            });
        }

        it('galat confirm_full_session membuka konfirmasi "Sesi sudah penuh" dengan pesan server tepat sekali, bukan Alert', () => {
            openFullConfirmation();

            expect(screen.getByText('Sesi sudah penuh')).not.toBeNull();
            expect(screen.getAllByText(FULL)).toHaveLength(1);
            expect(screen.queryByRole('alert')).toBeNull();
            expect(
                document.querySelector('[data-test="restore-error"]'),
            ).toBeNull();
            expect(
                screen
                    .getByRole('button', { name: 'Kembali' })
                    .getAttribute('data-variant'),
            ).toBe('outline');
            expect(
                screen
                    .getByRole('button', { name: 'Tetap pulihkan' })
                    .getAttribute('data-variant'),
            ).toBe('default');
            expect(
                screen.queryByRole('button', { name: 'Pulihkan ke antrean' }),
            ).toBeNull();
            expect(onOpenChange).not.toHaveBeenCalled();
        });

        it('fokus awal konfirmasi di "Kembali"', async () => {
            openFullConfirmation();

            await vi.waitFor(() =>
                expect(document.activeElement).toBe(
                    screen.getByRole('button', { name: 'Kembali' }),
                ),
            );
        });

        it('"Tetap pulihkan" mengirim ulang permintaan sama dengan confirm_full_session true (boolean) dan posisi yang sama', () => {
            openFullConfirmation();
            fireEvent.click(
                screen.getByRole('button', { name: 'Tetap pulihkan' }),
            );

            expect(post).toHaveBeenCalledTimes(2);
            expect(post.mock.calls[1][0]).toBe('/staff/appointments/5/restore');
            expect(post.mock.calls[1][1]).toEqual({
                after_appointment_id: null,
                confirm_full_session: true,
            });
        });

        it('"Kembali" menutup tanpa mengirim apa pun; permintaan pertama tidak membawa confirm_full_session', () => {
            openFullConfirmation();
            expect(post.mock.calls[0][1]).toEqual({
                after_appointment_id: null,
            });
            fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

            expect(onOpenChange).toHaveBeenCalledWith(false);
            expect(post).toHaveBeenCalledTimes(1);
        });

        it('memproses konfirmasi: pesan tidak hilang dan tombol nonaktif; sukses menutup dialog', () => {
            openFullConfirmation();
            fireEvent.click(
                screen.getByRole('button', { name: 'Tetap pulihkan' }),
            );
            const options = post.mock.calls[1][2];

            act(() => {
                options.onStart();
            });
            expect(screen.getAllByText(FULL)).toHaveLength(1);
            expect(
                (
                    screen.getByRole('button', {
                        name: /Tetap pulihkan/,
                    }) as HTMLButtonElement
                ).disabled,
            ).toBe(true);

            act(() => {
                options.onSuccess();
                options.onFinish();
            });
            expect(onOpenChange).toHaveBeenCalledWith(false);
        });

        it('galat lain saat konfirmasi (mis. bentrok jam) kembali ke formulir dengan Alert danger', () => {
            openFullConfirmation();
            fireEvent.click(
                screen.getByRole('button', { name: 'Tetap pulihkan' }),
            );
            const options = post.mock.calls[1][2];
            const message =
                'Siti Aminah sudah punya pendaftaran lain di jam yang sama.';

            act(() => {
                options.onStart();
                options.onError({ status: message });
                options.onFinish();
            });

            expect(screen.getByRole('alert').textContent).toContain(message);
            expect(screen.queryByText('Sesi sudah penuh')).toBeNull();
            expect(
                screen.getByRole('button', { name: 'Pulihkan ke antrean' }),
            ).not.toBeNull();
        });
    });
});
