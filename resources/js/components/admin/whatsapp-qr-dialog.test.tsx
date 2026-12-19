import type { ComponentProps } from 'react';
import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vite-plus/test';
import { WhatsappQrDialog } from '@/components/admin/whatsapp-qr-dialog';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn(), reload: vi.fn() },
}));
afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});
type Props = ComponentProps<typeof WhatsappQrDialog>;
const qr = 'data:image/png;base64,QUJD';
function show(
    overrides: Partial<Props['pairing']> = {},
    serviceError: Props['serviceError'] = null,
) {
    render(
        <WhatsappQrDialog
            pairing={{
                session: 'branch:5',
                name: 'Cabang Bukittinggi',
                state: 'needs_pairing',
                qr: null,
                ...overrides,
            }}
            serviceError={serviceError}
        />,
    );
    expect(
        screen.getByRole('button', { name: 'Kembali' }).dataset.variant,
    ).toBe('outline');
    expect(
        screen.getByRole('button', { name: 'Muat ulang' }).dataset.variant,
    ).toBe('ghost');
    expect(screen.getByRole('button', { name: 'Tutup' })).toBeTruthy();
}
it.each([
    ['main', 'Nomor utama (OTP)', 'nomor utama'],
    ['branch:5', 'Cabang Bukittinggi', 'Cabang Bukittinggi'],
])('D-894, D-895: gambar, langkah dan catatan %s', (session, name, label) => {
    show({ session, name, qr });
    expect(
        screen.getByRole('dialog', {
            name: `Pindai kode QR WhatsApp ${label}`,
        }),
    ).toBeTruthy();
    expect(
        screen
            .getByRole('img', {
                name: `Kode QR untuk menautkan WhatsApp ${label}`,
            })
            .getAttribute('src'),
    ).toBe(qr);
    expect(screen.getByRole('list').tagName).toBe('OL');
    expect(screen.getAllByRole('listitem').map((li) => li.textContent)).toEqual(
        [
            'Buka WhatsApp di ponsel klinik.',
            'Ketuk menu Lainnya atau Pengaturan, lalu Perangkat tertaut.',
            'Ketuk Tautkan perangkat.',
            'Arahkan ponsel ke kode QR ini untuk memindainya.',
        ],
    );
    expect(
        screen.getByText(
            'Kode QR berganti secara berkala. Bila gagal dipindai, muat ulang halaman ini.',
        ),
    ).toBeTruthy();
});
it.each([
    [
        'needs_pairing',
        'Kode QR belum tersedia. Tunggu beberapa detik, lalu muat ulang halaman.',
    ],
    ['connected', 'WhatsApp Cabang Bukittinggi sudah tersambung.'],
    [
        'disconnected',
        'WhatsApp Cabang Bukittinggi terputus. Layanan mencoba menyambung kembali secara otomatis. Bila tetap terputus, gunakan Sambung ulang.',
    ],
    [
        'not_configured',
        'Cabang Bukittinggi belum punya sesi WhatsApp. Pilih Hubungkan untuk menyiapkan kode QR.',
    ],
] as const)('D-895: tanpa gambar saat %s', (state, message) => {
    show({ state });
    expect(screen.getByText(message)).toBeTruthy();
    expect(screen.queryByRole('img')).toBeNull();
});
it.each([null, 'needs_pairing'] as const)(
    'D-887: galat layanan di dialog saat status %s',
    (state) => {
        const message = 'Layanan WhatsApp tidak dapat dihubungi.';
        show({ state }, { code: 'connection_failed', message });
        const alert = screen.getByRole('alert');
        expect(alert.dataset.variant).toBe('danger');
        expect(alert.textContent).toContain('Status tidak dapat diperiksa');
        expect(alert.textContent).toContain(message);
        expect(screen.queryByText(/Kode QR belum tersedia/)).toBeNull();
        expect(screen.queryByRole('button', { name: 'Coba lagi' })).toBeNull();
    },
);
it.each(['Kembali', 'Tutup', 'Escape'])(
    'D-894: %s kembali ke status tanpa menggeser halaman',
    (control) => {
        show();
        if (control === 'Escape')
            fireEvent.keyDown(document, { key: 'Escape' });
        else fireEvent.click(screen.getByRole('button', { name: control }));
        expect(router.get).toHaveBeenCalledWith(
            '/admin/whatsapp',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    },
);
it('D-894: Muat ulang tetap di rute QR', () => {
    show();
    expect(router.reload).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }));
    expect(router.reload).toHaveBeenCalledTimes(1);
    expect(router.get).not.toHaveBeenCalled();
});
