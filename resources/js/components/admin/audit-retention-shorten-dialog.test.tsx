import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AuditRetentionShortenDialog } from '@/components/admin/audit-retention-shorten-dialog';
import type { ShortenTarget } from '@/components/admin/audit-retention-shorten-dialog';

// Harapan dari domains/11-admin-settings/ui.md §2.A, §4.A dan D-605 (dialog "Perpendek masa simpan {kelompok}?": judul menyebut
// kelompok, dua kalimat akibat dengan perkiraan jumlah format id-ID, n=0 punya teks sendiri; "Kembali" outline dengan fokus awal +
// aksi destructive "Perpendek masa simpan"; galat server = alert danger di dalam dialog), design/04-components/05-overlays-feedback.md §1
// (dialog konfirmasi merusak) dan design/05-ux-writing.md §2 (kalimat kedua = jalan keluar).
const onOpenChange = vi.fn();
const onConfirm = vi.fn();

afterEach(() => {
    cleanup();
    onOpenChange.mockReset();
    onConfirm.mockReset();
});

/** Isi dialog dirender di portal; dicari lewat `data-test`. */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);
    if (element === null) {
        throw new Error(`data-test ${id} tidak ada`);
    }

    return element;
}

const TARGET: ShortenTarget = {
    logName: 'auth',
    label: 'Akun & login',
    retention: 3,
    estimate: 1234,
};

function renderDialog(
    props: {
        target?: ShortenTarget | null;
        processing?: boolean;
        error?: string;
    } = {},
) {
    return render(
        <AuditRetentionShortenDialog
            target={props.target === undefined ? TARGET : props.target}
            open
            processing={props.processing ?? false}
            error={props.error}
            onConfirm={onConfirm}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('AuditRetentionShortenDialog (D-605)', () => {
    it('D-605, ui.md §2.A, §4.A: judul menyebut kelompok dan pilihan baru', () => {
        renderDialog();

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Perpendek masa simpan Akun & login?'),
        ).not.toBeNull();
    });

    it('D-605: n > 0: dua kalimat dengan perkiraan jumlah berformat id-ID dan pilihan baru; kalimat kedua = jalan keluar', () => {
        renderDialog();

        const body = byTest('audit-retention-dialog-body');
        expect(body.textContent).toBe(
            'Sekitar 1.234 catatan yang lebih lama dari 3 tahun akan dihapus pada pembersihan berikutnya pukul 03.00 dan tidak bisa dikembalikan. Sebelum jam itu, Anda masih dapat mengembalikan pengaturan ini.',
        );
        expect(
            body.querySelector('.tabular-nums')?.textContent,
            'angka memakai tabular-nums',
        ).toBe('1.234');
    });

    it('D-605: n = 0: teks tersendiri tanpa kata "Sekitar"', () => {
        renderDialog({ target: { ...TARGET, estimate: 0, retention: 5 } });

        expect(byTest('audit-retention-dialog-body').textContent).toBe(
            'Tidak ada catatan yang saat ini lebih lama dari 5 tahun. Catatan yang melewati batas baru akan dihapus pada pembersihan harian pukul 03.00 dan tidak bisa dikembalikan.',
        );
    });

    it('D-605: pilihan 1 tahun memakai kata "1 tahun" di teks', () => {
        renderDialog({ target: { ...TARGET, retention: 1, estimate: 7 } });

        expect(byTest('audit-retention-dialog-body').textContent).toContain(
            'lebih lama dari 1 tahun akan dihapus',
        );
    });

    it('D-605, design/04-components/05-overlays-feedback.md §1: "Kembali" outline dan "Perpendek masa simpan" destructive', () => {
        renderDialog();

        const back = screen.getByRole('button', { name: 'Kembali' });
        const confirm = screen.getByRole('button', {
            name: 'Perpendek masa simpan',
        });
        expect(back.getAttribute('data-variant')).toBe('outline');
        expect(confirm.getAttribute('data-variant')).toBe('destructive');
    });

    it('design/04-components/05-overlays-feedback.md §1: fokus awal di "Kembali" (aksi merusak)', () => {
        renderDialog();

        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
    });

    it('D-605: "Kembali" menutup dialog tanpa mengirim apa pun', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(onConfirm).not.toHaveBeenCalled();
    });

    it('D-605: "Perpendek masa simpan" memanggil onConfirm', () => {
        renderDialog();

        fireEvent.click(
            screen.getByRole('button', { name: 'Perpendek masa simpan' }),
        );

        expect(onConfirm).toHaveBeenCalledTimes(1);
    });

    it('D-605: saat memproses, tombol konfirmasi nonaktif dan menampilkan spinner', () => {
        renderDialog({ processing: true });

        // Spinner (role status, "Loading") ikut masuk nama aksesibel tombol, jadi dicari lewat data-test.
        const confirm = byTest(
            'audit-retention-dialog-confirm',
        ) as HTMLButtonElement;
        expect(confirm.disabled).toBe(true);
        expect(confirm.textContent).toContain('Perpendek masa simpan');
        expect(confirm.querySelector('[role="status"]')).not.toBeNull();
    });

    it('design/04-components/05-overlays-feedback.md §7, D-605: galat server tampil sebagai alert danger di dalam dialog', () => {
        renderDialog({ error: 'Konfirmasi dulu: contoh galat.' });

        const alert = byTest('audit-retention-dialog-error');
        expect(alert.getAttribute('data-variant')).toBe('danger');
        expect(alert.textContent).toContain('Konfirmasi dulu: contoh galat.');
    });

    it('tanpa galat, alert tidak ada', () => {
        renderDialog();

        expect(
            document.querySelector(
                '[data-test="audit-retention-dialog-error"]',
            ),
        ).toBeNull();
    });
});
