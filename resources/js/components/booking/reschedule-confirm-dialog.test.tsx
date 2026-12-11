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
        onConfirm?: () => void;
    } = {},
) {
    return render(
        <RescheduleConfirmDialog
            open
            onOpenChange={overrides.onOpenChange ?? (() => {})}
            onConfirm={overrides.onConfirm ?? (() => {})}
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

    it('"Ubah jadwal" memanggil onConfirm; "Kembali" dan Esc memanggil onOpenChange(false) tanpa onConfirm', () => {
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

        fireEvent.click(screen.getByRole('button', { name: 'Ubah jadwal' }));
        expect(onConfirm).toHaveBeenCalledTimes(1);
    });
});
