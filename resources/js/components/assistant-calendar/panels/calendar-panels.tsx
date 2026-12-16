import { useState } from 'react';
import { toast } from 'sonner';

import { CalendarPanelContent } from '@/components/assistant-calendar/panels/calendar-panel-content';
import {
    appointmentIdOf,
    isOnLowerPanel,
} from '@/components/assistant-calendar/panels/calendar-panels-stack';
import { DiscardChangesDialog } from '@/components/assistant-calendar/panels/discard-changes-dialog';
import { PanelLayer } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { usePanelJson } from '@/components/assistant-calendar/panels/use-panel-json';
import { usePanelLayers } from '@/components/assistant-calendar/panels/use-panel-layers';
import { usePanelStack } from '@/components/assistant-calendar/panels/use-panel-stack';
import { show } from '@/routes/staff/calendar/appointments';
import type {
    CalendarAppointmentDetail,
    CalendarPanelsProps,
} from '@/types/assistant-calendar';

/**
 * Panel bertumpuk kalender asisten (domains/08-assistant-calendar/ui.md §2.8, §3.8, D-310 butir 8–9, D-312 U5): detail → wizard → riwayat, atau walk-in.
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
    needsAttention,
    onOpenAttentionDate,
    detailReloadToken = 0,
}: CalendarPanelsProps & CalendarPanelsExtraProps) {
    const { stack } = state;
    const { layers, removeExited } = usePanelLayers(stack);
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

    const panels = usePanelStack({ state, onStateChange, onClose });

    if (appointmentId === null && saveSummary !== null) {
        setSaveSummary(null);
    }

    function closeWithError(message: string): void {
        toast.error(message, { duration: Infinity });
        onClose();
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
                    onEscape={() => panels.requestClose('top')}
                    onPointerDownOutside={(event) => {
                        if (!isOnLowerPanel(event)) {
                            panels.requestClose('all');
                        }
                    }}
                    onCloseAutoFocus={(focusedOnOpen) =>
                        panels.returnFocus(layer.key, focusedOnOpen)
                    }
                    onExited={() => removeExited(layer.key)}
                >
                    <CalendarPanelContent
                        layer={layer}
                        detail={detail}
                        saveSummary={saveSummary}
                        familyRelationships={familyRelationships}
                        cancellationCutoffMinutes={cancellationCutoffMinutes}
                        calendar={calendar}
                        requestClose={panels.requestClose}
                        push={panels.push}
                        onWizardDirtyChange={panels.setWizardDirty}
                        onWizardSaved={(summary, isFirst) => {
                            setSaveSummary(summary);
                            panels.setWizardDirty(false);
                            detail.reload();
                            panels.performClose(isFirst ? 'all' : 'top');
                        }}
                        onWalkInSessionChange={(index, session) =>
                            onStateChange({
                                ...state,
                                stack: stack.map((item, position) =>
                                    position === index
                                        ? { type: 'walk-in', session }
                                        : item,
                                ),
                            })
                        }
                        onAccessLost={closeWithError}
                        onChanged={onChanged}
                        onSavingChange={onSavingChange}
                        onMoveRequest={onMoveRequest}
                        needsAttention={needsAttention}
                        onOpenAttentionDate={onOpenAttentionDate}
                    />
                </PanelLayer>
            ))}

            <DiscardChangesDialog
                open={panels.pendingClose !== null}
                patientName={detail.data?.patient_name ?? ''}
                onCancel={() => panels.setPendingClose(null)}
                onDiscard={panels.discardAndClose}
            />
        </div>
    );
}
