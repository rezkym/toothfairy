import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { ConsentTextActivate } from '@/components/admin/consent-text-activate';

const post = vi.hoisted(() => vi.fn());
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));

vi.mock('@inertiajs/react', () => ({ router: { post } }));
vi.mock('sonner', () => ({ toast }));

// Harapan: kontrak D-216 (a) (`POST /admin/consent-texts/{id}/activate` tanpa body; sukses redirect `index` + toast server;
// tanpa key galat), design/06 §5 (dialog "Semua pengguna akan diminta menyetujui ulang"), design/04 §8.1 (judul menyebut
// objek, "Kembali" outline fokus awal, aksi `default` bukan destructive, fokus kembali ke pemicu, galat di dalam dialog,
// tanpa toast ganda §9.4), §1 (tombol nonaktif punya alasan terlihat) dan keputusan D-217 (b)/(c): tombol outline "Aktifkan"
// di header; NONAKTIF + alasan "Simpan perubahan sebagai versi baru dahulu. Yang diaktifkan hanya versi yang sudah
// tersimpan." bila editor berubah; dialog "Aktifkan versi {n} teks persetujuan?" + kalimat kedua tentang pelaku.
afterEach(() => {
    cleanup();
    post.mockReset();
    toast.success.mockReset();
    toast.error.mockReset();
});

function open(disabled = false, previouslyPublished?: boolean) {
    render(
        <ConsentTextActivate
            id={7}
            version={3}
            disabled={disabled}
            previouslyPublished={previouslyPublished}
        />,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Aktifkan' }));
}

describe('ConsentTextActivate (D-217 b, c)', () => {
    it('tombol "Aktifkan" bervarian outline (bukan tombol utama) dan dialog belum terbuka', () => {
        render(<ConsentTextActivate id={7} version={3} disabled={false} />);
        const button = screen.getByRole('button', { name: 'Aktifkan' });

        expect(button.getAttribute('data-test')).toBe(
            'activate-consent-text-button',
        );
        expect(button.className).toContain('border-input');
        expect(button.className).not.toContain('bg-primary');
        expect(screen.queryByRole('dialog')).toBeNull();
        expect(
            screen.queryByText(/Simpan perubahan sebagai versi baru dahulu/),
        ).toBeNull();
    });

    it('editor berubah: tombol nonaktif, alasan terlihat dan terhubung, dialog tidak bisa dibuka', () => {
        render(<ConsentTextActivate id={7} version={3} disabled />);
        const button = screen.getByRole('button', {
            name: 'Aktifkan',
        }) as HTMLButtonElement;
        const reason = screen.getByText(
            'Simpan perubahan sebagai versi baru dahulu. Yang diaktifkan hanya versi yang sudah tersimpan.',
        );

        expect(button.disabled).toBe(true);
        expect(button.getAttribute('aria-describedby')).toBe(reason.id);
        fireEvent.click(button);
        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('dialog: judul menyebut versi, kalimat design/06 persis, kalimat kedua pelaku, "Kembali" fokus awal, aksi bukan destructive', () => {
        open();

        expect(
            screen.getByRole('dialog', {
                name: 'Aktifkan versi 3 teks persetujuan?',
            }),
        ).not.toBeNull();
        expect(
            screen.getByText(/Semua pengguna akan diminta menyetujui ulang\./),
        ).not.toBeNull();
        expect(
            screen.getByText(
                /Anda juga akan diminta menyetujui ulang segera setelah ini\./,
            ),
        ).not.toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
        const confirm = screen.getByRole('button', {
            name: 'Aktifkan versi 3',
        });
        expect(confirm.className).not.toContain('bg-destructive');
        expect(confirm.className).toContain('bg-primary');
    });

    it('versi yang pernah diterbitkan (rollback, D-220 2): dialog berisi satu kalimat baru persis, tanpa kalimat lama dan tanpa kalimat pelaku', () => {
        open(false, true);

        expect(
            screen.getByText(
                'Pengguna yang belum pernah menyetujui versi ini akan diminta menyetujuinya.',
            ),
        ).not.toBeNull();
        expect(screen.queryByText(/Semua pengguna akan diminta/)).toBeNull();
        expect(screen.queryByText(/Anda juga akan diminta/)).toBeNull();
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Kembali' }),
        );
    });

    it('previouslyPublished=false eksplisit: kalimat lama tetap', () => {
        open(false, false);

        expect(
            screen.getByText(/Semua pengguna akan diminta menyetujui ulang\./),
        ).not.toBeNull();
        expect(
            screen.queryByText(/Pengguna yang belum pernah menyetujui/),
        ).toBeNull();
    });

    it('konfirmasi mengirim POST activate tanpa body dan menjaga scroll', () => {
        open();
        fireEvent.click(
            screen.getByRole('button', { name: 'Aktifkan versi 3' }),
        );

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/admin/consent-texts/7/activate');
        expect(post.mock.calls[0][1]).toEqual({});
        expect(post.mock.calls[0][2]).toMatchObject({ preserveScroll: true });
    });

    it('selama proses tombol konfirmasi nonaktif; galat tampil sebagai alert di dalam dialog tanpa toast', () => {
        open();
        fireEvent.click(
            screen.getByRole('button', { name: 'Aktifkan versi 3' }),
        );
        const options = post.mock.calls[0][2];

        act(() => {
            options.onStart();
        });
        // Spinner ikut masuk nama tombol saat memuat, jadi dicari dengan pola.
        expect(
            (
                screen.getByRole('button', {
                    name: /Aktifkan versi 3/,
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);

        act(() => {
            options.onError({ activate: 'Teks tidak dapat diaktifkan.' });
            options.onFinish();
        });

        expect(screen.getByRole('alert').textContent).toContain(
            'Teks tidak dapat diaktifkan.',
        );
        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(toast.error).not.toHaveBeenCalled();
    });

    it('sukses menutup dialog tanpa toast klien (toast datang dari flash server)', () => {
        open();
        fireEvent.click(
            screen.getByRole('button', { name: 'Aktifkan versi 3' }),
        );

        act(() => {
            post.mock.calls[0][2].onSuccess();
        });

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(toast.success).not.toHaveBeenCalled();
    });

    it('"Kembali" menutup dialog tanpa mengirim apa pun', () => {
        open();
        fireEvent.click(screen.getByRole('button', { name: 'Kembali' }));

        expect(screen.queryByRole('dialog')).toBeNull();
        expect(post).not.toHaveBeenCalled();
    });
});
