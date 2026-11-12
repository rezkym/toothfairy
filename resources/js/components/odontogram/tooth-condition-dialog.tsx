import { useState } from 'react';
import type { FormEvent } from 'react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import {
    sortEntries,
    WHOLE_TOOTH_LABEL,
} from '@/components/odontogram/odontogram-options';
import {
    ToothConditionFields,
    WHOLE,
} from '@/components/odontogram/tooth-condition-fields';
import type { ToothConditionForm } from '@/components/odontogram/tooth-condition-fields';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
    ToothSurfaceOption,
} from '@/components/odontogram/odontogram-options';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

const EMPTY_FORM: ToothConditionForm = {
    conditionId: '',
    surface: WHOLE,
    note: '',
};

type BodyProps = {
    toothNumber: number;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    surfaces: ToothSurfaceOption[];
    editable: boolean;
    onApply: (tooth: number, entries: OdontogramDraftEntry[]) => void;
    onOpenChange: (open: boolean) => void;
};

/** Isi dialog; Radix membuang isi saat tertutup, jadi membuka lagi selalu mulai dari draf terbaru (pola D-174). */
function ToothConditionBody({
    toothNumber,
    entries,
    conditions,
    surfaces,
    editable,
    onApply,
    onOpenChange,
}: BodyProps) {
    const [working, setWorking] = useState(sortEntries(entries));
    const [form, setForm] = useState<ToothConditionForm>(EMPTY_FORM);
    const surfaceLabel = (value: string) =>
        surfaces.find((surface) => surface.value === value)?.label ??
        WHOLE_TOOTH_LABEL;

    function edit(entry: OdontogramDraftEntry) {
        setForm({
            conditionId: String(entry.tooth_condition_id),
            surface: entry.surface ?? WHOLE,
            note: entry.note ?? '',
        });
    }

    // Pasangan (gigi, permukaan) unik [D-178]: isian untuk permukaan yang sudah ada menggantikan entri itu.
    function apply(event: FormEvent) {
        event.preventDefault();
        const condition = conditions.find(
            (item) => String(item.id) === form.conditionId,
        );
        const surface = form.surface === WHOLE ? null : form.surface;
        const next =
            condition === undefined
                ? working
                : [
                      ...working.filter((entry) => entry.surface !== surface),
                      {
                          tooth_number: toothNumber,
                          surface,
                          surface_label:
                              surface === null
                                  ? WHOLE_TOOTH_LABEL
                                  : surfaceLabel(surface),
                          tooth_condition_id: condition.id,
                          condition_label: condition.label,
                          note: form.note.trim() === '' ? null : form.note,
                          recorded_on: null,
                      },
                  ];

        onApply(toothNumber, sortEntries(next));
        onOpenChange(false);
    }

    return (
        <form onSubmit={apply} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>Gigi {toothNumber}</DialogTitle>
                <DialogDescription className={cn(!editable && 'sr-only')}>
                    Pilih kondisi, permukaan, dan catatan.
                </DialogDescription>
            </DialogHeader>

            {working.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada kondisi gigi yang dicatat.
                </p>
            ) : (
                <ul className="grid">
                    {working.map((entry) => (
                        <li
                            key={entry.surface ?? WHOLE}
                            data-test={`tooth-entry-${entry.surface ?? WHOLE}`}
                            className="flex items-center gap-2 border-b border-rule py-2 text-sm"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="break-words">
                                    {entry.condition_label} ·{' '}
                                    {entry.surface_label}
                                </p>
                                {entry.note !== null && (
                                    <p className="break-words text-muted-foreground">
                                        {entry.note}
                                    </p>
                                )}
                            </div>
                            {editable && (
                                <>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className={CONTROL_SIZE}
                                        onClick={() => edit(entry)}
                                    >
                                        Ubah
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        data-test={`remove-tooth-entry-${entry.surface ?? WHOLE}`}
                                        className={CONTROL_SIZE}
                                        onClick={() =>
                                            setWorking(
                                                working.filter(
                                                    (item) => item !== entry,
                                                ),
                                            )
                                        }
                                    >
                                        Hapus entri
                                    </Button>
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {editable && (
                <ToothConditionFields
                    form={form}
                    onChange={setForm}
                    conditions={conditions}
                    surfaces={surfaces}
                />
            )}

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-test="cancel-tooth-condition-button"
                    className={CONTROL_SIZE}
                    onClick={() => onOpenChange(false)}
                >
                    Kembali
                </Button>
                {editable && (
                    <Button
                        type="submit"
                        data-test="apply-tooth-condition-button"
                        className={CONTROL_SIZE}
                    >
                        Terapkan
                    </Button>
                )}
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog kondisi gigi (design/04 §12, D-180 b): daftar entri gigi itu (+ "Ubah"/"Hapus entri"), pilihan "Kondisi"
 * (singkatan + label), "Permukaan" ("Seluruh gigi" + `ToothSurface`), "Catatan" (maks 255). "Terapkan" hanya mengubah
 * draf di layar; penyimpanan lewat tombol tab ("Simpan"/"Ajukan perubahan"). Hanya-baca: daftar + "Kembali".
 */
export function ToothConditionDialog({
    open,
    toothNumber,
    onCloseAutoFocus,
    ...props
}: Omit<BodyProps, 'toothNumber'> & {
    open: boolean;
    toothNumber: number | null;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={props.onOpenChange}>
            <DialogContent
                data-test="tooth-condition-dialog"
                className="max-h-[calc(100svh-2rem)] overflow-y-auto"
                onCloseAutoFocus={onCloseAutoFocus}
            >
                {toothNumber !== null && (
                    <ToothConditionBody toothNumber={toothNumber} {...props} />
                )}
            </DialogContent>
        </Dialog>
    );
}
