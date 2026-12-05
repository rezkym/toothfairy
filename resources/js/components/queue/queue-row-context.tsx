import { createContext, useContext } from 'react';
import type {
    QueueAction,
    QueueAppointment,
} from '@/components/queue/queue-options';

/**
 * Data dinamis halaman yang dibutuhkan sel antrean. Kolom Data Table ditulis di module scope (TanStack butuh referensi
 * stabil), jadi handler, `processing`, dan zona waktu dibaca sel lewat context ini, bukan lewat closure per render.
 */
export type QueueRowContextValue = {
    timeZone: string;
    processing: boolean;
    onAction: (appointment: QueueAppointment, action: QueueAction) => void;
    /** Opsional: rekomendasi baris `late` (D-151) dan item menu bila `actions.mark_no_show` (D-154 butir 1). */
    onMarkNoShow?: (appointment: QueueAppointment) => void;
    /** Opsional: item menu "Pulihkan ke antrean" bila `actions.restore` (D-152, D-154 butir 1). */
    onRestore?: (appointment: QueueAppointment) => void;
};

export const QueueRowContext = createContext<QueueRowContextValue | null>(null);

export function useQueueRow(): QueueRowContextValue {
    const value = useContext(QueueRowContext);

    if (value === null) {
        throw new Error('Sel antrean harus berada di dalam QueueTable.');
    }

    return value;
}
