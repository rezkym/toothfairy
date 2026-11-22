import { useState } from 'react';

import { EMPTY_FORM } from '@/components/odontogram/tooth-draft-form';
import type { ToothDraftForm } from '@/components/odontogram/tooth-draft-form';

/** Isian kondisi dan kelompok terbuka untuk satu gigi; pindah gigi = mulai dari isian kosong (state per gigi). */
export function useToothDraft(tooth: number) {
    const [form, setForm] = useState<ToothDraftForm>(EMPTY_FORM);
    const [groupKey, setGroupKey] = useState<string | null>(null);
    const [formTooth, setFormTooth] = useState(tooth);

    if (formTooth !== tooth) {
        setFormTooth(tooth);
        setForm(EMPTY_FORM);
        setGroupKey(null);
    }

    return {
        form,
        groupKey,
        setForm,
        setGroupKey,
        reset() {
            setForm(EMPTY_FORM);
            setGroupKey(null);
        },
    };
}
