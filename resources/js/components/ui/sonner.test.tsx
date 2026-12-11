import { act, cleanup, render } from '@testing-library/react';
import { toast } from 'sonner';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { Toaster } from '@/components/ui/sonner';

afterEach(() => {
    act(() => {
        toast.dismiss();
    });
    cleanup();
});

// Sonner menambah toast lewat setTimeout, jadi tunggu satu putaran timer.
async function show(fn: () => void): Promise<void> {
    render(<Toaster />);
    await act(async () => {
        fn();
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
}

function toastElements(): HTMLElement[] {
    return Array.from(document.querySelectorAll('[data-sonner-toast]'));
}

function onlyToast(): HTMLElement {
    const [element] = toastElements();

    if (!element) {
        throw new Error('toast tidak tampil');
    }

    return element;
}

describe('Toaster (DL-48, design/04-components/05-overlays-feedback.md §7)', () => {
    it('tampil di kanan atas', async () => {
        await show(() => toast.success('Profil tersimpan.'));

        const toaster = document.querySelector('[data-sonner-toaster]');

        expect(toaster?.getAttribute('data-y-position')).toBe('top');
        expect(toaster?.getAttribute('data-x-position')).toBe('right');
    });

    it('maksimal 3 toast terlihat sekaligus', async () => {
        await show(() => {
            toast.success('Satu');
            toast.info('Dua');
            toast.warning('Tiga');
            toast.error('Empat');
        });

        const visible = toastElements().filter(
            (element) => element.getAttribute('data-visible') === 'true',
        );

        expect(toastElements()).toHaveLength(4);
        expect(visible).toHaveLength(3);
    });

    it('selalu menampilkan tombol tutup', async () => {
        await show(() => toast.info('Jadwal sesi Selasa diperbarui petugas.'));

        expect(onlyToast().querySelector('[data-close-button]')).not.toBeNull();
    });

    it('tidak memakai richColors bawaan Sonner', async () => {
        await show(() => toast.warning('Kuota sesi ini tinggal 1.'));

        expect(onlyToast().getAttribute('data-rich-colors')).toBe('false');
    });

    it('latar --card, radius 16, bayangan --shadow-float', async () => {
        await show(() => toast.success('Profil tersimpan.'));

        const toaster = document.querySelector<HTMLElement>(
            '[data-sonner-toaster]',
        );

        expect(toaster?.style.getPropertyValue('--normal-bg')).toBe(
            'var(--card)',
        );
        expect(onlyToast().className).toMatch(/\brounded-2xl\b/);
        expect(onlyToast().className).toMatch(/\bshadow-float\b/);
    });

    it('judul 14px/600 dan deskripsi 14px --muted-foreground', async () => {
        await show(() =>
            toast.success('Pendaftaran disetujui.', {
                description: 'Nomor antrean 7 untuk Siti Aminah.',
            }),
        );

        const title = onlyToast().querySelector('[data-title]');
        const description = onlyToast().querySelector('[data-description]');

        expect(title?.className).toMatch(/\btext-sm\b/);
        expect(title?.className).toMatch(/\bfont-semibold\b/);
        expect(description?.className).toMatch(/\btext-sm\b/);
        expect(description?.className).toMatch(/\btext-muted-foreground\b/);
    });

    it.each([
        ['success', 'success', 'lucide-circle-check'],
        ['info', 'info', 'lucide-info'],
        ['warning', 'warning', 'lucide-triangle-alert'],
        ['error', 'danger', 'lucide-circle-alert'],
    ] as const)(
        'jenis $0 memakai border dan ikon 20px token $1',
        async (type, token, iconClass) => {
            await show(() => toast[type]('Pesan'));

            const icon = onlyToast().querySelector('[data-icon] svg');

            expect(onlyToast().className).toMatch(
                new RegExp(`\\bborder-${token}-border\\b`),
            );
            expect(icon?.getAttribute('class')).toContain(iconClass);
            expect(icon?.getAttribute('class')).toMatch(/\bsize-5\b/);
            expect(icon?.getAttribute('class')).toMatch(
                new RegExp(`\\btext-${token}-solid\\b`),
            );
        },
    );

    it('memakai region aria-live sopan dari Sonner', async () => {
        await show(() => toast.error('Gagal menyimpan.'));

        const region = document.querySelector('section[aria-live]');

        expect(region?.getAttribute('aria-live')).toBe('polite');
    });
});
