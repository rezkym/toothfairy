import { Head, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { CalendarGrid } from '@/components/assistant-calendar/calendar-grid';
import { CalendarToolbar } from '@/components/assistant-calendar/calendar-toolbar';
import { calendarUrl } from '@/components/assistant-calendar/calendar-url';
import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels';
import { CALENDAR_TEXT } from '@/components/assistant-calendar/calendar-text';
import { MoveAppointmentDialog } from '@/components/assistant-calendar/panels/move-appointment-dialog';
import { useCalendarPanels } from '@/components/assistant-calendar/use-calendar-panels';
import { useCalendarReload } from '@/components/assistant-calendar/use-calendar-reload';
import { useHighlightedAppointments } from '@/components/assistant-calendar/use-highlighted-appointments';
import { useMoveDialog } from '@/components/assistant-calendar/use-move-dialog';
import { RejectDialog } from '@/components/appointments/reject-dialog';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import { useApproveAppointment } from '@/components/assistant-calendar/panels/use-approve-appointment';
import { Card } from '@/components/ui/card';
import { useIsPhone } from '@/hooks/use-is-phone';
import { attentionTotal } from '@/components/dashboard/needs-attention-text';
import type { NeedsAttentionSessionRow } from '@/types/needs-attention';
import type {
    AssistantCalendar,
    AssistantDashboardProps,
    CalendarFilters,
} from '@/types/assistant-calendar';

/**
 * Ponsel (<768px) Hari = satu dokter per layar (domains/08-assistant-calendar/ui.md §6.2, D-319 (7)): tanpa dokter terpilih, kolom disaring di klien ke
 * dokter pertama (tafsiran disetujui orchestrator: tanpa perubahan URL otomatis saat ukuran layar berubah).
 */
function visibleCalendar(
    calendar: AssistantCalendar,
    filters: CalendarFilters,
    firstDoctorId: number | null,
    phone: boolean,
): AssistantCalendar {
    if (!phone || filters.view !== 'day' || filters.doctor_id !== null) {
        return calendar;
    }

    return {
        ...calendar,
        columns: calendar.columns.filter(
            (column) => column.doctor.id === firstDoctorId,
        ),
    };
}

/**
 * `staff/assistant-dashboard` (domains/08-assistant-calendar/ui.md §1 (v2), D-306, D-307, D-313..D-319; props domains/08-assistant-calendar/backend.md §5): h1 sr-only →
 * toolbar + kesegaran sebaris → bingkai kalender per jam. Panel bertumpuk, dialog Pindahkan (satu instans), dan dialog tolak
 * dimiliki halaman ini; kalender dimuat ulang tiap 10 detik dan dijeda selama panel menyimpan, drag, atau dialog terbuka.
 */
export default function AssistantDashboard({
    pendingApprovalsReminderCount,
    calendarFilters,
    calendarDoctors,
    familyRelationships,
    bookingRules,
    calendar,
    needsAttention,
}: AssistantDashboardProps) {
    const phone = useIsPhone();
    const panels = useCalendarPanels();
    const move = useMoveDialog(calendar);
    const [dragging, setDragging] = useState(false);
    const [reject, setReject] = useState<RejectTarget | null>(null);
    // Pemicu dialog tolak (kotak menunggu): fokus kembali ke sini setelah dialog tertutup (dibaca setelah state dikosongkan).
    const rejectTrigger = useRef<HTMLElement | null>(null);
    // Dialog setujui kotak menunggu (D-847) terbuka atau menyimpan: polling dijeda seperti dialog tolak.
    const [approving, setApproving] = useState(false);
    const reload = useCalendarReload({
        paused:
            panels.saving ||
            dragging ||
            move.isOpen ||
            reject !== null ||
            approving,
    });
    const highlighted = useHighlightedAppointments();
    // Token muat ulang detail panel: dinaikkan setelah urut ulang berhasil (B8, R2b S4: tanpa memasang ulang panel).
    const [detailReloadToken, setDetailReloadToken] = useState(0);
    // Kotak hasil walk-in/pindah sesi yang menunggu muncul setelah reload (N2).
    const [pendingFocusId, setPendingFocusId] = useState<number | null>(null);
    const shown = visibleCalendar(
        calendar,
        calendarFilters,
        calendarDoctors[0]?.id ?? null,
        phone,
    );
    const hasSessions = shown.columns.some(
        (column) => column.sessions.length > 0,
    );

    // "Buka tanggal" panel "Perlu ditangani" (PK-26): kalender di tanggal sesi dan dokter itu, lalu panel ditutup.
    function openAttentionDate(row: NeedsAttentionSessionRow): void {
        router.get(
            calendarUrl(
                calendarFilters,
                { date: row.date, doctor_id: row.doctor_id },
                {
                    today: calendar.today,
                    firstDoctorId: calendarDoctors[0]?.id ?? null,
                },
            ),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
        panels.close();
    }

    const approval = useApproveAppointment({
        onDone: () => changed(),
        onDialogOpenChange: setApproving,
    });

    function changed(highlightAppointmentId?: number): void {
        reload.refresh();

        if (highlightAppointmentId !== undefined) {
            highlighted.highlight(highlightAppointmentId);
            setPendingFocusId(highlightAppointmentId);
        }
    }

    return (
        <>
            <Head title={CALENDAR_TEXT.pageTitle} />

            <div className="space-y-4">
                <h1 className="sr-only">{CALENDAR_TEXT.pageTitle}</h1>

                <CalendarToolbar
                    calendar={calendar}
                    filters={calendarFilters}
                    doctors={calendarDoctors}
                    lastUpdatedAt={reload.lastUpdatedAt}
                    isStale={reload.isStale}
                    onRetry={reload.refresh}
                    pendingCount={pendingApprovalsReminderCount}
                    attentionCount={attentionTotal(needsAttention)}
                    onOpenAttention={panels.openers.openNeedsAttention}
                />

                {shown.columns.length === 0 ? (
                    <Card data-test="calendar-empty">
                        <p className="text-sm text-muted-foreground">
                            {CALENDAR_TEXT.emptyDoctors}
                        </p>
                    </Card>
                ) : (
                    <>
                        {!hasSessions && (
                            <p className="text-sm text-muted-foreground">
                                {CALENDAR_TEXT.emptySessions}
                            </p>
                        )}
                        <CalendarGrid
                            calendar={shown}
                            view={calendarFilters.view}
                            openAppointmentId={panels.openAppointmentId}
                            newAppointmentIds={highlighted.ids}
                            onOpenAppointment={panels.openers.openAppointment}
                            onOpenWalkIn={panels.openers.openWalkIn}
                            onOpenSessionList={panels.openers.openSessionList}
                            onReject={(target, trigger) => {
                                rejectTrigger.current = trigger;
                                setReject(target);
                            }}
                            onApprove={approval.request}
                            onMoveRequest={move.fromDrag}
                            onDraggingChange={setDragging}
                            movingAppointmentId={move.movingAppointmentId}
                            pendingFocusId={pendingFocusId}
                            onPendingFocus={(card) => {
                                setPendingFocusId(null);
                                card.scrollIntoView({ block: 'nearest' });

                                // Pengecualian domains/08-assistant-calendar/ui.md §3.8 khusus walk-in/pindah sesi sukses: fokus ke kotak baru, bukan ke
                                // pemicu. Panel masih terbuka: kotak menjadi pemicu fokus-kembali; sudah tertutup: langsung.
                                if (panels.state.stack.length === 0) {
                                    card.focus();
                                } else {
                                    panels.setTrigger(card);
                                }
                            }}
                        />
                    </>
                )}
            </div>

            <CalendarPanels
                state={panels.state}
                familyRelationships={familyRelationships}
                cancellationCutoffMinutes={
                    bookingRules.self_cancellation_cutoff_minutes
                }
                onStateChange={panels.setState}
                onClose={panels.close}
                onChanged={changed}
                onSavingChange={panels.setSaving}
                calendar={calendar}
                onMoveRequest={move.fromButton}
                needsAttention={needsAttention}
                onOpenAttentionDate={openAttentionDate}
                detailReloadToken={detailReloadToken}
            />

            {move.props !== null && (
                <MoveAppointmentDialog
                    {...move.props}
                    onClose={() => move.close(true)}
                    onMoved={(highlightAppointmentId, result) => {
                        const movedId = move.props?.appointment.id;

                        move.close(false);
                        // Sukses (domains/08-assistant-calendar/ui-calendar-grid.md §3.6, §3.7, BR2 F1): kotak hasil disorot "Baru" dan menerima fokus — pengganti pada
                        // pindah sesi, kotak yang sama pada urut ulang.
                        changed(
                            result.kind === 'reschedule'
                                ? result.booking.appointment.id
                                : (highlightAppointmentId ?? movedId),
                        );

                        // B8 (keputusan orchestrator): pindah sesi = entri detail diganti pendaftaran pengganti dari
                        // respons 201; urut ulang = detail dimuat ulang. Tanpa panel terbuka tidak ada yang dimuat ulang.
                        if (result.kind === 'reschedule') {
                            if (movedId !== undefined) {
                                panels.replaceAppointment(
                                    movedId,
                                    result.booking.appointment.id,
                                );
                            }
                        } else if (panels.state.stack.length > 0) {
                            setDetailReloadToken((token) => token + 1);
                        }
                    }}
                />
            )}

            {approval.dialog}

            <RejectDialog
                target={reject}
                open={reject !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReject(null);
                    }
                }}
                onRejected={() => changed()}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    if (rejectTrigger.current?.isConnected) {
                        rejectTrigger.current.focus();
                    }
                }}
            />
        </>
    );
}
