import { Link } from '@inertiajs/react';
import {
    Check,
    ExternalLink,
    Info,
    MoveRight,
    NotebookPen,
} from 'lucide-react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { CalendarAppointmentDetail } from '@/types/assistant-calendar';

// Muat di lebar panel (V4 T4): kolom `minmax(0,1fr)`, teks boleh terbungkus, tinggi minimal 44px.
const DASHED =
    'h-auto min-h-11 min-w-0 border-dashed py-2 text-center whitespace-normal md:h-auto';

/**
 * Kaki panel detail (domains/08-assistant-calendar/ui.md §2.9, domains/08-assistant-calendar/ui-panels.md §3.10, D-312 U3 (2)(3)): dua tombol putus-putus berdampingan (catatan pemeriksaan →
 * wizard; "Buka halaman kunjungan" → `visit_url`), lalu "Selesai" penuh lebar (tombol utama panel, aktif hanya bila
 * `actions.complete`) dengan keterangan `complete_reason` server apa adanya saat nonaktif. "Pindahkan…" (D-316 (6)) di baris
 * sendiri di atas "Selesai" bila `actions.reorder` atau `actions.reschedule`; pending memakai `PendingFooter`.
 */
export function DetailFooter({
    detail,
    processing,
    onOpenWizard,
    onComplete,
    onApprove,
    onReject,
    onMoveRequest,
}: {
    detail: CalendarAppointmentDetail;
    processing: boolean;
    onOpenWizard: (opener: HTMLElement) => void;
    onComplete: () => void;
    /** Pemicu = tombol Setujui: fokus kembali ke sini setelah dialog setujui ditutup (D-847). */
    onApprove: (trigger: HTMLElement) => void;
    onReject: (opener: HTMLElement) => void;
    /** Tidak ada = halaman tidak menyediakan dialog Pindahkan (tombol tidak dirender). */
    onMoveRequest?: (opener: HTMLElement) => void;
}) {
    const { wizard, actions, visit_url: visitUrl } = detail;
    const hasContent = wizard.has_content;

    if (detail.status === 'pending_approval') {
        return (
            <PendingFooter
                detail={detail}
                processing={processing}
                onApprove={onApprove}
                onReject={onReject}
            />
        );
    }

    const canMove =
        onMoveRequest !== undefined && (actions.reorder || actions.reschedule);

    return (
        <footer className="grid grid-cols-1 gap-3 border-t border-border px-4 py-3 md:px-6 md:py-4">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={!wizard.active}
                    aria-describedby={
                        wizard.reason !== null ? 'exam-note-reason' : undefined
                    }
                    className={cn(
                        DASHED,
                        hasContent
                            ? 'border-solid border-success-solid bg-success-solid text-primary-foreground hover:bg-success-solid hover:text-primary-foreground hover:brightness-95 active:brightness-90'
                            : 'border-primary text-primary hover:text-primary',
                    )}
                    onClick={(event) => onOpenWizard(event.currentTarget)}
                >
                    {!hasContent && <NotebookPen aria-hidden />}
                    {hasContent
                        ? PANEL_TEXT.detail.editExam
                        : PANEL_TEXT.detail.fillExam}
                    {hasContent && <Check aria-hidden />}
                </Button>
                {visitUrl !== null ? (
                    <Button asChild variant="outline" className={DASHED}>
                        <Link href={visitUrl}>
                            <ExternalLink aria-hidden />
                            {PANEL_TEXT.detail.openVisit}
                        </Link>
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        disabled
                        className={DASHED}
                    >
                        <ExternalLink aria-hidden />
                        {PANEL_TEXT.detail.openVisit}
                    </Button>
                )}
            </div>
            {wizard.reason !== null && (
                <p
                    id="exam-note-reason"
                    className="text-sm text-muted-foreground"
                >
                    {wizard.reason}
                </p>
            )}
            {canMove && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 w-full min-w-0 md:h-11"
                    onClick={(event) => onMoveRequest(event.currentTarget)}
                >
                    <MoveRight aria-hidden />
                    {PANEL_TEXT.detail.move}
                </Button>
            )}
            <Button
                type="button"
                className="h-11 w-full min-w-0"
                disabled={!actions.complete || processing}
                onClick={onComplete}
            >
                {processing && <Spinner />}
                {PANEL_TEXT.detail.complete}
            </Button>
            {!actions.complete && actions.complete_reason !== null && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Info aria-hidden className="size-4 shrink-0" />
                    <span data-test="complete-reason">
                        {actions.complete_reason}
                    </span>
                </p>
            )}
        </footer>
    );
}

/**
 * Kaki panel untuk pendaftaran menunggu persetujuan (domains/08-assistant-calendar/ui.md §2.9, domains/08-assistant-calendar/ui-panels.md §3.10, D-315): "Setujui" (tombol utama, penuh lebar 44px,
 * bila `actions.approve`) dan "Tolak" (`outline` bertuliskan merah → dialog alasan, bila `actions.reject`) menggantikan
 * tombol catatan pemeriksaan dan "Selesai". Tanpa flag: keterangan alasan server (`complete_reason`) bila ada.
 */
function PendingFooter({
    detail,
    processing,
    onApprove,
    onReject,
}: {
    detail: CalendarAppointmentDetail;
    processing: boolean;
    /** Pemicu = tombol Setujui: fokus kembali ke sini setelah dialog setujui ditutup (D-847). */
    onApprove: (trigger: HTMLElement) => void;
    onReject: (opener: HTMLElement) => void;
}) {
    const { actions } = detail;
    const canApprove = actions.approve;
    const canReject = actions.reject;

    return (
        <footer className="grid grid-cols-1 gap-3 border-t border-border px-4 py-3 md:px-6 md:py-4">
            {canApprove && (
                <Button
                    type="button"
                    className="h-11 w-full min-w-0 md:h-11"
                    disabled={processing}
                    onClick={(event) => onApprove(event.currentTarget)}
                >
                    {processing && <Spinner />}
                    {PANEL_TEXT.detail.approve}
                </Button>
            )}
            {canReject && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 w-full min-w-0 text-danger-foreground hover:text-danger-foreground md:h-11"
                    disabled={processing}
                    onClick={(event) => onReject(event.currentTarget)}
                >
                    {PANEL_TEXT.detail.reject}
                </Button>
            )}
            {!canApprove && !canReject && actions.complete_reason !== null && (
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Info aria-hidden className="size-4 shrink-0" />
                    <span>{actions.complete_reason}</span>
                </p>
            )}
        </footer>
    );
}
