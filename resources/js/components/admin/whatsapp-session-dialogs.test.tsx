import { router } from '@inertiajs/react';
import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import { WhatsappSessionDialog } from '@/components/admin/whatsapp-session-dialogs';

vi.mock('@inertiajs/react', () => ({
    router: { post: vi.fn(), delete: vi.fn() },
}));
afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});

const main = { session: 'main', name: 'Nomor utama (OTP)', branch: null };
const padang = {
    session: 'branch:3',
    name: 'Cabang Padang',
    branch: { id: 3, name: 'Cabang Padang' },
};
const cases = [
    [
        main,
        'reset',
        'Sambung ulang nomor utama?',
        'Tautan WhatsApp nomor utama akan diputus sehingga kode OTP dan pesan lain yang memakai nomor utama tidak terkirim sampai kode QR baru dipindai.',
        '/admin/whatsapp/main/reset',
    ],
    [
        padang,
        'reset',
        'Sambung ulang WhatsApp Cabang Padang?',
        'Tautan WhatsApp cabang ini akan diputus sehingga pesan cabang ini menunggu di antrean sampai kode QR baru dipindai.',
        '/admin/whatsapp/branches/3/reset',
    ],
    [
        main,
        'destroy',
        'Hapus sesi WhatsApp nomor utama?',
        'Tautan nomor utama akan dihapus dan kode QR baru disiapkan sehingga kode OTP dan pesan lain yang memakai nomor utama tidak terkirim sampai kode QR baru dipindai.',
        '/admin/whatsapp/main',
    ],
    [
        padang,
        'destroy',
        'Hapus sesi WhatsApp Cabang Padang?',
        'Pesan cabang ini yang masih menunggu akan ditutup gagal, cabang kembali ke Belum diatur, dan pesan baru memakai nomor utama.',
        '/admin/whatsapp/branches/3',
    ],
] as const;

for (const [row, action, title, description, url] of cases) {
    it(`D-893, D-895: ${title} Fokus aman dan satu permintaan walau diklik dua kali`, () => {
        render(
            <WhatsappSessionDialog
                row={row}
                action={action}
                onClose={vi.fn()}
            />,
        );
        const dialog = within(screen.getByRole('dialog', { name: title }));
        expect(dialog.getByText(description)).toBeTruthy();
        const back = dialog.getByRole('button', { name: 'Kembali' });
        expect(document.activeElement).toBe(back);
        expect(back.dataset.variant).toBe('outline');
        const label = action === 'reset' ? 'Sambung ulang' : 'Hapus sesi';
        const confirm = dialog.getByRole('button', { name: label });
        expect(confirm.dataset.variant).toBe('destructive');
        fireEvent.click(confirm);
        expect(confirm.hasAttribute('disabled')).toBe(true);
        expect(confirm.textContent).toBe(label);
        expect(confirm.firstElementChild).toBe(
            within(confirm).getByRole('status'),
        );
        fireEvent.click(confirm);
        if (action === 'reset') {
            expect(router.post).toHaveBeenCalledWith(
                url,
                {},
                expect.any(Object),
            );
            expect(router.post).toHaveBeenCalledTimes(1);
            expect(router.delete).not.toHaveBeenCalled();
        } else {
            expect(router.delete).toHaveBeenCalledWith(url, expect.any(Object));
            expect(router.delete).toHaveBeenCalledTimes(1);
            expect(router.post).not.toHaveBeenCalled();
        }
    });
}
