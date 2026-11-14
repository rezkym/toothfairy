import { Form } from '@inertiajs/react';
import { useState } from 'react';
import ToothConditionController from '@/actions/App/Http/Controllers/Admin/ToothConditionController';
import {
    isValidConditionColor,
    ToothConditionSwatch,
} from '@/components/admin/tooth-condition-color';
import {
    CONTROL_SIZE,
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Bentuk ToothConditionResource (03-system-design §2.2, D-215). */
export type ToothCondition = {
    id: number;
    code: string;
    label: string;
    symbol: string | null;
    color: string | null;
    is_active: boolean;
};

const FIELDS = ['label', 'symbol', 'color', 'is_active'];

const HELP = 'text-sm text-muted-foreground';

/** Isian warna teks hex + pratinjau 16px di sampingnya (bukan input color: tidak bisa kosong, beda tiap browser). */
function ColorField({ initial, errors }: { initial: string; errors: Errors }) {
    const [value, setValue] = useState(initial);
    const preview = value.trim();

    return (
        <div className="grid gap-2">
            <Label htmlFor="color">
                Warna{' '}
                <span className="font-normal text-muted-foreground">
                    (opsional)
                </span>
            </Label>
            <div className="flex items-center gap-3">
                <Input
                    id="color"
                    name="color"
                    autoComplete="off"
                    spellCheck={false}
                    placeholder="#D97706"
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    className={`${CONTROL_SIZE} bg-card tabular-nums`}
                    {...errorProps(errors, 'color')}
                />
                {isValidConditionColor(preview) && (
                    <ToothConditionSwatch color={preview} />
                )}
            </div>
            <p className={HELP}>
                Contoh: #D97706. Kosongkan bila belum diatur.
            </p>
            <InputError id="color-error" message={errors.color} />
        </div>
    );
}

/**
 * Kotak centang "Kondisi aktif". Radix Checkbox bukan input native, jadi nilainya dikirim lewat input tersembunyi
 * `1`/`0` agar mematikan status benar-benar terkirim (boolean).
 */
function ActiveField({
    initial,
    errors,
}: {
    initial: boolean;
    errors: Errors;
}) {
    const [checked, setChecked] = useState(initial);

    return (
        <div className="grid gap-2">
            <div className="flex min-h-11 items-center gap-3">
                <Checkbox
                    id="is_active"
                    className="size-5"
                    checked={checked}
                    onCheckedChange={(value) => setChecked(value === true)}
                    {...errorProps(errors, 'is_active')}
                />
                <Label
                    htmlFor="is_active"
                    className="min-h-11 flex-1 text-base"
                >
                    Kondisi aktif
                </Label>
                <input
                    type="hidden"
                    name="is_active"
                    value={checked ? '1' : '0'}
                />
            </div>
            <p className={HELP}>
                Kondisi nonaktif tidak bisa dipilih untuk catatan baru. Catatan
                lama tetap tampil.
            </p>
            <InputError id="is_active-error" message={errors.is_active} />
        </div>
    );
}

/**
 * Sheet tambah/ubah kondisi gigi (design/04 §8.2, teks D-215): pola BranchSheet. `condition` kosong = tambah (POST),
 * terisi = ubah (PATCH); `code` tidak pernah diisi/diubah di sini (dibuat server dari label).
 */
export function ToothConditionSheet({
    condition,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    condition: ToothCondition | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const form = condition
        ? ToothConditionController.update.form(condition.id)
        : ToothConditionController.store.form();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={
                condition ? `Ubah kondisi ${condition.label}` : 'Tambah kondisi'
            }
        >
            <Form
                key={condition?.id ?? 'new'}
                {...form}
                options={{ preserveScroll: true, preserveState: true }}
                onSuccess={() => onOpenChange(false)}
                className="flex min-h-0 flex-1 flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <FocusFirstError
                            errors={errors}
                            processing={processing}
                            fields={FIELDS}
                        />
                        <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-6 md:px-6">
                            {condition && (
                                <Alert variant="warning">
                                    <AlertDescription>
                                        Perubahan label dan simbol juga tampil
                                        pada catatan odontogram lama.
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="grid gap-2">
                                <Label htmlFor="label">Label</Label>
                                <Input
                                    id="label"
                                    name="label"
                                    autoComplete="off"
                                    defaultValue={condition?.label ?? ''}
                                    className={`${CONTROL_SIZE} bg-card`}
                                    {...errorProps(errors, 'label')}
                                />
                                <InputError
                                    id="label-error"
                                    message={errors.label}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="symbol">
                                    Simbol{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="symbol"
                                    name="symbol"
                                    maxLength={4}
                                    autoComplete="off"
                                    defaultValue={condition?.symbol ?? ''}
                                    className={`${CONTROL_SIZE} bg-card`}
                                    {...errorProps(errors, 'symbol')}
                                />
                                <p className={HELP}>
                                    Singkatan di grafik odontogram. Disarankan 3
                                    huruf, maksimal 4.
                                </p>
                                <InputError
                                    id="symbol-error"
                                    message={errors.symbol}
                                />
                            </div>

                            <ColorField
                                initial={condition?.color ?? ''}
                                errors={errors}
                            />

                            <ActiveField
                                initial={condition?.is_active ?? true}
                                errors={errors}
                            />
                        </div>

                        <SheetActions
                            processing={processing}
                            saveTestId="save-tooth-condition-button"
                            cancelTestId="cancel-tooth-condition-button"
                        />
                    </>
                )}
            </Form>
        </FormSheet>
    );
}
