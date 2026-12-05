import { createContext, useContext } from 'react';
import type { FileVisibilityControl } from '@/components/medical-files/medical-file-list';

/** Zona waktu cabang kunjungan dan pengaturan visibilitas milik panel; kolom tabel lampiran tetap di module scope (D-265). */
type MedicalFileListContextValue = {
    timeZone: string;
    visibility?: FileVisibilityControl;
};

const MedicalFileListContext =
    createContext<MedicalFileListContextValue | null>(null);

export const MedicalFileListProvider = MedicalFileListContext.Provider;

export function useMedicalFileList(): MedicalFileListContextValue {
    const value = useContext(MedicalFileListContext);

    if (value === null) {
        throw new Error(
            'useMedicalFileList harus dipakai di dalam MedicalFileListProvider.',
        );
    }

    return value;
}
