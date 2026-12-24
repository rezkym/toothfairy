import { CircleAlert } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { Ref } from 'react';

import type { ToothConditionOption } from '@/components/odontogram/odontogram-options';
import { PANEL_BORDER } from '@/components/odontogram/odontogram-style';
import { ToothHistoryVisitCard } from '@/components/odontogram/tooth-history-visit';
import { INSPECTOR_TITLE } from '@/components/odontogram/tooth-inspector';
import { useToothHistory } from '@/components/odontogram/use-tooth-history';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/** Galat di dalam blok yang gagal (design/04-components/05-overlays-feedback.md §8). */
function LoadFailure({
    message,
    onRetry,
    retryRef,
}: {
    message: string;
    onRetry: () => void;
    retryRef?: Ref<HTMLButtonElement>;
}) {
    return (
        <div role="alert" className="flex flex-wrap items-center gap-2 text-sm">
            <div className="flex min-w-0 items-center gap-2">
                <CircleAlert
                    aria-hidden
                    className="size-4 shrink-0 text-danger-solid"
                />
                <span>{message}</span>
            </div>
            <Button
                ref={retryRef}
                type="button"
                variant="ghost"
                className="h-11 md:h-8"
                onClick={onRetry}
            >
                Coba lagi
            </Button>
        </div>
    );
}

/** Isi tab "Riwayat" satu gigi (domains/07-odontogram/ui.md §3.3): hanya baca, kunjungan terbaru dulu. */
export function ToothHistory({
    visitId,
    version,
    tooth,
    toothName,
    conditions,
}: {
    visitId: number;
    version: number;
    tooth: number;
    toothName: string;
    conditions: ToothConditionOption[];
}) {
    const history = useToothHistory(visitId, tooth, version);
    const before = history.page?.next_before ?? null;
    const heading = useRef<HTMLHeadingElement>(null);
    const olderRetry = useRef<HTMLButtonElement>(null);

    // Tombol yang dilepas atau dinonaktifkan menjatuhkan fokus ke <body>, di luar jangkauan Esc layar detail: parkir di judul.
    const keepFocus = () => heading.current?.focus({ preventScroll: true });
    const loadOlder = (cursor: number) => {
        keepFocus();
        history.loadOlder(cursor);
    };

    useEffect(() => {
        const parked =
            document.activeElement === heading.current ||
            document.activeElement === document.body;

        if (history.olderFailed && parked) {
            olderRetry.current?.focus({ preventScroll: true });
        }
    }, [history.olderFailed]);

    return (
        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-5">
            <header className="min-w-0">
                <h3
                    id="tooth-history-title"
                    ref={heading}
                    tabIndex={-1}
                    className={INSPECTOR_TITLE}
                >
                    Riwayat gigi {tooth}
                </h3>
                <p className="text-sm text-muted-foreground">{toothName}</p>
            </header>

            {history.failed && (
                <LoadFailure
                    message="Gagal memuat riwayat gigi."
                    onRetry={() => {
                        keepFocus();
                        history.reload();
                    }}
                />
            )}

            {history.page === null && history.pending && (
                <div aria-busy="true" className="grid gap-2">
                    <span className="sr-only">{`Memuat riwayat gigi ${tooth}`}</span>
                    {[0, 1, 2].map((index) => (
                        <div
                            key={index}
                            className={cn(
                                PANEL_BORDER,
                                'rounded-2xl bg-card p-4',
                            )}
                        >
                            <Skeleton className="h-12 bg-muted" />
                        </div>
                    ))}
                </div>
            )}

            {history.page !== null && history.page.visits.length === 0 && (
                <p
                    className={cn(
                        PANEL_BORDER,
                        'rounded-2xl bg-card px-4 py-3 text-sm text-muted-foreground',
                    )}
                >
                    {`Belum ada riwayat untuk gigi ${tooth}.`}
                </p>
            )}

            {history.page !== null && history.page.visits.length > 0 && (
                <ol className="grid min-w-0 gap-2">
                    {history.page.visits.map((visit) => (
                        <ToothHistoryVisitCard
                            key={visit.id}
                            visit={visit}
                            conditions={conditions}
                            focus={visit.id === history.focusId}
                        />
                    ))}
                </ol>
            )}

            {history.olderFailed && before !== null && (
                <LoadFailure
                    message="Gagal memuat kunjungan sebelumnya."
                    onRetry={() => loadOlder(before)}
                    retryRef={olderRetry}
                />
            )}

            {!history.olderFailed && before !== null && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-auto min-h-11 whitespace-normal md:h-auto md:min-h-10"
                    disabled={history.pending || history.olderPending}
                    onClick={() => loadOlder(before)}
                >
                    {history.olderPending && <Spinner />}
                    Tampilkan kunjungan sebelumnya
                </Button>
            )}
        </div>
    );
}
