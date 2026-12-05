import { PENDING_COLOR } from '@/components/odontogram/odontogram-style';
import type { SurfaceKey } from '@/components/odontogram/tooth-anatomy';
import type { ToothMark } from '@/components/odontogram/tooth-art';

/** Isian kondisi satu gigi di layar detail: kondisi, cakupan, permukaan terpilih, catatan. */
export type ToothDraftForm = {
    conditionId: string;
    scope: 'whole' | 'surfaces';
    picked: SurfaceKey[];
    note: string;
};

export const EMPTY_FORM: ToothDraftForm = {
    conditionId: '',
    scope: 'whole',
    picked: [],
    note: '',
};

/** Tingkat panel kanan: "Gigi n" → kelompok kondisi → kondisi terpilih. */
export type InspectorLevel = 'root' | 'group' | 'condition';

export function inspectorLevel(
    form: ToothDraftForm,
    groupKey: string | null,
): InspectorLevel {
    if (form.conditionId !== '') {
        return 'condition';
    }

    return groupKey === null ? 'root' : 'group';
}

/** Kelompok kondisi yang berlaku untuk seluruh gigi; kelompok lain per permukaan (keduanya bisa diganti). */
const WHOLE_TOOTH_GROUPS = ['missing', 'healthy'];

/** Cakupan awal setelah kondisi dipilih: gigi belum diwarnai sampai permukaan dipilih, kecuali kelompok seluruh gigi. */
export function defaultScope(groupKey: string): ToothDraftForm['scope'] {
    return WHOLE_TOOTH_GROUPS.includes(groupKey) ? 'whole' : 'surfaces';
}

/** Target entri: seluruh gigi (`null`) atau permukaan terpilih. */
export function draftTargets(form: ToothDraftForm): (SurfaceKey | null)[] {
    return form.scope === 'whole' ? [null] : form.picked;
}

/** Warna sementara pilihan yang belum diterapkan, digambar di gigi dengan nada `pending`. */
export function pendingMarks(form: ToothDraftForm): ToothMark[] {
    if (form.scope === 'whole' && form.conditionId === '') {
        return [];
    }

    return draftTargets(form).map((surface) => ({
        key: `pending-${surface ?? 'whole'}`,
        surface,
        color: PENDING_COLOR,
        tone: 'pending',
    }));
}
