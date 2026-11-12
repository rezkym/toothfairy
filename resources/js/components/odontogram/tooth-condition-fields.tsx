import { conditionAbbreviation } from '@/components/odontogram/odontogram-options';
import type {
    ToothConditionOption,
    ToothSurfaceOption,
} from '@/components/odontogram/odontogram-options';
import { WHOLE_TOOTH_LABEL } from '@/components/odontogram/odontogram-options';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/** Nilai radio "Seluruh gigi" (`surface = null`, glossary §6.1). */
export const WHOLE = 'whole';

export type ToothConditionForm = {
    conditionId: string;
    surface: string;
    note: string;
};

const OPTION =
    'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-input bg-card px-3 text-sm has-checked:border-primary has-checked:bg-primary-soft has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-focus-visible:outline-solid md:min-h-10';

const RADIO = 'size-4 shrink-0 accent-primary outline-hidden';

/**
 * Isian dialog kondisi gigi (design/04 §12, D-180 b): "Kondisi" (radio singkatan + label lengkap), "Permukaan" ("Seluruh
 * gigi" + `ToothSurface`), "Catatan" (maks 255, batas kolom D-178). Radio native agar dapat dipakai keyboard.
 */
export function ToothConditionFields({
    form,
    onChange,
    conditions,
    surfaces,
}: {
    form: ToothConditionForm;
    onChange: (form: ToothConditionForm) => void;
    conditions: ToothConditionOption[];
    surfaces: ToothSurfaceOption[];
}) {
    return (
        <>
            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">Kondisi</legend>
                <div className="grid gap-2 sm:grid-cols-2">
                    {conditions.map((condition) => (
                        <label key={condition.id} className={OPTION}>
                            <input
                                type="radio"
                                name="tooth_condition_id"
                                value={condition.id}
                                checked={
                                    form.conditionId === String(condition.id)
                                }
                                onChange={() =>
                                    onChange({
                                        ...form,
                                        conditionId: String(condition.id),
                                    })
                                }
                                className={RADIO}
                            />
                            <span className="w-9 shrink-0 font-semibold">
                                {conditionAbbreviation(condition)}
                            </span>{' '}
                            <span className="min-w-0 break-words">
                                {condition.label}
                            </span>
                        </label>
                    ))}
                </div>
            </fieldset>

            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">Permukaan</legend>
                <div className="grid grid-cols-2 gap-2">
                    {[
                        { value: WHOLE, label: WHOLE_TOOTH_LABEL },
                        ...surfaces,
                    ].map((surface) => (
                        <label key={surface.value} className={OPTION}>
                            <input
                                type="radio"
                                name="surface"
                                value={surface.value}
                                checked={form.surface === surface.value}
                                onChange={() =>
                                    onChange({
                                        ...form,
                                        surface: surface.value,
                                    })
                                }
                                className={RADIO}
                            />
                            <span className="min-w-0 break-words">
                                {surface.label}
                            </span>
                        </label>
                    ))}
                </div>
            </fieldset>

            <div className="grid gap-2">
                <Label htmlFor="tooth-note">Catatan</Label>
                <Textarea
                    id="tooth-note"
                    name="note"
                    maxLength={255}
                    value={form.note}
                    onChange={(event) =>
                        onChange({ ...form, note: event.target.value })
                    }
                />
            </div>
        </>
    );
}
