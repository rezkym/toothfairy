import { ChevronRight } from 'lucide-react';
import { useId } from 'react';
import type { ReactNode } from 'react';

import {
    dataStatus,
    guideItems,
} from '@/components/odontogram/line-guide-items';
import type {
    GuideItem,
    PeriodontalSide,
} from '@/components/odontogram/line-guide-items';
import { LineSample } from '@/components/odontogram/line-guide-sample';
import { useLineHighlight } from '@/components/odontogram/use-line-highlight';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Highlight = ReturnType<typeof useLineHighlight>;

/** Satu butir legenda: sampel garis + judul (+ penjelasan bila kolom lebar); hover, fokus, dan klik menyorot unsurnya. */
function GuideButton({
    item,
    descriptionId,
    highlight,
}: {
    item: GuideItem;
    descriptionId: string;
    highlight: Highlight;
}) {
    return (
        <Button
            type="button"
            variant="ghost"
            aria-label={item.name}
            aria-describedby={descriptionId}
            aria-pressed={highlight.pinned === item.line}
            data-active={highlight.active === item.line ? 'true' : undefined}
            {...highlight.itemHandlers(item.line)}
            className="h-auto min-h-11 w-full justify-start gap-1.5 rounded-xl px-1.5 py-0.5 text-left whitespace-normal transition-colors duration-200 hover:bg-muted aria-pressed:bg-info-soft aria-pressed:ring-1 aria-pressed:ring-info-border data-[active=true]:bg-muted motion-reduce:transition-none md:h-auto lg:min-h-7"
        >
            <span
                className={cn(
                    'odo-guide-sample flex shrink-0',
                    item.pending && 'opacity-45',
                )}
            >
                <LineSample line={item.line} />
            </span>
            <span className="grid min-w-0">
                <span className="odo-guide-full text-xs leading-3.5 font-semibold text-foreground @2xl:truncate @2xl:text-(length:--odo-text-label) @2xl:leading-5">
                    <span className="odo-guide-prefix hidden font-normal @2xl:inline">
                        {item.prefix}
                    </span>
                    {item.title}
                </span>
                <span
                    aria-hidden="true"
                    className="odo-guide-short hidden text-xs leading-3.5 font-semibold whitespace-nowrap text-foreground"
                >
                    {item.short}
                </span>
                {item.pending && (
                    <span
                        aria-hidden="true"
                        className="odo-guide-pending text-xs leading-4 text-muted-foreground @2xl:hidden"
                    >
                        bila diukur
                    </span>
                )}
                <span
                    id={descriptionId}
                    className="odo-guide-desc hidden truncate text-xs leading-4 text-muted-foreground @2xl:block"
                >
                    {item.description}
                </span>
            </span>
        </Button>
    );
}

/** Status data periodontal; membuka pemeriksaan periodontal bila belum semua sisi diukur dan aksinya ada. */
function GuideStatus({
    measuredSides,
    sideLabels,
    onOpenProbing,
}: {
    measuredSides: PeriodontalSide[];
    sideLabels: Record<PeriodontalSide, string>;
    onOpenProbing?: () => void;
}) {
    const status = dataStatus(measuredSides, sideLabels);
    const statusClass = cn(
        'inline-flex h-auto max-w-full items-center gap-0.5 rounded-xl px-2 py-0.5 text-left text-xs leading-4 font-normal whitespace-normal md:h-auto',
        measuredSides.length > 0
            ? 'bg-info-soft text-info-foreground'
            : 'bg-muted text-foreground',
    );

    return (
        <p data-test="tooth-line-guide-status" className="min-w-0 px-1">
            {status.context !== '' && (
                <span className="sr-only">{status.context}</span>
            )}
            {measuredSides.length < 2 && onOpenProbing ? (
                <Button
                    type="button"
                    variant="ghost"
                    onClick={onOpenProbing}
                    title="Buka pemeriksaan periodontal"
                    className={cn(
                        statusClass,
                        'min-h-11 hover:underline lg:min-h-0',
                    )}
                >
                    <span className="text-balance">{status.text}</span>
                    <ChevronRight aria-hidden className="size-3.5 shrink-0" />
                </Button>
            ) : (
                <span className={statusClass}>
                    <span className="text-balance">{status.text}</span>
                </span>
            )}
        </p>
    );
}

/**
 * Legenda garis layar detail gigi: selalu terlihat, 4 butir (sampel garis + label) dan status data yang jujur. Di bawah
 * 1024px di atas tampak gigi; mulai 1024px melayang di kolom kartu permukaan yang kosong (`.odo-line-guide`) agar tidak
 * mengambil tinggi meja kerja, dan saat memilih kategori/permukaan turun ke dasar kolom sebagai satu baris ringkas.
 * Hover/fokus/klik butir menyorot unsurnya di gigi (yang lain memudar, CSS `[data-line-focus]`); penunjuk di garis gigi
 * menyorot butirnya.
 */
export function ToothDetailLineGuide({
    measuredSides,
    sideLabels,
    onOpenProbing,
    readOnly,
    picking,
    children,
}: {
    /** Sisi gigi yang punya data kedalaman poket (sama dengan yang digambar area biru). */
    measuredSides: PeriodontalSide[];
    sideLabels: Record<PeriodontalSide, string>;
    /** Aksi membuka pemeriksaan periodontal gigi ini; tanpa aksi = tombol tidak ditampilkan. */
    onOpenProbing?: () => void;
    /** Meja kerja hanya-baca (tanpa kolom kartu permukaan). */
    readOnly: boolean;
    /** Dokter sedang memilih kategori/permukaan: di desktop kolom kartu dipakai kartu permukaan, legenda menyingkir. */
    picking: boolean;
    /** Meja kerja tampak gigi (garis yang disorot). */
    children: ReactNode;
}) {
    const id = useId();
    const highlight = useLineHighlight();
    const items = guideItems(measuredSides.length > 0);
    const activeItem = items.find((item) => item.line === highlight.active);

    return (
        <div
            data-test="tooth-line-guide-scope"
            data-line-focus={highlight.active ?? undefined}
            data-readonly={readOnly ? 'true' : undefined}
            data-picking={picking ? 'true' : undefined}
            className="odo-line-guide-scope relative flex min-w-0 flex-col gap-2 lg:min-h-0"
        >
            <section
                data-test="tooth-line-guide"
                aria-label="Arti garis pada gambar gigi"
                className="odo-line-guide odo-enter @container relative z-20 grid gap-0.5 rounded-2xl bg-card p-1 shadow-soft"
            >
                <ul className="grid grid-flow-col grid-cols-[auto_minmax(0,1fr)] grid-rows-2 gap-0.5 @lg:grid-flow-row @lg:grid-cols-4 @lg:grid-rows-none @2xl:grid-cols-2">
                    {items.map((item) => (
                        <li key={item.line} className="min-w-0">
                            <GuideButton
                                item={item}
                                descriptionId={`${id}-${item.line}`}
                                highlight={highlight}
                            />
                        </li>
                    ))}
                </ul>
                <GuideStatus
                    measuredSides={measuredSides}
                    sideLabels={sideLabels}
                    onOpenProbing={onOpenProbing}
                />
                {activeItem !== undefined && (
                    <p
                        aria-hidden="true"
                        className="odo-guide-tip absolute top-full right-0 left-0 mt-1 rounded-xl bg-foreground px-3 py-1.5 text-xs text-card shadow-soft @2xl:hidden"
                    >
                        <span className="font-semibold">{`${activeItem.name}. `}</span>
                        {activeItem.description}
                    </p>
                )}
            </section>
            <div
                className="contents"
                onPointerOver={highlight.hoverFromLine}
                onPointerLeave={highlight.clearHover}
            >
                {children}
            </div>
        </div>
    );
}
