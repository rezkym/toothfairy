import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { formatTime, formatTimeWithSeconds } from '@/lib/format-date';
import { cn } from '@/lib/utils';

type FreshnessIndicatorProps = {
    /** ISO dari `usePolling`; null = belum pernah ada data. */
    lastUpdatedAt: string | null;
    isStale: boolean;
    /** Zona jam yang tampil: `branch_timezone` sesi, atau shared prop `clinicTimezone` bila tanpa sesi (D-157). */
    timeZone: string;
    /** Biasanya `refresh` dari `usePolling`. */
    onRetry: () => void;
    className?: string;
};

/**
 * Indikator kesegaran data ter-poll (design/04 §6, PRD LIVE-06, D-157). Keadaan diturunkan dari props: memuat pertama
 * (`lastUpdatedAt` null dan tidak basi) = balok skeleton setinggi teks; basi = alert warning + "Muat ulang" (data lama
 * tetap tampil di blok halaman); selain itu segar. Teks "Diperbarui" sengaja bukan live region (berubah tiap 2 dtk,
 * design/07 §5); alert basi `role="status"` hanya diumumkan sekali saat muncul. Tidak pernah mengklaim real-time.
 */
export function FreshnessIndicator({
    lastUpdatedAt,
    isStale,
    timeZone,
    onRetry,
    className,
}: FreshnessIndicatorProps) {
    if (isStale) {
        const message =
            lastUpdatedAt === null
                ? 'Data belum dapat dimuat. Periksa koneksi internet.'
                : `Data belum diperbarui sejak ${formatTime(lastUpdatedAt, timeZone)}. Periksa koneksi internet.`;

        return (
            <Alert
                variant="warning"
                data-test="freshness-indicator"
                data-state="stale"
                className={cn('py-2', className)}
            >
                <AlertDescription className="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span>{message}</span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-11 md:h-8"
                        onClick={onRetry}
                    >
                        Muat ulang
                    </Button>
                </AlertDescription>
            </Alert>
        );
    }

    if (lastUpdatedAt === null) {
        return (
            <div
                data-test="freshness-indicator"
                data-state="loading"
                aria-busy="true"
                className={cn('flex items-center', className)}
            >
                <Skeleton className="h-4 w-32 bg-muted" />
                <span className="sr-only">Memuat data</span>
            </div>
        );
    }

    return (
        <div
            data-test="freshness-indicator"
            data-state="fresh"
            className={cn('flex items-center gap-2', className)}
        >
            <span
                data-test="freshness-dot"
                aria-hidden="true"
                className="size-1.5 shrink-0 rounded-full bg-success-solid"
            />
            <span className="text-xs text-muted-foreground tabular-nums">
                {`Diperbarui ${formatTimeWithSeconds(lastUpdatedAt, timeZone)}`}
            </span>
        </div>
    );
}
