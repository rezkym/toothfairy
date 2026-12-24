import { router } from '@inertiajs/react';
import { useState } from 'react';

import PatientDentitionController from '@/actions/App/Http/Controllers/Staff/PatientDentitionController';
import { resolveDentition } from '@/components/odontogram/dentition';
import type {
    DentitionBasis,
    OdontogramDentition,
} from '@/components/odontogram/dentition';
import type { OdontogramMode } from '@/components/odontogram/odontogram-options';
import type { SaveQueue } from '@/components/odontogram/save-queue';

/**
 * Jenis gigi tampilan: dasar otomatis (pilihan tersimpan → umur + gigi tercatat → Permanen) atau pilihan manual, yang
 * disimpan per pasien bila berhak dan hanya memuat ulang props jenis gigi. Tanpa hak simpan, pilihan hanya untuk tampilan ini.
 */
export function useDentitionChoice({
    visitId,
    dentition,
    recordedTeeth,
    beforeChange,
    queue,
}: {
    visitId: number;
    dentition: OdontogramDentition | null;
    /** Gigi tercatat awal (untuk dasar otomatis). */
    recordedTeeth: number[];
    /** Dijalankan sebelum jenis gigi berganti (mis. kirim data periodontal yang tertunda). */
    beforeChange: () => void;
    queue: SaveQueue;
}) {
    const initial = resolveDentition(dentition, recordedTeeth);
    const [mode, setMode] = useState<OdontogramMode>(initial.mode);
    const [basis, setBasis] = useState<DentitionBasis>(initial.basis);
    const canSave = dentition?.can.update === true;

    function persist(value: OdontogramMode | null) {
        if (!canSave) {
            return;
        }

        // Jenis gigi tanpa versi; kegagalannya tidak membatalkan "Muat ulang".
        queue.add('dentition', (done) =>
            router.put(
                PatientDentitionController.update.url(visitId),
                { dentition: value },
                {
                    preserveScroll: true,
                    preserveState: true,
                    async: true,
                    only: ['odontogram_dentition'],
                    onFinish: () => done(true),
                },
            ),
        );
    }

    return {
        mode,
        basis,
        canSave,
        change: (next: OdontogramMode) => {
            beforeChange();
            setMode(next);
            setBasis('manual');
            persist(next);
        },
        /** "Kembali otomatis": dasar dihitung ulang tanpa pilihan tersimpan, lalu pilihan dihapus. */
        reset: () => {
            const auto = resolveDentition(
                dentition === null ? null : { ...dentition, preference: null },
                recordedTeeth,
            );

            beforeChange();
            setMode(auto.mode);
            setBasis(auto.basis);
            persist(null);
        },
    };
}
