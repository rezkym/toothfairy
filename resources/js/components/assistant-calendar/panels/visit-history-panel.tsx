import { Link } from '@inertiajs/react';

import { ExpandableText } from '@/components/expandable-text';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { usePanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { TreatmentSummary } from '@/components/treatment-summary';
import { sessionLocalDate } from '@/components/sessions/session-options';
import {
    formatDayOfMonth,
    formatLongDate,
    formatMonthShort,
    formatTimeWithZone,
} from '@/lib/format-date';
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
 * Panel riwayat kunjungan (domains/08-assistant-calendar/ui-panels.md §3.12; D-308, D-311 butir 3): dimuat saat dibuka dari `GET …/visit-history`
 * (skeleton tiga entri), kartu per kunjungan di atas latar `--muted` terbaru dulu (D-321 (9)) (maks 10 dari server, "{n} dari {total}"), bagian catatan yang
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
            <div className="flex-1 overflow-y-auto bg-muted p-4 md:p-6">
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
            <ol className="space-y-3">
                {history.visits.map((visit) => (
                    <HistoryEntry key={visit.id} visit={visit} />
                ))}
            </ol>
        </div>
    );
}

/**
 * Satu kunjungan = satu kartu putih (D-321 (9), A1 #25): tanggal dua baris di kiri (dekoratif; tanggal lengkap
 * dengan tahun tetap ada sebagai teks di kanan), isi lama di kanan.
 */
function HistoryEntry({ visit }: { visit: CalendarVisitHistoryItem }) {
    const zone = visit.branch_timezone;
    const localDate = sessionLocalDate(visit.started_at, zone);

    return (
        <li className="flex gap-4 rounded-2xl border border-border bg-card p-4">
            <div
                data-test="visit-date"
                aria-hidden="true"
                className="flex w-10 shrink-0 flex-col items-center"
            >
                <span className="text-xs text-muted-foreground">
                    {formatMonthShort(localDate)}
                </span>
                <span className="text-xl font-semibold text-foreground tabular-nums">
                    {formatDayOfMonth(localDate)}
                </span>
            </div>
            <div className="min-w-0 flex-1 space-y-2">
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
            </div>
        </li>
    );
}

function RecordSections({ record }: { record: CalendarMedicalRecord | null }) {
    const filled = RECORD_ORDER.filter(
        (field) =>
            record !== null &&
            ((record[field] ?? '') !== '' ||
                (field === 'treatment' && record.treatment_choices.length > 0)),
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
                        {field === 'treatment' ? (
                            <TreatmentSummary
                                names={record.treatment_choices.map(
                                    (choice) => choice.name,
                                )}
                                note={
                                    record.treatment ? (
                                        <ExpandableText>
                                            {record.treatment}
                                        </ExpandableText>
                                    ) : null
                                }
                            />
                        ) : (
                            <ExpandableText>
                                {record[field] ?? ''}
                            </ExpandableText>
                        )}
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
            className="space-y-3"
        >
            <span className="sr-only">{PANEL_TEXT.history.loading}</span>
            {/* Skeleton `bg-muted` (design/04-components/05-overlays-feedback.md §8) di dalam bingkai kartu putih agar terlihat di atas latar `--muted`. */}
            {[0, 1, 2].map((index) => (
                <div
                    key={index}
                    className="rounded-2xl border border-border bg-card p-4"
                >
                    <Skeleton className="h-16 bg-muted" />
                </div>
            ))}
        </div>
    );
}
