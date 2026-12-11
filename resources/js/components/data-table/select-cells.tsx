import type { Row, RowData, RowSelectionState } from '@tanstack/react-table';
import type { MouseEvent } from 'react';
import type { DataTableFeatures } from '@/components/data-table/data-table-features';
import {
    SELECT_ALL_LABEL,
    selectRowLabel,
} from '@/components/data-table/data-table-text';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { TableCell, TableHead } from '@/components/ui/table';

/**
 * Kolom pilih baris (D-265) di ponsel menjadi kolom tambahan di kanan (kolom grid terakhir), sehingga `col-start-1` dan
 * `col-start-2` milik halaman tidak bergeser; mulai md menjadi kolom pertama.
 */
const SELECT_CELL_CLASS =
    'max-md:-col-start-2 max-md:row-span-2 max-md:row-start-1 max-md:self-center md:w-10 md:pr-0';

/** Area sentuh 44px di ponsel dan 40px mulai md (design/06-accessibility.md §Tabel, kontrol, dan pemilih tanggal); kotak visualnya tetap kecil. */
function SelectCheckbox({
    checked,
    label,
    onCheckedChange,
    disabled,
}: {
    checked: boolean;
    label: string;
    onCheckedChange: (checked: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <Label className="flex size-11 items-center justify-center md:size-10">
            <Checkbox
                aria-label={label}
                checked={checked}
                disabled={disabled}
                onCheckedChange={(value) => onCheckedChange(value === true)}
            />
        </Label>
    );
}

// Keadaan tercentang dibaca dari `rowSelection` (sumber yang sama dengan ringkasan "n dari m baris dipilih").

export function SelectHeadCell({
    rows,
    rowSelection,
    onToggleAll,
}: {
    rows: { id: string }[];
    rowSelection: RowSelectionState;
    onToggleAll: (checked: boolean) => void;
}) {
    return (
        <TableHead className="w-10 md:pr-0">
            <SelectCheckbox
                checked={
                    rows.length > 0 && rows.every((row) => rowSelection[row.id])
                }
                disabled={rows.length === 0}
                label={SELECT_ALL_LABEL}
                onCheckedChange={onToggleAll}
            />
        </TableHead>
    );
}

export function SelectCell<TData extends RowData>({
    row,
    rowSelection,
    label,
}: {
    row: Row<DataTableFeatures, TData>;
    rowSelection: RowSelectionState;
    label: string;
}) {
    return (
        // Klik di area kotak centang tidak boleh membuka baris yang `interactive`.
        <TableCell
            className={SELECT_CELL_CLASS}
            onClick={(event: MouseEvent) => event.stopPropagation()}
        >
            <SelectCheckbox
                checked={rowSelection[row.id] === true}
                label={selectRowLabel(label)}
                onCheckedChange={(checked) => row.toggleSelected(checked)}
            />
        </TableCell>
    );
}
