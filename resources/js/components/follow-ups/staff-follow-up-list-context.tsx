import { createContext, useContext } from 'react';
import type { FollowUpRowActions } from '@/components/follow-ups/staff-follow-up-list';

/** Aksi baris tab Kontrol `staff/visits/show` milik panel (sheet/dialog); kolom tabel tetap di module scope (D-265). */
const StaffFollowUpListContext = createContext<FollowUpRowActions | null>(null);

export const StaffFollowUpListProvider = StaffFollowUpListContext.Provider;

export function useFollowUpRowActions(): FollowUpRowActions {
    const actions = useContext(StaffFollowUpListContext);

    if (actions === null) {
        throw new Error(
            'useFollowUpRowActions harus dipakai di dalam StaffFollowUpListProvider.',
        );
    }

    return actions;
}
