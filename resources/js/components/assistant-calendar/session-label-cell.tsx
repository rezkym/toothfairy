import { ClockAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import type { DelayMark } from '@/components/assistant-calendar/calendar-geometry';
import { delayMarkText } from '@/components/assistant-calendar/calendar-text';
import { cn } from '@/lib/utils';

/**
 * Sel label sesi (D-362, D-372): label kecil "09.30–10.00 · 5/5" (kepala, mengisi baris) atau "09.30 · 5/5" (label kiri,
 * selebar isinya, sebaris dengan kotak pertama). Tombol "Daftarkan" desktop bertumpuk di sel yang sama (`grid`, kolom/baris
 * 1): saat diam tidak memakan lebar; saat hover/fokus menutup label selebar sel dengan latar `--card` (permukaan grid), jadi
 * tidak ada huruf terpotong setengah dan tidak ada pergeseran tata letak (R4 no. 1).
 *
 * Sesi dengan jadwal mundur (D-717) menambah penanda di sel yang sama: di kepala di kolom kedua tepat sesudah label (satu baris),
 * di label kiri di baris kedua di bawah label (tinggi kotak 32/44px memuat dua baris 16px); ikon `ClockAlert` 12px + teks 12px/500
 * `--warning-foreground`, tanpa latar, garis, atau pil. Nama aksesibelnya sudah ada di `aria-label`/`title` pita.
 */
export function SessionLabelCell({
    sessionId,
    side,
    text,
    overlay,
    mark = null,
    delayMinutes = null,
}: {
    sessionId: number;
    side: boolean;
    text: string;
    overlay: ReactNode;
    mark?: DelayMark | null;
    delayMinutes?: number | null;
}) {
    const markText =
        mark === null || delayMinutes === null
            ? null
            : delayMarkText(delayMinutes, mark.text);

    return (
        <div
            className={cn(
                'grid min-w-0 items-center',
                side ? 'shrink-0 self-stretch' : 'flex-1',
                mark !== null &&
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
            {mark !== null && (
                <span
                    data-test={`calendar-session-delay-${sessionId}`}
                    className={cn(
                        'flex min-w-0 items-center gap-1 text-xs leading-4 font-medium whitespace-nowrap text-warning-foreground tabular-nums',
                        side
                            ? 'col-start-1 row-start-2'
                            : 'col-start-2 row-start-1',
                    )}
                >
                    <ClockAlert aria-hidden className="size-3 shrink-0" />
                    {markText}
                </span>
            )}
        </div>
    );
}
