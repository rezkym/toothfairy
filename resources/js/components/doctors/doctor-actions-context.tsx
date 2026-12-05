import { createContext, useContext } from 'react';
import type { DoctorRowMenuProps } from '@/components/doctors/doctor-row-menu';

/** Aksi dan izin baris tabel dokter yang dimiliki halaman (sheet dan dialog); kolom tetap di module scope (D-265). */
export type DoctorActions = Omit<DoctorRowMenuProps, 'doctor'>;

const DoctorActionsContext = createContext<DoctorActions | null>(null);

export const DoctorActionsProvider = DoctorActionsContext.Provider;

export function useDoctorActions(): DoctorActions {
    const actions = useContext(DoctorActionsContext);

    if (actions === null) {
        throw new Error(
            'useDoctorActions harus dipakai di dalam DoctorActionsProvider.',
        );
    }

    return actions;
}
