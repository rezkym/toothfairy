import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/** Bentuk BranchOptionResource (domains/02-access-organization/backend.md §5, D-78): pilihan cabang aktif dan chip. */
export type BranchOption = { id: number; name: string };

/**
 * Daftar kotak centang cabang aktif (D-78, D-79). Kotak pertama ber-id `branch_ids` agar fokus galat mendarat di sana.
 * Tanpa `selected` (sheet tambah, di dalam `<Form>`) Radix Checkbox mengirim `branch_ids[]` lewat input tersembunyi
 * bawaannya; dengan `selected` + `onToggle` (sheet ubah, D-231) kotak terkendali karena `router.put` mengirim `branch_ids`
 * sendiri, termasuk `[]` saat semua dilepas.
 */
export function BranchField({
    branches,
    errors,
    selected,
    onToggle,
}: {
    branches: BranchOption[];
    errors: Errors;
    selected?: number[];
    onToggle?: (id: number, checked: boolean) => void;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm leading-none font-medium">
                Cabang praktik
            </legend>
            {branches.length === 0 ? (
                <p className="text-muted-foreground">
                    Belum ada cabang aktif. Tambah cabang dulu.
                </p>
            ) : (
                branches.map((branch, index) => {
                    const id =
                        index === 0 ? 'branch_ids' : `branch_ids-${branch.id}`;
                    const controlled =
                        selected === undefined
                            ? {
                                  name: 'branch_ids[]',
                                  value: String(branch.id),
                              }
                            : {
                                  checked: selected.includes(branch.id),
                                  onCheckedChange: (
                                      state: boolean | 'indeterminate',
                                  ) => onToggle?.(branch.id, state === true),
                              };

                    return (
                        <div
                            key={branch.id}
                            className="flex min-h-11 items-center gap-3"
                        >
                            <Checkbox
                                id={id}
                                data-test={`branch-option-${branch.id}`}
                                className="size-5"
                                {...controlled}
                                {...errorProps(errors, 'branch_ids')}
                            />
                            <Label
                                htmlFor={id}
                                className="flex min-h-11 flex-1 items-center text-base break-words"
                            >
                                {branch.name}
                            </Label>
                        </div>
                    );
                })
            )}
            <InputError id="branch_ids-error" message={errors.branch_ids} />
        </fieldset>
    );
}
