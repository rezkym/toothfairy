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

/**
 * Tanggal ringkas `d MMM yyyy` locale `id` (design/07 §3, D-71) untuk tanggal kalender `Y-m-d`
 * tanpa jam (mis. tanggal lahir). Dibaca sebagai tanggal UTC agar hari tidak bergeser oleh zona.
 */
export function formatShortDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}
