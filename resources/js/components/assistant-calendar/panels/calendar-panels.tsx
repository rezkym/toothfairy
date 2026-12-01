import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import { AppointmentDetailPanel } from '@/components/assistant-calendar/panels/appointment-detail-panel';
import { DiscardChangesDialog } from '@/components/assistant-calendar/panels/discard-changes-dialog';
import { ExamWizardPanel } from '@/components/assistant-calendar/panels/exam-wizard-panel';
import { PanelLayer } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { SessionListPanel } from '@/components/assistant-calendar/panels/session-list-panel';
import { usePanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { usePanelLayers } from '@/components/assistant-calendar/panels/use-panel-layers';
import type { PanelLayerEntry } from '@/components/assistant-calendar/panels/use-panel-layers';
import { VisitHistoryPanel } from '@/components/assistant-calendar/panels/visit-history-panel';
import { WalkInPanel } from '@/components/assistant-calendar/panels/walk-in-panel';
import { show } from '@/routes/staff/calendar/appointments';
import type {
    AssistantCalendar,
    CalendarAppointmentDetail,
    CalendarPanelEntry,
    CalendarPanelsProps,
    CalendarSession,
    CalendarSessionListEntry,
    WizardStep,
} from '@/types/assistant-calendar';

type CloseScope = 'top' | 'all';

function appointmentIdOf(stack: CalendarPanelEntry[]): number | null {
    for (const entry of stack) {
        // `walk-in` dan `session-list` tidak membawa pendaftaran (session-list paling bawah, detail di atasnya; D-313).
        if ('appointment_id' in entry) {
            return entry.appointment_id;
        }
    }

    return null;
}

/** Sesi entri `session-list` dari props kalender terbaru (03 §2.2); null bila tidak lagi tampil. */
function sessionOf(
    calendar: AssistantCalendar | undefined,
    entry: CalendarSessionListEntry,
): CalendarSession | null {
    return (
        calendar?.columns
            .find((column) => column.key === entry.column_key)
            ?.sessions.find((session) => session.id === entry.session_id) ??
        null
    );
}

/** Klik di atas intip panel lama tidak menutup apa pun (design/04 §16.2: intip tidak interaktif). */
function isOnLowerPanel(event: Event): boolean {
    const pointer = (event as CustomEvent<{ originalEvent: PointerEvent }>)
        .detail.originalEvent;
    const target = pointer.target as Element | null;

    if (target?.closest?.('[data-sonner-toaster]')) {
        return true;
    }

    return Array.from(
        document.querySelectorAll('[data-test^="calendar-panel-"][inert]'),
    ).some((element) => {
        const rect = element.getBoundingClientRect();

        return (
            rect.width > 0 &&
            pointer.clientX >= rect.left &&
            pointer.clientX <= rect.right &&
            pointer.clientY >= rect.top &&
            pointer.clientY <= rect.bottom
        );
    });
}

/**
 * Panel bertumpuk kalender asisten (design/04 §16, D-310 butir 8–9, D-312 U5): detail → wizard → riwayat, atau walk-in.
 * Tumpukan dimiliki halaman (`state`); Esc dan `>` menutup panel teratas, "×" dan overlay menutup seluruhnya; wizard
 * berisi perubahan meminta konfirmasi buang. Detail JSON dimuat sekali untuk detail dan wizard; 404 menutup tumpukan.
 */
/**
 * Prop tambahan lokal (K2 putaran perbaikan 2, saran R2b S4; bukan kontrak bersama): token yang dinaikkan halaman setelah
 * urut ulang berhasil agar detail dimuat ulang tanpa memasang ulang seluruh panel (B8).
 */
export type CalendarPanelsExtraProps = {
    detailReloadToken?: number;
};

export function CalendarPanels({
    state,
    familyRelationships,
    cancellationCutoffMinutes,
    onStateChange,
    onClose,
    onChanged,
    onSavingChange,
    calendar,
    onMoveRequest,
    detailReloadToken = 0,
}: CalendarPanelsProps & CalendarPanelsExtraProps) {
    const { stack } = state;
    const { layers, removeExited } = usePanelLayers(stack);
    const triggerRef = useRef<HTMLElement | null>(state.trigger);
    const stackRef = useRef(stack);
    // Tombol yang membuka tiap panel bertumpuk (kunci = kunci lapisan). Dicatat dari klik, bukan dari fokus: klik di
    // Safari atau lewat alat bantu tidak memfokuskan tombol (V4 T6).
    const openersRef = useRef(new Map<string, HTMLElement>());
    const [isWizardDirty, setWizardDirty] = useState(false);
    const [pendingClose, setPendingClose] = useState<CloseScope | null>(null);
    const [saveSummary, setSaveSummary] = useState<string | null>(null);
    const appointmentId = appointmentIdOf(stack);
    const detail = usePanelJson<CalendarAppointmentDetail>(
        appointmentId === null ? null : show.url(appointmentId),
        () => closeWithError(PANEL_TEXT.detail.notFound),
    );

    // Token muat ulang naik (urut ulang berhasil, B8): ambil ulang detail; nilai awal tidak memicu pengambilan ganda.
    const [seenReloadToken, setSeenReloadToken] = useState(detailReloadToken);

    if (seenReloadToken !== detailReloadToken) {
        setSeenReloadToken(detailReloadToken);
        detail.reload();
    }

    useEffect(() => {
        stackRef.current = stack;

        if (state.trigger !== null) {
            triggerRef.current = state.trigger;
        }
    });

    if (appointmentId === null && saveSummary !== null) {
        setSaveSummary(null);
    }

    function performClose(scope: CloseScope): void {
        if (scope === 'all' || stack.length <= 1) {
            onClose();

            return;
        }

        onStateChange({ ...state, stack: stack.slice(0, -1) });
    }

    function requestClose(scope: CloseScope): void {
        const closesWizard =
            scope === 'all'
                ? stack.some((entry) => entry.type === 'wizard')
                : stack.at(-1)?.type === 'wizard';

        if (isWizardDirty && closesWizard) {
            setPendingClose(scope);

            return;
        }

        performClose(scope);
    }

    function push(entry: CalendarPanelEntry, opener: HTMLElement): void {
        openersRef.current.set(`${stack.length}-${entry.type}`, opener);
        onStateChange({ ...state, stack: [...stack, entry] });
    }

    /**
     * Fokus kembali ke pemicu (design/04 §16.3): seluruh tumpukan tertutup → pemicu panel pertama; panel teratas
     * tertutup → tombol yang membukanya, atau judul panel yang kini teratas bila tombol itu tidak ada lagi.
     */
    function returnFocus(opener: HTMLElement | null): void {
        if (stackRef.current.length === 0) {
            triggerRef.current?.focus();

            return;
        }

        if (opener !== null && opener.isConnected && opener !== document.body) {
            opener.focus();

            return;
        }

        document
            .querySelector<HTMLElement>(
                '[data-test^="calendar-panel-"]:not([inert]) h2',
            )
            ?.focus();
    }

    function closeWithError(message: string): void {
        toast.error(message, { duration: Infinity });
        onClose();
    }

    function renderPanel({ entry, index }: PanelLayerEntry) {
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
                        onAccessLost={closeWithError}
                        onSavingChange={onSavingChange}
                        onMoveRequest={onMoveRequest}
                    />
                );
            case 'wizard':
                return (
                    <ExamWizardPanel
                        detail={detail.data}
                        startStep={entry.start_step}
                        isFirst={isFirst}
                        onClose={() => requestClose(isFirst ? 'all' : 'top')}
                        onDirtyChange={setWizardDirty}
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
                        onSaved={(summary) => {
                            setSaveSummary(summary);
                            setWizardDirty(false);
                            detail.reload();
                            performClose(isFirst ? 'all' : 'top');
                        }}
                        onAccessLost={closeWithError}
                    />
                );
            case 'history':
                return (
                    <VisitHistoryPanel
                        appointmentId={entry.appointment_id}
                        patientName={detail.data?.patient_name ?? null}
                        isFirst={isFirst}
                        onClose={() => requestClose(isFirst ? 'all' : 'top')}
                        onAccessLost={closeWithError}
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
                        // atas daftar sesi; fokus kembali ke tombol "Daftarkan pasien" (§16.3).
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
            case 'walk-in':
                return (
                    <WalkInPanel
                        session={entry.session}
                        isFirst={isFirst}
                        familyRelationships={familyRelationships}
                        cancellationCutoffMinutes={cancellationCutoffMinutes}
                        onClose={() => requestClose(isFirst ? 'all' : 'top')}
                        onSessionChange={(session) =>
                            onStateChange({
                                ...state,
                                stack: stack.map((item, position) =>
                                    position === index
                                        ? { type: 'walk-in', session }
                                        : item,
                                ),
                            })
                        }
                        onChanged={onChanged}
                    />
                );
        }
    }

    const openCount = stack.length;

    return (
        <div data-test="calendar-panels">
            {layers.map((layer) => (
                <PanelLayer
                    key={layer.key}
                    kind={layer.entry.type}
                    index={layer.index}
                    depth={layer.open ? openCount - 1 - layer.index : 0}
                    open={layer.open}
                    onEscape={() => requestClose('top')}
                    onPointerDownOutside={(event) => {
                        if (!isOnLowerPanel(event)) {
                            requestClose('all');
                        }
                    }}
                    onCloseAutoFocus={(focusedOnOpen) =>
                        returnFocus(
                            openersRef.current.get(layer.key) ?? focusedOnOpen,
                        )
                    }
                    onExited={() => removeExited(layer.key)}
                >
                    {renderPanel(layer)}
                </PanelLayer>
            ))}

            <DiscardChangesDialog
                open={pendingClose !== null}
                patientName={detail.data?.patient_name ?? ''}
                onCancel={() => setPendingClose(null)}
                onDiscard={() => {
                    const scope = pendingClose ?? 'top';
                    setPendingClose(null);
                    setWizardDirty(false);
                    performClose(scope);
                }}
            />
        </div>
    );
}
