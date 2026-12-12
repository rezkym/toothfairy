import { AlertTriangle } from 'lucide-react';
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
    /**
     * `inline` khusus kalender asisten (design/04-components/02-cards-alerts-badges.md §9, D-319 (4)): basi tampil sebaris tanpa `Alert` dan tanpa mengubah
     * tinggi. Bawaan `default` tidak berubah untuk pemakaian lain.
     */
    variant?: 'default' | 'inline';
};

/**
 * Indikator kesegaran data ter-poll (design/04-components/02-cards-alerts-badges.md §9, PRD LIVE-06, D-157). Keadaan diturunkan dari props: memuat pertama
 * (`lastUpdatedAt` null dan tidak basi) = balok skeleton setinggi teks; basi = alert warning + "Muat ulang" (data lama
 * tetap tampil di blok halaman); selain itu segar. Teks "Diperbarui" sengaja bukan live region (berubah tiap 2 dtk,
 * design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis); alert basi `role="status"` hanya diumumkan sekali saat muncul. Tidak pernah mengklaim real-time.
 */
export function FreshnessIndicator({
    lastUpdatedAt,
    isStale,
    timeZone,
    onRetry,
    className,
    variant = 'default',
}: FreshnessIndicatorProps) {
    if (isStale && variant === 'inline') {
        return (
            <InlineStale
                lastUpdatedAt={lastUpdatedAt}
                timeZone={timeZone}
                onRetry={onRetry}
                className={className}
            />
        );
    }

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

/** Basi sebaris (varian `inline`): ikon + kalimat + tautan "Muat ulang"; diumumkan sekali lewat `role="status"`. */
function InlineStale({
    lastUpdatedAt,
    timeZone,
    onRetry,
    className,
}: Pick<
    FreshnessIndicatorProps,
    'lastUpdatedAt' | 'timeZone' | 'onRetry' | 'className'
>) {
    const message =
        lastUpdatedAt === null
            ? 'Data belum dapat dimuat'
            : `Belum diperbarui sejak ${formatTime(lastUpdatedAt, timeZone)}`;

    return (
        <div
            role="status"
            data-test="freshness-indicator"
            data-state="stale"
            className={cn('flex min-h-5 items-center gap-2', className)}
        >
            <AlertTriangle
                aria-hidden="true"
                className="size-4 shrink-0 text-warning-foreground"
            />
            <span className="text-xs text-muted-foreground tabular-nums">
                {message}
            </span>
            <Button
                type="button"
                variant="link"
                size="sm"
                className="h-auto min-h-11 px-0 text-xs md:min-h-0"
                onClick={onRetry}
            >
                Muat ulang
            </Button>
        </div>
    );
}
