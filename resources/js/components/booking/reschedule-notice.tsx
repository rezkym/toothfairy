import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { formatDateTimeWithZone, formatLongDate } from '@/lib/format-date';

/** "Selasa, 10 November 2026 · 07.00 WIB" (design/05-ux-writing.md §15.1: ubah jadwal & cutoff = tanggal lengkap + jam + zona). */
function deadlineText(iso: string, timeZone: string): string {
    // `formatDateTimeWithZone` = "10 Nov 2026, 07.00 WIB": bagian setelah koma = jam + zona cabang.
    const time = formatDateTimeWithZone(iso, timeZone).split(', ')[1];

    return `${formatLongDate(iso, timeZone)} · ${time}`;
}

/**
 * Alert info pasien di mode ubah jadwal (domains/04-booking/ui.md §3.1, design/04-components/02-cards-alerts-badges.md §3, D-143 butir 5): jadwal lama tetap berlaku sampai
 * jadwal baru disetujui, plus batas ubah jadwal mandiri bertanda "Aturan sementara" [DL-45; OQ-05 masih TERBUKA]. Menit
 * dari `bookingRules`, batas waktu dari `reschedule_deadline_at` (zona cabang).
 */
export function RescheduleNotice({
    deadlineAt,
    timezone,
    cutoffMinutes,
}: {
    deadlineAt: string;
    timezone: string;
    cutoffMinutes: number;
}) {
    return (
        <Alert variant="info" data-test="reschedule-notice">
            <AlertTitle>
                Jadwal lama tetap berlaku sampai jadwal baru disetujui petugas.
                Bila ditolak, jadwal lama tidak berubah.
            </AlertTitle>
            <AlertDescription>
                {`Aturan sementara: ubah jadwal paling lambat ${cutoffMinutes} menit sebelum sesi lama dimulai, yaitu ${deadlineText(deadlineAt, timezone)}.`}
            </AlertDescription>
        </Alert>
    );
}
