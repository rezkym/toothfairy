import { useEffect, useRef } from 'react';

import type { ToothConditionOption } from '@/components/odontogram/odontogram-options';
import {
    FOCUS_RING,
    PANEL_BORDER,
} from '@/components/odontogram/odontogram-style';
import { EntryLine } from '@/components/odontogram/tooth-recorded-summary';
import type { ToothHistoryVisit } from '@/components/odontogram/use-tooth-history';
import { Badge } from '@/components/ui/badge';
import { formatShortDateInZone } from '@/lib/format-date';
import { cn } from '@/lib/utils';

function VisitEntries({
    visit,
    conditions,
}: {
    visit: ToothHistoryVisit;
    conditions: ToothConditionOption[];
}) {
    if (visit.unchanged || visit.entries.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {visit.unchanged
                    ? 'Tidak berubah'
                    : 'Tidak ada kondisi gigi yang dicatat.'}
            </p>
        );
    }

    return (
        <ul className="grid grid-cols-[minmax(0,1fr)] gap-2">
            {visit.entries.map((entry) => (
                <li key={entry.surface ?? 'whole'}>
                    <EntryLine entry={entry} conditions={conditions} />
                </li>
            ))}
        </ul>
    );
}

/** Satu kunjungan di tab "Riwayat": tanggal di zona cabang kunjungan itu, dokter, lalu entri gigi ini. */
export function ToothHistoryVisitCard({
    visit,
    conditions,
    focus,
}: {
    visit: ToothHistoryVisit;
    conditions: ToothConditionOption[];
    /** Kunjungan pertama dari bagian yang baru dimuat: menerima fokus. */
    focus: boolean;
}) {
    const card = useRef<HTMLLIElement>(null);

    useEffect(() => {
        if (focus) {
            card.current?.focus();
        }
    }, [focus]);

    return (
        <li
            ref={card}
            tabIndex={-1}
            data-test="tooth-history-visit"
            className={cn(
                PANEL_BORDER,
                FOCUS_RING,
                'grid grid-cols-[minmax(0,1fr)] gap-2 rounded-2xl bg-card px-4 py-3',
            )}
        >
            <div className="grid grid-cols-[minmax(0,1fr)] gap-0.5 text-sm">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <p className="font-semibold tabular-nums">
                        {formatShortDateInZone(
                            visit.started_at,
                            visit.branch_timezone,
                        )}
                    </p>
                    {visit.is_current && (
                        <Badge tone="info">Kunjungan ini</Badge>
                    )}
                </div>
                <p className="break-words text-muted-foreground">
                    {visit.doctor_name}
                </p>
            </div>
            <VisitEntries visit={visit} conditions={conditions} />
        </li>
    );
}
