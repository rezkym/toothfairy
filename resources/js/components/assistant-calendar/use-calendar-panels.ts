import { useState } from 'react';
import type {
    CalendarPanelEntry,
    CalendarPanelsOpeners,
    CalendarPanelsState,
} from '@/types/assistant-calendar';

const CLOSED: CalendarPanelsState = { stack: [], trigger: null };

type CalendarPanels = {
    state: CalendarPanelsState;
    /** Pendaftaran yang panelnya terbuka (kartu ber-`aria-expanded`); null bila tidak ada. */
    openAppointmentId: number | null;
    /** Penyimpanan wizard sedang berjalan: reload periodik dijeda (S3). */
    saving: boolean;
    openers: CalendarPanelsOpeners;
    setState: (next: CalendarPanelsState) => void;
    /** Mengganti pemicu fokus-kembali tanpa mengubah tumpukan (mis. ke kartu baru setelah walk-in, N2). */
    setTrigger: (trigger: HTMLElement) => void;
    setSaving: (saving: boolean) => void;
    /**
     * Pindah sesi berhasil (R2/V5 B8, keputusan orchestrator): entri tumpukan yang membawa pendaftaran lama diganti id
     * pendaftaran pengganti, sehingga panel memuat detail baru (bukan data basi).
     */
    replaceAppointment: (oldId: number, newId: number) => void;
    /** Menutup seluruh tumpukan dan mengembalikan fokus ke pemicu panel pertama (domains/08-assistant-calendar/ui.md §3.8). */
    close: () => void;
};

function appointmentIdOf(entry: CalendarPanelEntry | undefined): number | null {
    return entry !== undefined && 'appointment_id' in entry
        ? entry.appointment_id
        : null;
}

/** State tumpukan panel yang dimiliki halaman kalender (`CalendarPanelsState`, domains/08-assistant-calendar/ui.md §2.8, §3.8) beserta pemicunya. */
export function useCalendarPanels(): CalendarPanels {
    const [state, setState] = useState<CalendarPanelsState>(CLOSED);
    const [saving, setSaving] = useState(false);

    const openers: CalendarPanelsOpeners = {
        openAppointment: (id, trigger = null) =>
            setState({
                stack: [{ type: 'detail', appointment_id: id }],
                trigger,
            }),
        openWalkIn: (session, trigger = null) =>
            setState({ stack: [{ type: 'walk-in', session }], trigger }),
        // Chip "+N pasien" (D-313): panel daftar pasien sesi selalu paling bawah tumpukan (domains/08-assistant-calendar/ui.md §2.8).
        openSessionList: (session, columnKey, trigger = null) =>
            setState({
                stack: [
                    {
                        type: 'session-list',
                        session_id: session.id,
                        column_key: columnKey,
                    },
                ],
                trigger,
            }),
        openNeedsAttention: (trigger = null) =>
            setState({ stack: [{ type: 'needs-attention' }], trigger }),
    };

    function close(): void {
        const { trigger } = state;

        setState(CLOSED);
        setSaving(false);
        // Setelah panel lepas dari DOM; elemen yang sudah hilang (mis. kartu pindah setelah reload) dilewati.
        queueMicrotask(() => {
            if (trigger?.isConnected) {
                trigger.focus();
            }
        });
    }

    return {
        state,
        openAppointmentId: appointmentIdOf(state.stack[0]),
        saving,
        openers,
        setState,
        setTrigger: (trigger) =>
            setState((current) => ({ ...current, trigger })),
        setSaving,
        replaceAppointment: (oldId, newId) =>
            setState((current) => ({
                ...current,
                stack: current.stack.map((entry) =>
                    'appointment_id' in entry && entry.appointment_id === oldId
                        ? { ...entry, appointment_id: newId }
                        : entry,
                ),
            })),
        close,
    };
}
