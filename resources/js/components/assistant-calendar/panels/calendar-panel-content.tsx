import { AppointmentDetailPanel } from '@/components/assistant-calendar/panels/appointment-detail-panel';
import { sessionOf } from '@/components/assistant-calendar/panels/calendar-panels-stack';
import type { CloseScope } from '@/components/assistant-calendar/panels/calendar-panels-stack';
import { ExamWizardPanel } from '@/components/assistant-calendar/panels/exam-wizard-panel';
import { NeedsAttentionPanel } from '@/components/assistant-calendar/panels/needs-attention-panel';
import { SessionListPanel } from '@/components/assistant-calendar/panels/session-list-panel';
import type { PanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import type { PanelLayerEntry } from '@/components/assistant-calendar/panels/use-panel-layers';
import { VisitHistoryPanel } from '@/components/assistant-calendar/panels/visit-history-panel';
import { WalkInPanel } from '@/components/assistant-calendar/panels/walk-in-panel';
import type {
    CalendarAppointmentDetail,
    CalendarPanelEntry,
    CalendarPanelsProps,
    CalendarWalkInAlternative,
    WizardStep,
} from '@/types/assistant-calendar';

type CalendarPanelContentProps = Pick<
    CalendarPanelsProps,
    | 'familyRelationships'
    | 'cancellationCutoffMinutes'
    | 'onChanged'
    | 'onSavingChange'
    | 'calendar'
    | 'onMoveRequest'
    | 'needsAttention'
    | 'onOpenAttentionDate'
> & {
    layer: PanelLayerEntry;
    detail: PanelJson<CalendarAppointmentDetail>;
    saveSummary: string | null;
    requestClose: (scope: CloseScope) => void;
    push: (entry: CalendarPanelEntry, opener: HTMLElement) => void;
    onWizardDirtyChange: (dirty: boolean) => void;
    /** Wizard tersimpan: ringkasan di detail, detail dimuat ulang, wizard ditutup. */
    onWizardSaved: (summary: string, isFirst: boolean) => void;
    onWalkInSessionChange: (
        index: number,
        session: CalendarWalkInAlternative,
    ) => void;
    onAccessLost: (message: string) => void;
};

/** Isi satu lapisan panel menurut jenis entri tumpukan (domains/08-assistant-calendar/ui.md §2.8, §3.8): detail, wizard, riwayat, daftar sesi, "perlu ditangani", atau walk-in. */
export function CalendarPanelContent({
    layer: { entry, index },
    detail,
    saveSummary,
    familyRelationships,
    cancellationCutoffMinutes,
    calendar,
    requestClose,
    push,
    onWizardDirtyChange,
    onWizardSaved,
    onWalkInSessionChange,
    onAccessLost,
    onChanged,
    onSavingChange,
    onMoveRequest,
    needsAttention,
    onOpenAttentionDate,
}: CalendarPanelContentProps) {
    const isFirst = index === 0;

    switch (entry.type) {
        case 'detail':
            return (
                <AppointmentDetailPanel
                    detail={detail}
                    isFirst={isFirst}
                    saveSummary={saveSummary}
                    onClose={() => requestClose(isFirst ? 'all' : 'top')}
                    onOpenWizard={(
                        step: WizardStep | undefined,
                        opener: HTMLElement,
                    ) =>
                        push(
                            {
                                type: 'wizard',
                                appointment_id: entry.appointment_id,
                                start_step: step,
                            },
                            opener,
                        )
                    }
                    onOpenHistory={(opener: HTMLElement) =>
                        push(
                            {
                                type: 'history',
                                appointment_id: entry.appointment_id,
                            },
                            opener,
                        )
                    }
                    onChanged={() => onChanged()}
                    onAccessLost={onAccessLost}
                    onSavingChange={onSavingChange}
                    onMoveRequest={onMoveRequest}
                />
            );
        case 'wizard':
            return (
                <ExamWizardPanel
                    detail={detail.data}
                    detailStatus={detail.status}
                    startStep={entry.start_step}
                    isFirst={isFirst}
                    onClose={() => requestClose(isFirst ? 'all' : 'top')}
                    onDirtyChange={onWizardDirtyChange}
                    onOpenHistory={(opener: HTMLElement) =>
                        push(
                            {
                                type: 'history',
                                appointment_id: entry.appointment_id,
                            },
                            opener,
                        )
                    }
                    onSavingChange={onSavingChange}
                    onReloadDetail={detail.reload}
                    onChanged={() => onChanged()}
                    onSaved={(summary) => onWizardSaved(summary, isFirst)}
                    onAccessLost={onAccessLost}
                />
            );
        case 'history':
            return (
                <VisitHistoryPanel
                    appointmentId={entry.appointment_id}
                    patientName={detail.data?.patient_name ?? null}
                    isFirst={isFirst}
                    onClose={() => requestClose(isFirst ? 'all' : 'top')}
                    onAccessLost={onAccessLost}
                />
            );
        case 'session-list':
            return (
                <SessionListPanel
                    session={sessionOf(calendar, entry)}
                    isFirst={isFirst}
                    onOpenAppointment={(id, trigger) =>
                        push(
                            { type: 'detail', appointment_id: id },
                            trigger ?? document.body,
                        )
                    }
                    // Jalur walk-in sama dengan ruang kosong: entri `{type: 'walk-in', session}` (R0 W5) tepat di
                    // atas daftar sesi; fokus kembali ke tombol "Daftarkan pasien" (domains/08-assistant-calendar/ui.md §3.8).
                    onOpenWalkIn={(session, trigger) =>
                        push({ type: 'walk-in', session }, trigger)
                    }
                    onMoveRequest={(id, trigger) =>
                        onMoveRequest?.(id, trigger)
                    }
                    onChanged={() => onChanged()}
                    onSavingChange={onSavingChange}
                    onClose={() => requestClose(isFirst ? 'all' : 'top')}
                />
            );
        case 'needs-attention':
            return (
                <NeedsAttentionPanel
                    needsAttention={needsAttention}
                    isFirst={isFirst}
                    onOpenDate={(row) => onOpenAttentionDate?.(row)}
                    onDialogOpenChange={onSavingChange}
                    onClose={() => requestClose(isFirst ? 'all' : 'top')}
                />
            );
        case 'walk-in':
            return (
                <WalkInPanel
                    session={entry.session}
                    isFirst={isFirst}
                    familyRelationships={familyRelationships}
                    cancellationCutoffMinutes={cancellationCutoffMinutes}
                    onClose={() => requestClose(isFirst ? 'all' : 'top')}
                    onSessionChange={(session) =>
                        onWalkInSessionChange(index, session)
                    }
                    onChanged={onChanged}
                />
            );
    }
}
