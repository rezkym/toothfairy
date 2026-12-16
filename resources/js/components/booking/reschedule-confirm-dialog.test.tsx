import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { RescheduleConfirmDialog } from '@/components/booking/reschedule-confirm-dialog';

// Harapan dari domains/04-booking/ui.md §3.1 (dialog petugas "Pindahkan Siti Aminah ke Sel 10 Nov 08.00?"), design/04-components/05-overlays-feedback.md §1 (judul
// menyebut objek, satu kalimat akibat, "Kembali" outline kiri + aksi kanan, fokus awal "Kembali" untuk aksi merusak, Esc
// menutup), design/05-ux-writing.md §4 (kata baku "Ubah jadwal"), teks D-143 butir 6.
afterEach(() => cleanup());

function renderDialog(
    overrides: {
        onOpenChange?: (open: boolean) => void;
        onConfirm?: (reason: string) => void;
        reasonError?: string;
    } = {},
) {
    return render(
        <RescheduleConfirmDialog
            open
            onOpenChange={overrides.onOpenChange ?? (() => {})}
            onConfirm={overrides.onConfirm ?? (() => {})}
            reasonError={overrides.reasonError}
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
        expect(onConfirm).toHaveBeenCalledWith('Dokter berhalangan');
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
        expect(field.getAttribute('aria-describedby')).toBe('reason-error');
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
        renderDialog();

        const field = screen.getByLabelText('Alasan pindah jadwal');

        expect(field.hasAttribute('aria-invalid')).toBe(false);
        expect(field.hasAttribute('aria-describedby')).toBe(false);
    });
});
