import { TEXT_LINK_CLASS } from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { cn } from '@/lib/utils';

/** Kontak bantuan klinik apa adanya seperti tersimpan (domains/11-admin-settings/spec.md §4.A.2a, D-611). */
export type HelpContact = {
    help_contact_phone: string | null;
    help_contact_hours: string | null;
};

/** `tel:` tanpa spasi dan tanda hubung; `+` di depan dipertahankan (domains/01-auth-account/ui.md §4). */
export function telHref(phone: string): string {
    return `tel:${phone.replace(/[\s-]/g, '')}`;
}

/**
 * Teks gagal kirim Kode OTP (domains/01-auth-account/ui.md §4 "Kegagalan pengiriman OTP", D-656): satu komponen untuk Lupa password
 * (cek awal gagal) dan Verifikasi kode (hasil kirim gagal), D-814. Alert warning `role="status"` bawaan kit.
 */
export function OtpDeliveryFailedAlert({
    helpContact,
    'data-test': dataTest,
}: {
    helpContact: HelpContact;
    'data-test'?: string;
}) {
    const helpPhone = helpContact.help_contact_phone;
    const helpHours = helpContact.help_contact_hours;

    return (
        <Alert variant="warning" data-test={dataTest}>
            <AlertDescription>
                {helpPhone === null ? (
                    'Sistem gagal mengirim Kode OTP. Hubungi petugas klinik.'
                ) : (
                    <span>
                        Sistem gagal mengirim Kode OTP. Hubungi bantuan klinik:{' '}
                        <a
                            href={telHref(helpPhone)}
                            className={cn(TEXT_LINK_CLASS, 'whitespace-nowrap')}
                            data-test="otp-delivery-failed-phone"
                        >
                            {helpPhone}
                        </a>
                        .
                        {helpHours !== null && (
                            <>
                                {' '}
                                <span className="block">
                                    Jam layanan: {helpHours}
                                </span>
                            </>
                        )}
                    </span>
                )}
            </AlertDescription>
        </Alert>
    );
}
