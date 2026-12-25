import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RescheduleConfirmDialog } from '@/components/booking/reschedule-confirm-dialog';
import {
    BUDI,
    JOKO,
    recipientsHookControl,
    recipientsState,
    resetRecipientsHook,
} from '@/test-support/whatsapp/whatsapp-test-fixtures';

vi.mock(
    '@/hooks/use-whatsapp-recipients',
    async () =>
        (await import('@/test-support/whatsapp/whatsapp-test-fixtures'))
            .recipientsHookMock,
);

// Harapan dari domains/04-booking/ui.md §3.1 (dialog petugas "Pindahkan Siti Aminah ke Sel 10 Nov 08.00?"), design/04-components/05-overlays-feedback.md §1 (judul
// menyebut objek, satu kalimat akibat, "Kembali" outline kiri + aksi kanan, fokus awal "Kembali" untuk aksi merusak, Esc
// menutup), design/05-ux-writing.md §4 (kata baku "Ubah jadwal"), teks D-143 butir 6.
afterEach(() => {
    cleanup();
    resetRecipientsHook();
});

function renderDialog(
    overrides: {
        onOpenChange?: (open: boolean) => void;
        onConfirm?: (reason: string, fields: Record<string, unknown>) => void;
        reasonError?: string;
        whatsappError?: string;
    } = {},
) {
    return render(
        <RescheduleConfirmDialog
            open
            onOpenChange={overrides.onOpenChange ?? (() => {})}
            onConfirm={overrides.onConfirm ?? (() => {})}
            reasonError={overrides.reasonError}
            whatsappError={overrides.whatsappError}
            appointmentId={30}
            patientName="Siti Aminah"
            referenceNumber="BK-20261110-0030"
            session={{
                starts_at: '2026-11-10T01:00:00.000000Z',
                branch_timezone: 'Asia/Jakarta',
            }}
        />,
    );
}

describe('RescheduleConfirmDialog (domains/04-booking/ui.md §3.1, design/04-components/05-overlays-feedback.md §1, D-143 butir 6)', () => {
    it('judul menyebut pasien + sesi baru, satu kalimat akibat menyebut nomor pendaftaran lama', () => {
        renderDialog();

        const dialog = screen.getByRole('dialog', {
            name: 'Pindahkan Siti Aminah ke Sel 10 Nov 08.00?',
        });

        expect(dialog.getAttribute('data-test')).toBe(
            'reschedule-confirm-dialog',
        );
        expect(dialog.textContent).toContain(
            'Jadwal lama BK-20261110-0030 langsung dibatalkan dan pasien mendapat nomor antrean baru.',
        );
    });

    it('tombol "Kembali" (outline, fokus awal) + "Ubah jadwal" (default, bukan destructive)', () => {
        renderDialog();

        const back = screen.getByRole('button', { name: 'Kembali' });
        const confirm = screen.getByRole('button', { name: 'Ubah jadwal' });

        expect(document.activeElement).toBe(back);
        expect(back.getAttribute('data-variant')).toBe('outline');
        expect(confirm.getAttribute('data-variant')).toBe('default');
        expect(back.getAttribute('data-test')).toBe('reschedule-confirm-back');
        expect(confirm.getAttribute('data-test')).toBe(
            'reschedule-confirm-submit',
        );
    });

    it('"Ubah jadwal" memanggil onConfirm dengan alasan; "Kembali" dan Esc memanggil onOpenChange(false) tanpa onConfirm', () => {
        const onConfirm = vi.fn();
        const onOpenChange = vi.fn();
        renderDialog({ onConfirm, onOpenChange });

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));
        fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
        expect(onConfirm).not.toHaveBeenCalled();
        expect(onOpenChange.mock.calls.map(([open]) => open)).toEqual([
            false,
            false,
        ]);

        fireEvent.change(screen.getByLabelText('Alasan pindah jadwal'), {
            target: { value: 'Dokter berhalangan' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Ubah jadwal' }));
        expect(onConfirm).toHaveBeenCalledTimes(1);
        // D-856: pilihan Kirim ikut ke pemanggil (bawaan Kirim, domains/09-notifications/spec.md §4.4).
        expect(onConfirm).toHaveBeenCalledWith('Dokter berhalangan', {
            whatsapp_send: true,
        });
    });

    // D-434 (domains/04-booking/spec.md §4.7 butir 4): alasan wajib, maksimal 255, galat server di bawah field.
    it('kolom "Alasan pindah jadwal" wajib dan maksimal 255; "Ubah jadwal" nonaktif saat kosong atau hanya spasi, aktif setelah diisi', () => {
        renderDialog();

        const field = screen.getByLabelText('Alasan pindah jadwal');
        const confirm = screen.getByRole('button', { name: 'Ubah jadwal' });

        expect(field.tagName).toBe('TEXTAREA');
        expect(field.getAttribute('maxlength')).toBe('255');
        expect(field.hasAttribute('required')).toBe(true);
        expect((confirm as HTMLButtonElement).disabled).toBe(true);

        fireEvent.change(field, { target: { value: '   ' } });
        expect((confirm as HTMLButtonElement).disabled).toBe(true);

        fireEvent.change(field, { target: { value: 'Dokter berhalangan' } });
        expect((confirm as HTMLButtonElement).disabled).toBe(false);
    });

    it('"Ubah jadwal" nonaktif tidak memanggil onConfirm saat alasan kosong', () => {
        const onConfirm = vi.fn();
        renderDialog({ onConfirm });

        fireEvent.click(screen.getByRole('button', { name: 'Ubah jadwal' }));

        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('galat reason dari server tampil di bawah field, terhubung aria-describedby dan aria-invalid; fokus awal tetap "Kembali"', () => {
        renderDialog({ reasonError: 'Alasan wajib diisi.' });

        const field = screen.getByLabelText('Alasan pindah jadwal');
        const error = screen.getByText('Alasan wajib diisi.').closest('p');

        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(error?.id).toBe('reason-error');
        // D-845: petunjuk WhatsApp sesudah galat selama Kirim dan pasien bernomor.
        expect(field.getAttribute('aria-describedby')).toBe(
            'reason-error reason-whatsapp-hint',
        );
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
    });

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: setelah pengiriman gagal, fokus menuju field yang bermasalah.
    it('galat reason yang datang setelah dialog terbuka memindahkan fokus ke kolom "Alasan pindah jadwal"', () => {
        const props = {
            open: true,
            onOpenChange: () => {},
            onConfirm: () => {},
            appointmentId: 30,
            patientName: 'Siti Aminah',
            referenceNumber: 'BK-20261110-0030',
            session: {
                starts_at: '2026-11-10T01:00:00.000000Z',
                branch_timezone: 'Asia/Jakarta',
            },
        };
        const { rerender } = render(<RescheduleConfirmDialog {...props} />);

        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );

        rerender(
            <RescheduleConfirmDialog
                {...props}
                reasonError="Alasan wajib diisi."
            />,
        );

        expect(document.activeElement).toBe(
            screen.getByLabelText('Alasan pindah jadwal'),
        );
    });

    it('tanpa galat, field tidak ditandai tidak valid', () => {
        // Pasien tanpa nomor: petunjuk WhatsApp tidak tampil (D-845), jadi kolom tanpa teks bantu sama sekali seperti sebelumnya.
        recipientsHookControl.state = recipientsState('ready', [JOKO]);
        renderDialog();

        const field = screen.getByLabelText('Alasan pindah jadwal');

        expect(field.hasAttribute('aria-invalid')).toBe(false);
        expect(field.hasAttribute('aria-describedby')).toBe(false);
    });
});

// Sumber: domains/09-notifications/spec.md §4.4 butir 3 dan §4.6 butir 3, domains/09-notifications/ui.md §3.3 dan §4 (D-845, D-847, D-848).
describe('RescheduleConfirmDialog — pop-up Kirim WhatsApp (D-845, D-847)', () => {
    const WHATSAPP_HINT =
        'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.';

    it('memuat pratinjau untuk aksi pindah jadwal; petunjuk WhatsApp terhubung ke kolom alasan selama Kirim', () => {
        renderDialog();

        expect(recipientsHookControl.calls[0]).toEqual([[30], 'reschedule']);
        expect(
            screen
                .getByLabelText('Alasan pindah jadwal')
                .getAttribute('aria-describedby'),
        ).toBe('reason-whatsapp-hint');
        expect(screen.getByText(WHATSAPP_HINT)).not.toBeNull();
    });

    it('"Jangan kirim": petunjuk hilang dan pemanggil menerima `whatsapp_send=false`', () => {
        const onConfirm = vi.fn();
        renderDialog({ onConfirm });
        fireEvent.click(screen.getByRole('radio', { name: 'Jangan kirim' }));

        expect(screen.queryByText(WHATSAPP_HINT)).toBeNull();

        fireEvent.change(screen.getByLabelText('Alasan pindah jadwal'), {
            target: { value: 'Dokter berhalangan' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Ubah jadwal' }));

        expect(onConfirm).toHaveBeenCalledWith('Dokter berhalangan', {
            whatsapp_send: false,
        });
    });

    it('anggota ber-HP: pilihan penerima ikut ke pemanggil', () => {
        recipientsHookControl.state = recipientsState('ready', [BUDI]);
        const onConfirm = vi.fn();
        renderDialog({ onConfirm });
        fireEvent.change(screen.getByLabelText('Alasan pindah jadwal'), {
            target: { value: 'Dokter berhalangan' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Ubah jadwal' }));

        expect(onConfirm).toHaveBeenCalledWith('Dokter berhalangan', {
            whatsapp_send: true,
            whatsapp_recipient: 'member_and_account',
        });
    });

    it('pratinjau memuat dengan Kirim: "Ubah jadwal" nonaktif walau alasan terisi', () => {
        recipientsHookControl.state = recipientsState('loading');
        renderDialog();
        fireEvent.change(screen.getByLabelText('Alasan pindah jadwal'), {
            target: { value: 'Dokter berhalangan' },
        });

        expect(
            (
                screen.getByRole('button', {
                    name: 'Ubah jadwal',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('galat server `whatsapp_*` tampil sebagai alert danger di dalam dialog', () => {
        renderDialog({
            whatsappError: 'Pilih penerima pesan WhatsApp untuk Siti Aminah.',
        });

        expect(
            document.querySelector('[data-test="reschedule-whatsapp-error"]')
                ?.textContent,
        ).toBe('Pilih penerima pesan WhatsApp untuk Siti Aminah.');
    });
});
