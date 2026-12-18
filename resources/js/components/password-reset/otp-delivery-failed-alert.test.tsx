import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { OtpDeliveryFailedAlert } from '@/components/password-reset/otp-delivery-failed-alert';

// Harapan dari domains/01-auth-account/ui.md §4 ("Kegagalan pengiriman OTP"), D-656, D-611 (tautan telepon), dan D-814 (satu komponen
// gagal kirim yang sama untuk Lupa password dan Verifikasi kode). Teks sama persis dengan alert Lupa password sebelumnya.
afterEach(() => cleanup());

function renderAlert(phone: string | null, hours: string | null = null) {
    render(
        <OtpDeliveryFailedAlert
            helpContact={{
                help_contact_phone: phone,
                help_contact_hours: hours,
            }}
        />,
    );
    const alerts = document.querySelectorAll('[data-slot="alert"]');
    expect(alerts).toHaveLength(1);

    return alerts[0];
}

describe('OtpDeliveryFailedAlert (D-814, D-656)', () => {
    it('D-656, D-814: dengan nomor bantuan → alert warning berisi nomor sebagai tautan telepon tanpa spasi dan tanda hubung', () => {
        const alert = renderAlert('0751-123 456');

        expect(alert.textContent).toBe(
            'Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: 0751-123 456.',
        );
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.getAttribute('role')).toBe('status');
        const link = alert.querySelector('a');
        expect(link?.textContent).toBe('0751-123 456');
        expect(link?.getAttribute('href')).toBe('tel:0751123456');
    });

    it('D-611, D-814: tautan telepon mempertahankan + di depan', () => {
        renderAlert('+62 751 123456');

        expect(
            screen
                .getByRole('link', { name: '+62 751 123456' })
                .getAttribute('href'),
        ).toBe('tel:+62751123456');
    });

    it('D-656, D-814: jam layanan tampil di baris sendiri bila diisi', () => {
        const alert = renderAlert(
            '0751-123 456',
            'Senin–Sabtu, 08.00–16.00 WIB.',
        );

        expect(alert.textContent).toBe(
            'Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik: 0751-123 456. Jam layanan: Senin–Sabtu, 08.00–16.00 WIB.',
        );
        expect(
            screen.getByText('Jam layanan: Senin–Sabtu, 08.00–16.00 WIB.')
                .className,
        ).toContain('block');
    });

    it('D-656, D-814: tanpa nomor bantuan menyebut petugas klinik tanpa tautan', () => {
        const alert = renderAlert(null, 'Senin–Sabtu, 08.00–16.00 WIB.');

        expect(alert.textContent).toBe(
            'Sistem gagal mengirim Kode OTP. Hubungi petugas klinik.',
        );
        expect(alert.getAttribute('data-variant')).toBe('warning');
        expect(alert.querySelector('a')).toBeNull();
    });
});
