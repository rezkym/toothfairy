import { ClockAlert, TimerOff } from 'lucide-react';
import type { ReactNode } from 'react';
import type {
    DelayMark,
    PastHoursMark,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    delayMarkText,
    pastHoursMarkText,
} from '@/components/assistant-calendar/calendar-text';
import { cn } from '@/lib/utils';

/** Kelas penanda pita (D-717, D-783): ikon 12px + teks 12px/500 `--warning-foreground`, tanpa latar, garis, atau pil. */
const MARK_CLASS =
    'flex min-w-0 items-center gap-1 text-xs leading-4 font-medium whitespace-nowrap text-warning-foreground tabular-nums';

/** Letak penanda di grid sel: kepala = kolom ke-2, ke-3 di baris label; label kiri = baris kedua (kelas utuh agar terdeteksi Tailwind). */
const HEAD_COLUMN = ['col-start-2 row-start-1', 'col-start-3 row-start-1'];
const SIDE_ROW = 'col-start-1 row-start-2';

/**
 * Sel label sesi (D-362, D-372): label kecil "09.30–10.00 · 5/5" (kepala, mengisi baris) atau "09.30 · 5/5" (label kiri,
 * selebar isinya, sebaris dengan kotak pertama). Tombol "Daftarkan" desktop bertumpuk di sel yang sama (`grid`, kolom/baris
 * 1): saat diam tidak memakan lebar; saat hover/fokus menutup label selebar sel dengan latar `--card` (permukaan grid), jadi
 * tidak ada huruf terpotong setengah dan tidak ada pergeseran tata letak (R4 no. 1).
 *
 * Penanda jadwal mundur (D-717, ikon `ClockAlert`) dan melewati jam praktik (D-783, ikon `TimerOff`) di sel yang sama, urutan label → jadwal
 * mundur → lewat jam: di kepala satu baris tepat sesudah label, di label kiri di baris kedua di bawah label (tinggi kotak 32/44px memuat dua
 * baris 16px). Nama aksesibelnya sudah ada di `aria-label`/`title` pita.
 */
export function SessionLabelCell({
    sessionId,
    side,
    text,
    overlay,
    mark = null,
    delayMinutes = null,
    pastHoursMark = null,
    pastHoursCount = null,
}: {
    sessionId: number;
    side: boolean;
    text: string;
    overlay: ReactNode;
    mark?: DelayMark | null;
    delayMinutes?: number | null;
    pastHoursMark?: PastHoursMark | null;
    pastHoursCount?: number | null;
}) {
    const delay =
        mark === null || delayMinutes === null
            ? null
            : { id: 'delay', text: delayMarkText(delayMinutes, mark.text) };
    const pastHours =
        pastHoursMark === null || pastHoursCount === null
            ? null
            : {
                  id: 'past-hours',
                  text: pastHoursMarkText(pastHoursCount, pastHoursMark.text),
              };
    const marks = [delay, pastHours].filter((item) => item !== null);
    // Label kiri dengan dua penanda: keduanya satu baris kedua, dibungkus agar tidak bertumpuk di sel yang sama.
    const sideRow = side && marks.length > 1;
    const spans = marks.map((item, index) => (
        <span
            key={item.id}
            data-test={`calendar-session-${item.id}-${sessionId}`}
            className={cn(
                MARK_CLASS,
                !sideRow && (side ? SIDE_ROW : HEAD_COLUMN[index]),
            )}
        >
            {item.id === 'delay' ? (
                <ClockAlert aria-hidden className="size-3 shrink-0" />
            ) : (
                <TimerOff aria-hidden className="size-3 shrink-0" />
            )}
            {item.text}
        </span>
    ));

    return (
        <div
            className={cn(
                'grid min-w-0 items-center',
                side ? 'shrink-0 self-stretch' : 'flex-1',
                marks.length > 0 &&
                    !side &&
                    // Kolom implisit (auto) dirapatkan ke kiri: penanda tepat sesudah label, bukan di tepi kanan sel.
                    'justify-start gap-x-1',
            )}
        >
            <p
                data-test={`calendar-session-label-${sessionId}`}
                className="col-start-1 row-start-1 min-w-0 truncate text-xs leading-4 font-medium text-muted-foreground tabular-nums"
            >
                {text}
            </p>
            {overlay}
            {sideRow ? (
                <span
                    className={cn(
                        SIDE_ROW,
                        'flex min-w-0 items-center gap-x-1',
                    )}
                >
                    {spans}
                </span>
            ) : (
                spans
            )}
        </div>
    );
}
