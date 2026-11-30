import { Link } from '@inertiajs/react';

import { ExpandableText } from '@/components/expandable-text';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { usePanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { formatLongDate, formatTimeWithZone } from '@/lib/format-date';
import { cn } from '@/lib/utils';
import { visitHistory } from '@/routes/staff/calendar/appointments';
import type {
    CalendarMedicalRecord,
    CalendarVisitHistory,
    CalendarVisitHistoryItem,
    MedicalRecordTextField,
} from '@/types/assistant-calendar';

const RECORD_ORDER: MedicalRecordTextField[] = [
    'complaint',
    'findings',
    'diagnosis',
    'treatment',
    'medication',
    'summary',
    'recommendation',
];

/**
 * Panel riwayat kunjungan (design/04 §18; D-308, D-311 butir 3): dimuat saat dibuka dari `GET …/visit-history`
 * (skeleton tiga entri), timeline vertikal terbaru dulu (maks 10 dari server, "{n} dari {total}"), bagian catatan yang
 * berisi saja (tanpa `internal_note`), tautan "Buka kunjungan" bila `visit_url` ada.
 */
export function VisitHistoryPanel({
    appointmentId,
    patientName,
    isFirst,
    onClose,
    onAccessLost,
}: {
    appointmentId: number;
    patientName: string | null;
    isFirst: boolean;
    onClose: () => void;
    onAccessLost: (message: string) => void;
}) {
    const history = usePanelJson<CalendarVisitHistory>(
        visitHistory.url(appointmentId),
        () => onAccessLost(PANEL_TEXT.detail.notFound),
    );
    const title =
        patientName === null
            ? PANEL_TEXT.history.title
            : `${PANEL_TEXT.history.title} ${patientName}`;

    return (
        <>
            <PanelHeader title={title} isFirst={isFirst} onClose={onClose} />
            <div className="flex-1 overflow-y-auto p-4 md:p-6">
                {history.status === 'loading' && <HistorySkeleton />}
                {history.status === 'error' && (
                    <Alert variant="danger">
                        <AlertDescription className="flex flex-wrap items-center gap-2">
                            {PANEL_TEXT.history.loadFailed}
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={history.reload}
                            >
                                {PANEL_TEXT.retry}
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}
                {history.status === 'ready' && history.data !== null && (
                    <HistoryTimeline history={history.data} />
                )}
            </div>
        </>
    );
}

function HistoryTimeline({ history }: { history: CalendarVisitHistory }) {
    if (history.visits.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {PANEL_TEXT.history.empty}
            </p>
        );
    }

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground tabular-nums">
                {PANEL_TEXT.history.count(history.visits.length, history.total)}
            </p>
            <ol className="relative space-y-6 border-l-2 border-table-border pl-5">
                {history.visits.map((visit, index) => (
                    <HistoryEntry
                        key={visit.id}
                        visit={visit}
                        isLatest={index === 0}
                    />
                ))}
            </ol>
        </div>
    );
}

function HistoryEntry({
    visit,
    isLatest,
}: {
    visit: CalendarVisitHistoryItem;
    isLatest: boolean;
}) {
    const zone = visit.branch_timezone;

    return (
        <li className="relative space-y-2">
            <span
                aria-hidden
                className={cn(
                    'absolute top-1.5 -left-6 size-2 rounded-full',
                    isLatest ? 'bg-primary' : 'bg-foreground',
                )}
            />
            <div>
                <p className="font-semibold tabular-nums">
                    {formatLongDate(visit.started_at, zone)}{' '}
                    <span className="font-normal text-muted-foreground">
                        {formatTimeWithZone(visit.started_at, zone)}
                    </span>
                </p>
                <p className="text-sm text-muted-foreground">
                    {`${visit.doctor_name} · ${visit.branch_name}`}
                </p>
            </div>
            <RecordSections record={visit.record} />
            {visit.visit_url !== null && (
                <Button asChild variant="link" className="h-auto px-0">
                    <Link href={visit.visit_url}>
                        {PANEL_TEXT.history.openVisit}
                    </Link>
                </Button>
            )}
        </li>
    );
}

function RecordSections({ record }: { record: CalendarMedicalRecord | null }) {
    const filled = RECORD_ORDER.filter(
        (field) => record !== null && (record[field] ?? '') !== '',
    );

    if (record === null || filled.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                {PANEL_TEXT.history.emptyRecord}
            </p>
        );
    }

    return (
        <dl className="space-y-2 text-sm">
            {filled.map((field) => (
                <div key={field}>
                    <dt className="text-xs text-muted-foreground">
                        {PANEL_TEXT.recordFields[field]}
                    </dt>
                    <dd>
                        <ExpandableText>{record[field] ?? ''}</ExpandableText>
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function HistorySkeleton() {
    return (
        <div
            data-test="visit-history-loading"
            aria-busy="true"
            className="space-y-4"
        >
            <span className="sr-only">{PANEL_TEXT.history.loading}</span>
            <Skeleton className="h-24 bg-muted" />
            <Skeleton className="h-24 bg-muted" />
            <Skeleton className="h-24 bg-muted" />
        </div>
    );
}
