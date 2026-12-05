import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Sel label sesi (D-362, D-372): label kecil "09.30–10.00 · 5/5" (kepala, mengisi baris) atau "09.30 · 5/5" (label kiri,
 * selebar isinya, sebaris dengan kotak pertama). Tombol "Daftarkan" desktop bertumpuk di sel yang sama (`grid`, kolom/baris
 * 1): saat diam tidak memakan lebar; saat hover/fokus menutup label selebar sel dengan latar `--card` (permukaan grid), jadi
 * tidak ada huruf terpotong setengah dan tidak ada pergeseran tata letak (R4 no. 1).
 */
export function SessionLabelCell({
    sessionId,
    side,
    text,
    overlay,
}: {
    sessionId: number;
    side: boolean;
    text: string;
    overlay: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid min-w-0 items-center',
                side ? 'shrink-0 self-stretch' : 'flex-1',
            )}
        >
            <p
                data-test={`calendar-session-label-${sessionId}`}
                className="col-start-1 row-start-1 min-w-0 truncate text-xs leading-4 font-medium text-muted-foreground tabular-nums"
            >
                {text}
            </p>
            {overlay}
        </div>
    );
}
