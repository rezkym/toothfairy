import { ChevronRight } from 'lucide-react';
import { useId } from 'react';

import {
    depthText,
    recessionText,
} from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import { PeriodontalFlagDot } from '@/components/odontogram/periodontal-flag-dots';
import {
    activeFlags,
    siteRows,
} from '@/components/odontogram/periodontal-site-rows';
import type { SiteRow } from '@/components/odontogram/periodontal-site-rows';
import { Button } from '@/components/ui/button';
import {
    enterDelay,
    PANEL_BORDER,
} from '@/components/odontogram/odontogram-style';
import { INSPECTOR_CARD_GRID } from '@/components/odontogram/tooth-inspector-style';
import { cn } from '@/lib/utils';

/** Jeda animasi masuk bagian "Periodontal" (setelah bagian "Ringkasan"). */
const ENTER_DELAY_MS = 200;

function SiteCard({
    entry,
    limits,
    showFlagRow,
}: {
    entry: SiteRow;
    limits: OdontogramDetail['periodontal']['limits'];
    /** Baris titik disediakan di semua kartu bila ada satu penanda, agar tinggi kartu sama. */
    showFlagRow: boolean;
}) {
    const flags = activeFlags(entry.row);

    return (
        <span
            data-test={`periodontal-site-${entry.site}`}
            className={cn(
                PANEL_BORDER,
                'grid min-w-0 overflow-hidden rounded-xl bg-card text-center transition-colors duration-300 group-hover:border-input',
            )}
        >
            <span className="grid justify-items-center gap-1 px-2 pt-1.5 pb-1">
                <span className="flex items-center justify-center gap-2.5 text-sm tabular-nums">
                    <span className="font-semibold">
                        {depthText(entry.row.probing_depth_mm, limits)}
                    </span>
                    <span aria-hidden="true" className="h-3 w-px bg-border" />
                    <span className="text-muted-foreground">
                        {recessionText(entry.row.recession_mm)}
                    </span>
                </span>
                {showFlagRow && (
                    <span
                        data-test="periodontal-site-flags"
                        title={flags.map((flag) => flag.label).join(', ')}
                        className="flex h-2 items-center justify-center gap-1"
                    >
                        {flags.map(({ key }) => (
                            <PeriodontalFlagDot
                                key={key}
                                flag={key}
                                className="size-2"
                            />
                        ))}
                    </span>
                )}
            </span>
            <span className="border-t border-border/70 px-1 py-1 text-xs [overflow-wrap:anywhere] text-muted-foreground">
                {entry.label}
            </span>
        </span>
    );
}

/** Teks penanda per situs untuk pembaca layar ("Bukal: perdarahan, plak. …"). */
function flagsSummary(rows: SiteRow[]): string {
    return rows
        .filter(({ row }) => activeFlags(row).length > 0)
        .map(
            ({ row, label }) =>
                `${label}: ${activeFlags(row)
                    .map((flag) => flag.label.toLowerCase())
                    .join(', ')}`,
        )
        .join('. ');
}

/**
 * Bagian "Periodontal" panel kanan layar detail gigi: enam kartu situs hanya-baca (poket | resesi + titik penanda).
 * Seluruh kotak adalah satu tombol yang membuka panel pemeriksaan periodontal untuk gigi ini.
 */
export function PeriodontalSummary({
    tooth,
    detail,
    measurements,
    onOpen,
}: {
    tooth: number;
    detail: OdontogramDetail;
    measurements: PeriodontalMeasurement[];
    onOpen: () => void;
}) {
    const flagsId = useId();
    const rows = siteRows(detail, measurements, tooth);
    const anyFlags = rows.some(({ row }) => activeFlags(row).length > 0);
    const recorded = measurements.length > 0;

    return (
        <section
            className="odo-enter grid gap-2"
            style={enterDelay(ENTER_DELAY_MS)}
        >
            <h4 className="text-sm font-semibold">Periodontal</h4>
            <Button
                type="button"
                variant="ghost"
                data-test="periodontal-summary"
                onClick={onOpen}
                aria-label={`Periodontal gigi ${tooth}: ${recorded ? 'buka pemeriksaan untuk melihat atau mengubah' : 'belum diukur, buka pemeriksaan'}`}
                aria-describedby={anyFlags ? flagsId : undefined}
                className="group grid h-auto w-full justify-stretch gap-2 rounded-2xl p-0 text-left font-normal whitespace-normal hover:bg-transparent md:h-auto"
            >
                <span className={INSPECTOR_CARD_GRID}>
                    {rows.map((entry) => (
                        <SiteCard
                            key={entry.site}
                            entry={entry}
                            limits={detail.periodontal.limits}
                            showFlagRow={anyFlags}
                        />
                    ))}
                </span>
                <span className="inline-flex items-center gap-1 text-sm font-medium text-primary">
                    {recorded
                        ? 'Buka pemeriksaan periodontal'
                        : 'Belum diukur · mulai pemeriksaan'}
                    <ChevronRight
                        aria-hidden
                        className="size-4 transition-transform duration-300 group-hover:translate-x-0.5"
                    />
                </span>
            </Button>
            {anyFlags && (
                <span id={flagsId} className="sr-only">
                    {`Penanda: ${flagsSummary(rows)}.`}
                </span>
            )}
        </section>
    );
}
