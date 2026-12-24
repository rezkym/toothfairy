import { useEffect, useRef } from 'react';
import type { KeyboardEvent } from 'react';

import { periodontalChart } from '@/components/odontogram/periodontal-data';
import type {
    OdontogramDetail,
    PeriodontalMeasurement,
} from '@/components/odontogram/periodontal-data';
import {
    ProbingFlagToggles,
    ProbingTabSwitch,
    ProbingValueGrid,
} from '@/components/odontogram/probing-entry-controls';
import { ProbingFooter } from '@/components/odontogram/probing-footer';
import { ProbingHeader } from '@/components/odontogram/probing-header';
import type { ProbingSaveState } from '@/components/odontogram/probing-save-state';
import { ProbingSiteCard } from '@/components/odontogram/probing-site-card';
import {
    enterDelay,
    PANEL_BORDER,
} from '@/components/odontogram/odontogram-style';
import {
    siteLabelFor,
    siteRows,
} from '@/components/odontogram/periodontal-site-rows';
import { toothGeometry } from '@/components/odontogram/tooth-anatomy';
import { ToothArt } from '@/components/odontogram/tooth-art';
import { useProbingEntry } from '@/components/odontogram/use-probing-entry';
import { cn } from '@/lib/utils';

/** Jeda masuk kartu isian angka dan blok penanda (setelah enam kartu situs). */
const VALUES_ENTER_MS = 360;
const FLAGS_ENTER_MS = 400;

/**
 * Desktop: kolom kiri di dalam kartu panggung (tinggi = sel grid, gulir internal, footer tetap di bawah), latar abu muda +
 * batas terlihat. Ponsel/tablet: sheet dari bawah.
 */
const PANEL_CLASS =
    'odo-probe-panel fixed inset-x-0 bottom-0 z-50 flex max-h-(--odo-probe-sheet-max-height) flex-col overflow-hidden rounded-t-sheet bg-card shadow-glass lg:absolute lg:inset-0 lg:z-auto lg:max-h-none lg:rounded-2xl lg:bg-secondary lg:shadow-none';

/** Tampak bukal gigi aktif di atas sheet (grafik tertutup sheet di ponsel/tablet); skala = token `--odo-sheet-tooth-mm`. */
function SheetToothPreview({
    tooth,
    measurements,
}: {
    tooth: number;
    measurements: PeriodontalMeasurement[];
}) {
    return (
        <div
            aria-hidden="true"
            className="odo-probe-tooth flex justify-center [--odo-detail-mm:var(--odo-sheet-tooth-mm)] lg:hidden"
        >
            <ToothArt
                key={tooth}
                number={tooth}
                view="buccal"
                detail
                gum
                periodontal={periodontalChart(measurements)[tooth]}
                className="max-h-40"
                style={{
                    width: `calc(var(--odo-detail-mm) * ${toothGeometry(tooth, 'buccal', false).widthMm})`,
                }}
            />
        </div>
    );
}

/**
 * Panel "Pemeriksaan periodontal": enam kartu situs, tab Kedalaman poket | Resesi, grid angka, penanda Perdarahan/Plak/Pus/
 * Karang gigi, dan tombol gigi sebelumnya/berikutnya. Memilih angka mengisi situs aktif lalu maju ke situs berikutnya.
 * Simpan otomatis dikerjakan pemanggil (`onChange`).
 */
export function PeriodontalProbingPanel({
    tooth,
    detail,
    measurements,
    editable,
    saveState,
    toothLines,
    isBlocked,
    onReload,
    previousTooth,
    nextTooth,
    closing = false,
    onChange,
    onNext,
    onPrevious,
    onRetry,
    onClose,
}: {
    tooth: number;
    detail: OdontogramDetail;
    /** Baris draf gigi ini (situs tanpa baris = belum diukur). */
    measurements: PeriodontalMeasurement[];
    editable: boolean;
    saveState: ProbingSaveState;
    /** Pesan semua gigi yang berhenti disimpan. */
    toothLines: string[];
    /** Gigi yang tampil termasuk yang berhenti disimpan. */
    isBlocked: boolean;
    onReload: () => void;
    /** Gigi tujuan tombol footer (urutan klinis, gigi hilang dilewati); null = tidak ada. */
    previousTooth: number | null;
    nextTooth: number | null;
    /** Sedang keluar: animasi keluar diputar (pemanggil melepas panel setelahnya). */
    closing?: boolean;
    onChange: (rows: PeriodontalMeasurement[]) => void;
    onNext: () => void;
    onPrevious: () => void;
    onRetry: () => void;
    onClose: () => void;
}) {
    const heading = useRef<HTMLHeadingElement>(null);
    const entry = useProbingEntry({ tooth, measurements, onChange });
    const { limits } = detail.periodontal;
    const tabName = entry.tab === 'depth' ? 'Kedalaman poket' : 'Resesi';

    useEffect(() => {
        heading.current?.focus({ preventScroll: true });
    }, [tooth]);

    /** Esc = tutup; ← / → (di luar kolom isian) = gigi sebelumnya / berikutnya. */
    function onKeyDown(event: KeyboardEvent<HTMLElement>) {
        const target = event.target as HTMLElement;
        const typing =
            target.tagName === 'INPUT' &&
            (target as HTMLInputElement).type !== 'radio';

        if (event.defaultPrevented) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();
        } else if (
            !typing &&
            event.key === 'ArrowRight' &&
            nextTooth !== null
        ) {
            event.preventDefault();
            onNext();
        } else if (
            !typing &&
            event.key === 'ArrowLeft' &&
            previousTooth !== null
        ) {
            event.preventDefault();
            onPrevious();
        }
    }

    return (
        <>
            <div
                aria-hidden="true"
                data-closing={closing || undefined}
                onClick={onClose}
                className="odo-probe-backdrop fixed inset-0 z-50 bg-foreground/25 lg:hidden"
            />
            <section
                aria-labelledby="probing-title"
                data-test="periodontal-probing"
                data-closing={closing || undefined}
                onKeyDown={onKeyDown}
                className={cn(PANEL_BORDER, PANEL_CLASS)}
            >
                <ProbingHeader
                    tooth={tooth}
                    editable={editable}
                    saveState={saveState}
                    toothLines={toothLines}
                    isBlocked={isBlocked}
                    onReload={onReload}
                    headingRef={heading}
                    onRetry={onRetry}
                    onClose={onClose}
                />
                <div className="grid min-h-0 flex-1 content-start gap-3 overflow-y-auto overscroll-contain px-4 pb-4">
                    <SheetToothPreview
                        tooth={tooth}
                        measurements={measurements}
                    />
                    <div key={tooth} className="grid grid-cols-3 gap-2">
                        {siteRows(detail, measurements, tooth).map(
                            (row, index) => (
                                <ProbingSiteCard
                                    key={row.site}
                                    entry={row}
                                    index={index}
                                    active={
                                        editable &&
                                        row.site === entry.activeSite
                                    }
                                    disabled={!editable}
                                    limits={limits}
                                    onSelect={() =>
                                        entry.setActiveSite(row.site)
                                    }
                                />
                            ),
                        )}
                    </div>
                    {editable && (
                        <>
                            <div
                                className={cn(
                                    PANEL_BORDER,
                                    'odo-enter grid gap-2 rounded-2xl bg-card p-2.5',
                                )}
                                style={enterDelay(VALUES_ENTER_MS)}
                            >
                                <ProbingTabSwitch
                                    tab={entry.tab}
                                    onChange={entry.setTab}
                                />
                                <ProbingValueGrid
                                    tab={entry.tab}
                                    limits={limits}
                                    ariaLabel={`${tabName} untuk ${siteLabelFor(detail, entry.activeSite, tooth)} (mm)`}
                                    chosen={
                                        entry.tab === 'depth'
                                            ? entry.active.probing_depth_mm
                                            : entry.active.recession_mm
                                    }
                                    onPick={entry.pick}
                                />
                            </div>
                            <div
                                className="odo-enter grid grid-cols-2 gap-2"
                                style={enterDelay(FLAGS_ENTER_MS)}
                            >
                                <ProbingFlagToggles
                                    active={entry.active}
                                    onToggle={(flag) =>
                                        entry.update({
                                            ...entry.active,
                                            [flag]: !entry.active[flag],
                                        })
                                    }
                                />
                            </div>
                        </>
                    )}
                </div>
                <ProbingFooter
                    previousTooth={previousTooth}
                    nextTooth={nextTooth}
                    onPrevious={onPrevious}
                    onNext={onNext}
                />
            </section>
        </>
    );
}
