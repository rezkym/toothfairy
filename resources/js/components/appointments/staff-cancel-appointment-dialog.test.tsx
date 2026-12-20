import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    resetRecipientsHook,
    recipientsHookControl,
    recipientsState,
    BUDI,
    JOKO,
} from '@/components/whatsapp/whatsapp-test-fixtures';

import { StaffCancelAppointmentDialog } from '@/components/appointments/staff-cancel-appointment-dialog';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({ router: { post } }));

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/components/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Harapan dari domains/04-booking/backend.md §2 D-141 (POST staff.appointments.cancel body `{cancellation_reason}` string max255;
// 422 `cancellation_reason`/`status`; toast sukses dari flash server), design/04-components/05-overlays-feedback.md §1 (judul menyebut objek, satu
// kalimat akibat, field alasan wajib, "Kembali" outline kiri + aksi destructive kanan, fokus awal "Kembali"), design/04-components/05-overlays-feedback.md
// §7 (galat bisnis = alert inline), design/05-ux-writing.md §8 dan teks D-142 butir 1 (jawaban orchestrator `msg_5f538fee7bb0`).
const onOpenChange = vi.fn();

afterEach(() => {
    cleanup();
    resetRecipientsHook();
    post.mockReset();
    onOpenChange.mockReset();
});

function renderDialog() {
    return render(
        <StaffCancelAppointmentDialog
            target={{ id: 7, patientName: 'Siti Aminah' }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

function submit() {
    fireEvent.click(
        screen.getByRole('button', { name: 'Batalkan pendaftaran' }),
    );
}

describe('StaffCancelAppointmentDialog (D-141, D-142 butir 1)', () => {
    it('judul menyebut pasien, satu kalimat akibat, field "Alasan pembatalan", tombol "Kembali" dan "Batalkan pendaftaran"', () => {
        renderDialog();

        expect(
            screen.getByText('Batalkan pendaftaran Siti Aminah?'),
        ).not.toBeNull();
        expect(
            screen.getByText(
                'Pemilik akun pasien akan menerima notifikasi beserta alasannya.',
            ),
        ).not.toBeNull();
        const field = screen.getByLabelText('Alasan pembatalan');
        expect(field.getAttribute('maxlength')).toBe('255');
        expect(screen.getByRole('button', { name: 'Kembali' })).not.toBeNull();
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

    it('D-220 (3): petunjuk "Jangan menulis NIK, alamat, atau data medis." di bawah "Alasan pembatalan", terhubung aria-describedby (galat lalu petunjuk saat galat)', () => {
        renderDialog();

        const hint = screen.getByText(
            'Jangan menulis NIK, alamat, atau data medis.',
        );
        expect(hint.id).toBe('cancellation_reason-hint');
        expect(hint.className).toContain('text-muted-foreground');
        const field = screen.getByLabelText('Alasan pembatalan');
        // D-845, G-6: petunjuk lama tetap, petunjuk WhatsApp sesudahnya selama Kirim dan pasien bernomor.
        expect(field.getAttribute('aria-describedby')).toBe(
            'cancellation_reason-hint cancellation_reason-whatsapp-hint',
        );

        submit();
        act(() => {
            post.mock.calls[0][2].onError({
                cancellation_reason: 'Alasan pembatalan wajib diisi.',
            });
        });

        expect(field.getAttribute('aria-describedby')).toBe(
            'cancellation_reason-error cancellation_reason-hint cancellation_reason-whatsapp-hint',
        );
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

    it('aksi → POST /staff/appointments/{id}/cancel dengan {cancellation_reason}, preserveScroll', () => {
        renderDialog();
        fireEvent.change(screen.getByLabelText('Alasan pembatalan'), {
            target: { value: 'Dokter berhalangan' },
        });
        submit();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/appointments/7/cancel');
        // D-856: pilihan Kirim ikut terkirim (bawaan Kirim, domains/09-notifications/spec.md §4.4).
        expect(post.mock.calls[0][1]).toEqual({
            cancellation_reason: 'Dokter berhalangan',
            whatsapp_send: true,
        });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('memproses: tombol aksi nonaktif; sukses menutup dialog (toast dari server)', () => {
        renderDialog();
        submit();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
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
    });

    it('galat 422 cancellation_reason → pesan di bawah field, field ditandai tidak valid dan terhubung, dialog tetap terbuka', () => {
        renderDialog();
        submit();
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
            options.onError({
                cancellation_reason: 'Alasan pembatalan wajib diisi.',
            });
            options.onFinish();
        });

        const field = screen.getByLabelText('Alasan pembatalan');
        expect(
            document.getElementById('cancellation_reason-error')?.textContent,
        ).toBe('Alasan pembatalan wajib diisi.');
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'cancellation_reason-error cancellation_reason-hint cancellation_reason-whatsapp-hint',
        );
        expect(document.activeElement).toBe(field);
        expect(document.querySelector('[data-test="cancel-error"]')).toBeNull();
        expect(onOpenChange).not.toHaveBeenCalled();
    });

    it('galat 422 status → alert danger di dalam dialog, dialog tetap terbuka', () => {
        renderDialog();
        submit();
        const options = post.mock.calls[0][2];
        const message = 'Pendaftaran ini tidak dapat dibatalkan.';

        act(() => {
            options.onStart();
            options.onError({ status: message });
            options.onFinish();
        });

        const alert = screen.getByRole('alert');
        expect(alert.textContent).toContain(message);
        expect(alert.getAttribute('data-test')).toBe('cancel-error');
        expect(onOpenChange).not.toHaveBeenCalled();
        expect(screen.getByRole('dialog')).not.toBeNull();
    });
});

// Sumber: domains/09-notifications/spec.md §4.4 butir 3 dan §4.6 butir 3, domains/09-notifications/ui.md §3.3 dan §4 (D-845, D-847,
// D-848), jawaban bukti baca G-6 (petunjuk lama tetap, petunjuk WhatsApp baris kedua hanya saat Kirim).
describe('StaffCancelAppointmentDialog — pop-up Kirim WhatsApp (D-845, D-847)', () => {
    const WHATSAPP_HINT =
        'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.';

    it('memuat pratinjau penerima untuk aksi batal dan menampilkan pilihan Kirim', () => {
        renderDialog();

        expect(recipientsHookControl.calls[0]).toEqual([[7], 'cancel']);
        expect(
            screen.getByRole('group', { name: 'Pesan WhatsApp ke pasien' }),
        ).not.toBeNull();
        expect(screen.getByText(WHATSAPP_HINT).id).toBe(
            'cancellation_reason-whatsapp-hint',
        );
    });

    it('"Jangan kirim": petunjuk WhatsApp hilang, petunjuk lama tetap, body `whatsapp_send=false`', () => {
        renderDialog();
        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.queryByText(WHATSAPP_HINT)).toBeNull();
        expect(
            screen.getByText('Jangan menulis NIK, alamat, atau data medis.'),
        ).not.toBeNull();
        expect(
            screen
                .getByLabelText('Alasan pembatalan')
                .getAttribute('aria-describedby'),
        ).toBe('cancellation_reason-hint');

        fireEvent.change(screen.getByLabelText('Alasan pembatalan'), {
            target: { value: 'Dokter berhalangan' },
        });
        submit();

        expect(post.mock.calls[0][1]).toEqual({
            cancellation_reason: 'Dokter berhalangan',
            whatsapp_send: false,
        });
    });

    it('anggota keluarga ber-HP: pilihan penerima ikut terkirim (D-848)', () => {
        recipientsHookControl.state = recipientsState('ready', [BUDI]);
        renderDialog();
        fireEvent.click(screen.getByRole('radio', { name: 'Anggota saja' }));
        fireEvent.change(screen.getByLabelText('Alasan pembatalan'), {
            target: { value: 'Dokter berhalangan' },
        });
        submit();

        expect(post.mock.calls[0][1]).toEqual({
            cancellation_reason: 'Dokter berhalangan',
            whatsapp_send: true,
            whatsapp_recipient: 'member',
        });
    });

    it('pasien tanpa nomor: petunjuk WhatsApp tidak tampil', () => {
        recipientsHookControl.state = recipientsState('ready', [JOKO]);
        renderDialog();

        expect(screen.queryByText(WHATSAPP_HINT)).toBeNull();
    });

    it('pratinjau memuat dengan Kirim: "Batalkan pendaftaran" nonaktif', () => {
        recipientsHookControl.state = recipientsState('loading');
        renderDialog();

        expect(
            screen
                .getByRole('button', { name: 'Batalkan pendaftaran' })
                .hasAttribute('disabled'),
        ).toBe(true);
    });

    it('galat 422 `whatsapp_recipient` tampil sebagai alert danger di dalam dialog', () => {
        renderDialog();
        submit();
        act(() => {
            post.mock.calls[0][2].onError({
                whatsapp_recipient:
                    'Pilih penerima pesan WhatsApp untuk Pasien 7.',
            });
        });

            expect(
            document
                .querySelector('[data-test="cancel-error"]')
                ?.textContent,
        ).toBe('Pilih penerima pesan WhatsApp untuk Pasien 7.');
    });
});
