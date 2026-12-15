import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { OpeningExceptionDialog } from '@/components/branches/opening-exception-dialog';
import type { OpeningException } from '@/components/branches/opening-hours-types';

const router = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router }));

// PK-15, D-621, D-622 (design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis): dialog
// tambah/ubah pengecualian — Tanggal (type=date), Jenis (Tutup / Buka lebih lama), Jam buka dan Jam tutup hanya untuk "Buka lebih lama",
// Keterangan opsional (maks 255), satu tombol utama "Simpan pengecualian"; galat dan bantuan ditautkan aria-describedby dengan urutan galat lalu bantuan.
const EXCEPTION: OpeningException = {
    id: 12,
    date: '2026-12-30',
    is_closed: false,
    opens_at: '07:00',
    closes_at: '20:00',
    reason: 'Perpanjang',
    is_past: false,
};
const onSaved = vi.fn();
const onOpenChange = vi.fn();

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    router.post.mockReset();
    router.patch.mockReset();
    onSaved.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

function renderDialog(exception: OpeningException | null = null) {
    return render(
        <OpeningExceptionDialog
            branch={{ id: 4, name: 'Cabang Alpha' }}
            exception={exception}
            open
            onOpenChange={onOpenChange}
            onSaved={onSaved}
            onCloseAutoFocus={() => {}}
        />,
    );
}

describe('OpeningExceptionDialog (D-621)', () => {
    // design/04-components/01-buttons-forms.md §2 (segmented control): pilihan "Jenis" memakai segmen pil seperti dialog pindah akun dan filter laporan;
    // pilihan aktif mengganti latar dan warna teks, tidak hanya latar pucat.
    it('"Jenis" memakai segmen pil: trek muted membulat dan pilihan aktif berlatar warna tab aktif dengan teks terang', () => {
        renderDialog();

        const closed = screen.getByRole('radio', { name: 'Tutup' });
        const group = closed.parentElement!;

        expect(group.className).toContain('rounded-full');
        expect(group.className).toContain('bg-muted');
        [
            closed,
            screen.getByRole('radio', { name: 'Buka lebih lama' }),
        ].forEach((item) => {
            expect(item.className).toContain('rounded-full');
            expect(item.className).toContain('data-[state=on]:bg-tab-active');
            expect(item.className).toContain(
                'data-[state=on]:text-primary-foreground',
            );
        });
    });

    it('tambah: judul, isian Tanggal bertipe date, Jenis Tutup terpilih, tanpa isian jam, Keterangan opsional, satu tombol utama', () => {
        renderDialog();

        expect(
            screen.getByRole('dialog', { name: 'Tambah pengecualian' }),
        ).not.toBeNull();
        expect(screen.getByLabelText('Tanggal').getAttribute('type')).toBe(
            'date',
        );
        expect(
            screen
                .getByRole('radio', { name: 'Tutup' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('radio', { name: 'Buka lebih lama' })
                .getAttribute('aria-checked'),
        ).toBe('false');
        expect(screen.queryByLabelText('Jam buka')).toBeNull();
        expect(screen.queryByLabelText('Jam tutup')).toBeNull();
        expect(
            screen.getByLabelText(/Keterangan/).getAttribute('maxlength'),
        ).toBe('255');
        expect(screen.getByText(/opsional/)).not.toBeNull();
        expect(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        ).not.toBeNull();
    });

    // Selaras dengan `branch-sheet.tsx`: "(opsional)" memakai span `font-normal text-muted-foreground`, teks tetap "Keterangan (opsional)".
    it('Keterangan: "(opsional)" memakai gaya span yang sama dengan sheet cabang', () => {
        renderDialog();

        const marker = screen.getByText('(opsional)');

        expect(marker.tagName).toBe('SPAN');
        expect(marker.className).toContain('font-normal');
        expect(marker.className).toContain('text-muted-foreground');
        expect(screen.getByLabelText(/Keterangan/).id).toBe('reason');
    });

    it('memilih "Buka lebih lama" menampilkan Jam buka dan Jam tutup bertipe time', () => {
        renderDialog();

        fireEvent.click(screen.getByRole('radio', { name: 'Buka lebih lama' }));

        expect(screen.getByLabelText('Jam buka').getAttribute('type')).toBe(
            'time',
        );
        expect(screen.getByLabelText('Jam tutup').getAttribute('type')).toBe(
            'time',
        );
    });

    it('tambah tutup: POST admin/branches/{id}/opening-exceptions dengan jam null', () => {
        renderDialog();

        fireEvent.change(screen.getByLabelText('Tanggal'), {
            target: { value: '2026-12-25' },
        });
        fireEvent.change(screen.getByLabelText(/Keterangan/), {
            target: { value: 'Natal' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        expect(router.post).toHaveBeenCalledTimes(1);
        const [url, data] = router.post.mock.calls[0];
        expect(url).toBe('/admin/branches/4/opening-exceptions');
        expect(data).toEqual({
            date: '2026-12-25',
            is_closed: true,
            opens_at: null,
            closes_at: null,
            reason: 'Natal',
        });
    });

    it('ubah: judul "Ubah pengecualian", terisi dari baris, PATCH ke admin/branches/{id}/opening-exceptions/{id}', () => {
        renderDialog(EXCEPTION);

        expect(
            screen.getByRole('dialog', { name: 'Ubah pengecualian' }),
        ).not.toBeNull();
        expect(
            (screen.getByLabelText('Tanggal') as HTMLInputElement).value,
        ).toBe('2026-12-30');
        expect(
            screen
                .getByRole('radio', { name: 'Buka lebih lama' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            (screen.getByLabelText('Jam buka') as HTMLInputElement).value,
        ).toBe('07:00');
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        const [url, data] = router.patch.mock.calls[0];
        expect(url).toBe('/admin/branches/4/opening-exceptions/12');
        expect(data).toEqual({
            date: '2026-12-30',
            is_closed: false,
            opens_at: '07:00',
            closes_at: '20:00',
            reason: 'Perpanjang',
        });
    });

    it('sukses menutup dialog dan memanggil onSaved', () => {
        renderDialog();
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        router.post.mock.calls[0][2].onSuccess();

        expect(onSaved).toHaveBeenCalledTimes(1);
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('galat per kolom tampil di bawah isian, aria-invalid, dan aria-describedby berurutan galat lalu bantuan', async () => {
        renderDialog(EXCEPTION);
        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );

        router.patch.mock.calls[0][2].onError({
            date: 'Tanggal sudah dipakai.',
            opens_at:
                'Jam buka lebih lama harus mencakup jam buka mingguan hari itu dan lebih panjang darinya.',
        });

        const date = screen.getByLabelText('Tanggal');
        expect(
            await screen.findByText('Tanggal sudah dipakai.'),
        ).not.toBeNull();
        expect(date.getAttribute('aria-invalid')).toBe('true');
        expect(date.getAttribute('aria-describedby')).toBe('date-error');
        const opens = screen.getByLabelText('Jam buka');
        expect(opens.getAttribute('aria-invalid')).toBe('true');
        expect(opens.getAttribute('aria-describedby')).toBe(
            'opens_at-error opens_at-help',
        );
        expect(document.getElementById('opens_at-help')?.textContent).toMatch(
            /jam buka mingguan/,
        );
    });

    it('tanpa galat aria-describedby hanya menunjuk bantuan', () => {
        renderDialog(EXCEPTION);

        expect(
            screen.getByLabelText('Jam buka').getAttribute('aria-describedby'),
        ).toBe('opens_at-help');
    });
    it('Keterangan memuat petunjuk privasi baku (design/05-ux-writing.md §14.3) yang ditautkan aria-describedby berurutan galat lalu bantuan', async () => {
        renderDialog();

        const reason = screen.getByLabelText(/Keterangan/);
        expect(document.getElementById('reason-hint')?.textContent).toBe(
            'Jangan menulis NIK, alamat, atau data medis.',
        );
        expect(reason.getAttribute('aria-describedby')).toBe('reason-hint');

        fireEvent.click(
            screen.getByRole('button', { name: 'Simpan pengecualian' }),
        );
        router.post.mock.calls[0][2].onError({
            reason: 'Keterangan tidak boleh lebih dari 255 karakter.',
        });

        expect(
            await screen.findByText(
                'Keterangan tidak boleh lebih dari 255 karakter.',
            ),
        ).not.toBeNull();
        expect(reason.getAttribute('aria-describedby')).toBe(
            'reason-error reason-hint',
        );
    });
});
