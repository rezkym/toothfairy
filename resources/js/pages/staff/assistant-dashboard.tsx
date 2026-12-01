import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { CalendarGrid } from '@/components/assistant-calendar/calendar-grid';
import { CalendarToolbar } from '@/components/assistant-calendar/calendar-toolbar';
import { CalendarPanels } from '@/components/assistant-calendar/panels/calendar-panels';
import {
    CALENDAR_TEXT,
    pendingReminderText,
} from '@/components/assistant-calendar/calendar-text';
import { useCalendarPanels } from '@/components/assistant-calendar/use-calendar-panels';
import { useCalendarReload } from '@/components/assistant-calendar/use-calendar-reload';
import { useHighlightedAppointments } from '@/components/assistant-calendar/use-highlighted-appointments';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { index as approvals } from '@/routes/staff/approvals';
import type { AssistantDashboardProps } from '@/types/assistant-calendar';

/**
 * `staff/assistant-dashboard` (design/04 §14, D-306, D-307; props 03-system-design §2.2): h1 (hanya ≥1024px) → alert
 * BOOK-17 bila ada → toolbar → bingkai kalender per jam. Panel detail/wizard/riwayat/walk-in dimiliki halaman ini
 * (`useCalendarPanels`); kalender dimuat ulang tiap 10 detik dan dijeda selama panel menyimpan.
 */
export default function AssistantDashboard({
    pendingApprovalsReminderCount,
    calendarFilters,
    calendarDoctors,
    familyRelationships,
    bookingRules,
    calendar,
}: AssistantDashboardProps) {
    const panels = useCalendarPanels();
    const reload = useCalendarReload({ paused: panels.saving });
    const highlighted = useHighlightedAppointments();
    // Kartu hasil walk-in yang menunggu muncul setelah reload (N2).
    const [pendingFocusId, setPendingFocusId] = useState<number | null>(null);
    const hasSessions = calendar.columns.some(
        (column) => column.sessions.length > 0,
    );

    return (
        <>
            <Head title={CALENDAR_TEXT.pageTitle} />

            <div className="space-y-4 md:space-y-6">
                {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                <h1 className="hidden text-2xl font-semibold lg:block">
                    {CALENDAR_TEXT.pageTitle}
                </h1>

                {pendingApprovalsReminderCount > 0 && (
                    <Alert
                        variant="warning"
                        data-test="dashboard-pending-alert"
                    >
                        <AlertTitle>
                            {pendingReminderText(pendingApprovalsReminderCount)}
                        </AlertTitle>
                        <AlertDescription>
                            <Button
                                asChild
                                variant="outline"
                                className="mt-2 h-11 w-full md:h-10 md:w-auto"
                            >
                                <Link
                                    href={approvals()}
                                    data-test="dashboard-review"
                                >
                                    {CALENDAR_TEXT.pendingReviewButton}
                                </Link>
                            </Button>
                        </AlertDescription>
                    </Alert>
                )}

                <CalendarToolbar
                    calendar={calendar}
                    filters={calendarFilters}
                    doctors={calendarDoctors}
                    lastUpdatedAt={reload.lastUpdatedAt}
                    isStale={reload.isStale}
                    onRetry={reload.refresh}
                />

                {calendar.columns.length === 0 ? (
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
                            calendar={calendar}
                            view={calendarFilters.view}
                            openAppointmentId={panels.openAppointmentId}
                            newAppointmentIds={highlighted.ids}
                            onOpenAppointment={panels.openers.openAppointment}
                            onOpenWalkIn={panels.openers.openWalkIn}
                            pendingFocusId={pendingFocusId}
                            onPendingFocus={(card) => {
                                setPendingFocusId(null);
                                card.scrollIntoView({ block: 'nearest' });

                                // Pengecualian design/04 §16.3 khusus walk-in sukses: fokus ke kartu baru, bukan ke tombol
                                // walk-in. Panel masih terbuka: kartu menjadi pemicu fokus-kembali; sudah tertutup: langsung.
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
                onChanged={(highlightAppointmentId) => {
                    reload.refresh();

                    if (highlightAppointmentId !== undefined) {
                        highlighted.highlight(highlightAppointmentId);
                        setPendingFocusId(highlightAppointmentId);
                    }
                }}
                onSavingChange={panels.setSaving}
            />
        </>
    );
}
