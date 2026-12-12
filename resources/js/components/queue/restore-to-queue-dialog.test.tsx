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
});
