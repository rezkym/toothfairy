import { router, usePage } from '@inertiajs/react';
import * as DialogPrimitive from '@radix-ui/react-dialog';
import { Bell } from 'lucide-react';
import { useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { PollingResult } from '@/hooks/use-polling';
import { POLLING_INTERVAL_SLOW_MS, usePolling } from '@/hooks/use-polling';
import { formatRelativeDateTime } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import { read, readAll } from '@/routes/notifications';
import { unreadCount } from '@/routes/polling/notifications';

/** Item prop opsional `notifications` (`NotificationResource`, domains/09-notifications/backend.md §5.3, D-159). */
export type NotificationItem = {
    id: string;
    patient_name: string | null;
    message: string;
    created_at: string;
    read_at: string | null;
    url: string | null;
};

type UnreadCount = { unread_count: number };
type VisitOptions = NonNullable<Parameters<typeof router.post>[2]>;
type PanelStatus = 'loading' | 'ready' | 'error';
/** Jumlah dari flash respons tandai dibaca + kapan diterima (ms), untuk dibandingkan dengan polling. */
type FlashCount = { count: number; receivedAt: number };

// domains/09-notifications/ui.md §5 State "Memuat": 3 baris skeleton setinggi baris asli.
const SKELETON_ROWS = [1, 2, 3];

/**
 * Lonceng + panel notifikasi di tempat (domains/09-notifications/ui.md §3.1, design/03-layout-navigation.md §2.2 butir 1, D-19, DL-53, D-31, D-160).
 * - Jumlah belum dibaca dari polling 10 dtk (LIVE-03); setelah tandai dibaca langsung dari flash `unread_count` respons
 *   (LIVE-04). Nilai yang diterima paling akhir yang tampil.
 * - Panel = Radix Dialog modal tanpa Portal/Overlay (tanpa paket popover baru, D-160 butir 1), diposisikan di bawah
 *   lonceng: ≥768px 380px rata kanan + 8px, ponsel selebar layar margin 8px tepat di bawah top bar 56px.
 * - Isi dari partial reload `notifications` saat dibuka; tandai dibaca memakai partial yang sama sehingga daftar ikut
 *   segar. Tanpa toast dan tanpa footer "Lihat semua".
 */
export function NotificationBell() {
    const { props } = usePage<{ notifications?: NotificationItem[] }>();
    const polling = usePolling<UnreadCount>(
        unreadCount.url(),
        POLLING_INTERVAL_SLOW_MS,
    );
    const [flashCount, setFlashCount] = useState<FlashCount | null>(null);
    const [open, setOpen] = useState(false);
    const [status, setStatus] = useState<PanelStatus>('loading');
    const titleRef = useRef<HTMLHeadingElement>(null);
    const count = latestUnreadCount(polling, flashCount);
    const label =
        count > 0 ? `Notifikasi, ${count} belum dibaca` : 'Notifikasi';

    function load(): void {
        setStatus('loading');
        router.reload({
            only: ['notifications'],
            async: true,
            onSuccess: () => setStatus('ready'),
            // false = galat ditampilkan di dalam panel, bukan modal galat bawaan Inertia.
            onHttpException: () => {
                setStatus('error');

                return false;
            },
            onNetworkError: () => {
                setStatus('error');

                return false;
            },
        });
    }

    function markOptions(): VisitOptions {
        return {
            only: ['notifications'],
            preserveScroll: true,
            preserveState: true,
            async: true,
            onFlash: (flash) => {
                const value = (flash as Record<string, unknown>).unread_count;

                if (typeof value === 'number') {
                    setFlashCount({ count: value, receivedAt: Date.now() });
                }
            },
        };
    }

    function openObject(url: string): void {
        setOpen(false);
        router.visit(url);
    }

    function select(item: NotificationItem): void {
        if (item.read_at !== null) {
            if (item.url !== null) {
                openObject(item.url);
            }

            return;
        }

        // Tanpa objek tujuan: hanya ditandai dibaca, panel tetap terbuka (domains/09-notifications/ui.md §3.1).
        router.post(
            read(item.id).url,
            {},
            {
                ...markOptions(),
                onFinish: () => {
                    if (item.url !== null) {
                        openObject(item.url);
                    }
                },
            },
        );
    }

    function changeOpen(next: boolean): void {
        setOpen(next);

        if (next) {
            load();
        }
    }

    return (
        <DialogPrimitive.Root open={open} onOpenChange={changeOpen}>
            <div className="relative">
                <TooltipProvider>
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <DialogPrimitive.Trigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    data-test="notification-bell"
                                    aria-label={label}
                                    // Tombol kaca (liquid glass) ala referensi PNG.
                                    className="relative flex shrink-0 rounded-full border border-glass-border bg-glass text-foreground shadow-glass backdrop-blur-xl backdrop-saturate-150 hover:bg-glass-hover hover:text-foreground focus-visible:border-glass-border md:size-11"
                                >
                                    <Bell aria-hidden className="size-5" />
                                    {count > 0 && (
                                        <span
                                            data-test="notification-bell-dot"
                                            aria-hidden
                                            className="absolute top-2.5 right-2.5 size-2.5 rounded-full bg-danger-solid ring-2 ring-glass-border"
                                        />
                                    )}
                                </Button>
                            </DialogPrimitive.Trigger>
                        </TooltipTrigger>
                        <TooltipContent>Notifikasi</TooltipContent>
                    </Tooltip>
                </TooltipProvider>
                <DialogPrimitive.Content
                    data-test="notification-panel"
                    aria-describedby={undefined}
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        titleRef.current?.focus();
                    }}
                    className="fixed inset-x-2 top-14 z-30 flex max-h-[70svh] flex-col overflow-hidden rounded-2xl bg-popover text-popover-foreground shadow-float md:absolute md:inset-x-auto md:top-full md:right-0 md:mt-2 md:max-h-120 md:w-95"
                >
                    <div className="flex items-center gap-2 border-b border-rule p-4 md:p-5">
                        <DialogPrimitive.Title
                            ref={titleRef}
                            tabIndex={-1}
                            data-test="notification-panel-title"
                            className="text-base font-semibold outline-hidden"
                        >
                            Notifikasi
                        </DialogPrimitive.Title>
                        {count > 0 && (
                            <>
                                <Badge
                                    tone="neutral"
                                    data-test="notification-panel-count"
                                    className="tabular-nums"
                                >
                                    {count}
                                </Badge>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    data-test="notification-mark-all"
                                    className="ml-auto h-11 md:h-8"
                                    onClick={() =>
                                        router.post(
                                            readAll().url,
                                            {},
                                            markOptions(),
                                        )
                                    }
                                >
                                    Tandai semua dibaca
                                </Button>
                            </>
                        )}
                    </div>
                    <div className="min-h-0 overflow-y-auto p-2">
                        <PanelBody
                            status={status}
                            items={props.notifications ?? []}
                            timeZone={props.clinicTimezone}
                            onSelect={select}
                            onRetry={load}
                        />
                    </div>
                </DialogPrimitive.Content>
            </div>
        </DialogPrimitive.Root>
    );
}

/** Nilai yang diterima paling akhir: flash tandai dibaca, kecuali polling sesudahnya lebih baru. */
function latestUnreadCount(
    polling: PollingResult<UnreadCount>,
    flashCount: FlashCount | null,
): number {
    const polled = polling.data?.unread_count ?? 0;

    if (flashCount === null) {
        return polled;
    }

    const polledAt =
        polling.lastUpdatedAt === null ? 0 : Date.parse(polling.lastUpdatedAt);

    return polledAt > flashCount.receivedAt ? polled : flashCount.count;
}

function PanelBody({
    status,
    items,
    timeZone,
    onSelect,
    onRetry,
}: {
    status: PanelStatus;
    items: NotificationItem[];
    timeZone: string;
    onSelect: (item: NotificationItem) => void;
    onRetry: () => void;
}) {
    if (status === 'loading') {
        return (
            <ul aria-busy="true">
                {SKELETON_ROWS.map((row) => (
                    <li
                        key={row}
                        data-test="notification-skeleton"
                        className="flex min-h-16 flex-col justify-center gap-2 px-2 py-3 md:px-3"
                    >
                        <Skeleton className="h-4 w-2/3 bg-muted" />
                        <Skeleton className="h-4 w-full bg-muted" />
                    </li>
                ))}
                <li className="sr-only">Memuat notifikasi</li>
            </ul>
        );
    }

    if (status === 'error') {
        return (
            <div className="flex flex-col items-center gap-2 px-2 py-8 text-center">
                <p role="alert" className="text-sm text-foreground">
                    Gagal memuat notifikasi.
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    data-test="notification-retry"
                    className="h-11 md:h-8"
                    onClick={onRetry}
                >
                    Coba lagi
                </Button>
            </div>
        );
    }

    if (items.length === 0) {
        return (
            <p className="px-2 py-8 text-center text-sm text-muted-foreground">
                Belum ada notifikasi.
            </p>
        );
    }

    return (
        <ul>
            {items.map((item) => (
                <li key={item.id}>
                    <NotificationRow
                        item={item}
                        timeZone={timeZone}
                        onSelect={onSelect}
                    />
                </li>
            ))}
        </ul>
    );
}

/** Baris dua tingkat 64px: judul menyebut nama pasien (domains/09-notifications/ui.md §2), kalimat abu, waktu relatif di kanan. */
function NotificationRow({
    item,
    timeZone,
    onSelect,
}: {
    item: NotificationItem;
    timeZone: string;
    onSelect: (item: NotificationItem) => void;
}) {
    const unread = item.read_at === null;

    return (
        <Button
            type="button"
            variant="ghost"
            data-test="notification-item"
            data-state={unread ? 'unread' : 'read'}
            onClick={() => onSelect(item)}
            className="h-auto min-h-16 w-full items-start justify-start gap-3 rounded-lg px-2 py-3 text-left font-normal whitespace-normal md:h-auto md:px-3"
        >
            {/* Titik pink = pengecualian kontras D-36; arti juga lewat huruf tebal + teks tersembunyi. */}
            <span
                aria-hidden
                className={cn(
                    'mt-1.5 size-2 shrink-0 rounded-full',
                    unread && 'bg-brand-pink',
                )}
            />
            <span className="min-w-0 flex-1">
                {unread && <span className="sr-only">Belum dibaca</span>}
                <span
                    data-test="notification-item-title"
                    className={cn(
                        'block text-sm text-foreground',
                        unread ? 'font-semibold' : 'font-normal',
                    )}
                >
                    {item.patient_name ?? item.message}
                </span>
                {item.patient_name !== null && (
                    <span
                        data-test="notification-item-message"
                        className="block text-sm text-muted-foreground"
                    >
                        {item.message}
                    </span>
                )}
            </span>
            <span
                data-test="notification-item-time"
                className="mt-0.5 shrink-0 text-xs text-muted-foreground tabular-nums"
            >
                {formatRelativeDateTime(item.created_at, timeZone)}
            </span>
        </Button>
    );
}
