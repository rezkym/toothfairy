import { createContext, useContext } from 'react';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';

/** Pilihan dokter dan aksi "Ubah" yang dibutuhkan sel tabel jadwal rutin dan pengecualian; kolom tetap di module scope (D-265). */
export type ScheduleActions = {
    doctors: ScheduleDoctor[];
    onEdit: (id: number) => void;
};

const ScheduleActionsContext = createContext<ScheduleActions | null>(null);

export const ScheduleActionsProvider = ScheduleActionsContext.Provider;

export function useScheduleActions(): ScheduleActions {
    const actions = useContext(ScheduleActionsContext);

    if (actions === null) {
        throw new Error(
            'useScheduleActions harus dipakai di dalam ScheduleActionsProvider.',
        );
    }

    return actions;
}
