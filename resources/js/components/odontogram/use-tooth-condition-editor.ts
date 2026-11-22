import { useState } from 'react';

import { asSurface } from '@/components/odontogram/odontogram-marks';
import { sortEntries } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { draftTargets } from '@/components/odontogram/tooth-draft-form';
import type {
    InspectorLevel,
    ToothDraftForm,
} from '@/components/odontogram/tooth-draft-form';

type Direction = 'forward' | 'back';

/**
 * Alur panel kanan layar detail: maju ke kelompok/kondisi, kembali satu tingkat, ubah entri tercatat, dan terapkan isian
 * ke draf. Pasangan (gigi, permukaan) unik [D-178]: isian untuk permukaan yang sudah ada menggantikan entri itu.
 */
export function useToothConditionEditor({
    tooth,
    entries,
    condition,
    form,
    level,
    surfaceLabel,
    onFormChange,
    onGroupChange,
    onApply,
}: {
    tooth: number;
    entries: OdontogramDraftEntry[];
    condition: ToothConditionOption | undefined;
    form: ToothDraftForm;
    level: InspectorLevel;
    surfaceLabel: (surface: string | null) => string;
    onFormChange: (form: ToothDraftForm) => void;
    onGroupChange: (key: string | null) => void;
    onApply: (entries: OdontogramDraftEntry[]) => void;
}) {
    const [editing, setEditing] = useState<OdontogramDraftEntry | null>(null);
    const [direction, setDirection] = useState<Direction>('forward');
    const targets = draftTargets(form);

    function forward(next: () => void) {
        setDirection('forward');
        next();
    }

    function back() {
        setDirection('back');

        if (level === 'condition') {
            setEditing(null);
            onFormChange({ ...form, conditionId: '', note: '' });
        } else {
            onGroupChange(null);
        }
    }

    function edit(entry: OdontogramDraftEntry) {
        const surface = asSurface(entry.surface);

        forward(() => {
            setEditing(entry);
            onFormChange({
                conditionId: String(entry.tooth_condition_id),
                scope: surface === null ? 'whole' : 'surfaces',
                picked: surface === null ? [] : [surface],
                note: entry.note ?? '',
            });
        });
    }

    function apply() {
        if (condition === undefined || targets.length === 0) {
            return;
        }

        const kept = entries.filter(
            (entry) =>
                entry !== editing &&
                !targets.includes(asSurface(entry.surface)),
        );
        const added = targets.map((surface) => ({
            tooth_number: tooth,
            surface,
            surface_label: surfaceLabel(surface),
            tooth_condition_id: condition.id,
            condition_label: condition.label,
            note: form.note.trim() === '' ? null : form.note,
            recorded_on: null,
        }));

        setDirection('back');
        setEditing(null);
        onGroupChange(null);
        onApply(sortEntries([...kept, ...added]));
    }

    return { direction, targets, forward, back, edit, apply };
}
