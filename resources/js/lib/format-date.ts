/**
 * Zona klinik (D-56). Nilainya disalin dari `config('clinic.timezone')`; belum dikirim sebagai
 * prop Inertia (temuan tertunda D-65).
 */
export const CLINIC_TIMEZONE = 'Asia/Jakarta';

/** Tanggal lengkap `EEEE, d MMMM yyyy` locale `id` di zona klinik (design/07 §3). */
export function formatLongDate(
    iso: string,
    timeZone: string = CLINIC_TIMEZONE,
): string {
    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone,
    }).format(new Date(iso));
}
