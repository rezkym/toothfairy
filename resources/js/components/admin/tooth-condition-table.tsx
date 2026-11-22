import { ToothConditionColor } from '@/components/admin/tooth-condition-color';
import type { ToothCondition } from '@/components/admin/tooth-condition-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

/**
 * Tabel kondisi gigi (design/06 §5, D-215): kode (abu kecil), label, simbol, warna, status. Ponsel menjadi daftar
 * empat baris (design/03 §6): label + status, kode, simbol, lalu warna.
 */
export function ToothConditionTable({
    conditions,
    onEdit,
}: {
    conditions: ToothCondition[];
    onEdit: (id: number) => void;
}) {
    return (
        <Table data-test="tooth-condition-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Kode</TableHead>
                    <TableHead>Label</TableHead>
                    <TableHead>Simbol</TableHead>
                    <TableHead>Warna</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {conditions.map((condition) => (
                    <TableRow
                        key={condition.id}
                        data-test={`tooth-condition-${condition.id}`}
                        className="grid-cols-[minmax(0,1fr)_auto_auto]"
                    >
                        <TableCell className="col-start-1 row-start-2 min-w-0 text-xs break-words text-muted-foreground md:whitespace-nowrap">
                            {condition.code}
                        </TableCell>
                        <TableCell className="col-start-1 row-start-1 min-w-0">
                            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                {condition.label}
                            </p>
                        </TableCell>
                        <TableCell className="col-start-1 row-start-3 flex min-w-0 flex-wrap items-center gap-x-1 text-sm break-words md:whitespace-nowrap">
                            <span className="text-muted-foreground md:hidden">
                                Simbol:
                            </span>
                            {condition.symbol ?? (
                                <span className="text-muted-foreground">
                                    Belum diatur
                                </span>
                            )}
                        </TableCell>
                        <TableCell className="col-start-1 row-start-4 flex items-center gap-x-1 text-sm">
                            <span className="text-muted-foreground md:hidden">
                                Warna:
                            </span>
                            <ToothConditionColor color={condition.color} />
                        </TableCell>
                        <TableCell className="col-start-2 row-start-1">
                            <Badge
                                tone={
                                    condition.is_active ? 'success' : 'neutral'
                                }
                            >
                                {condition.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </TableCell>
                        <TableCell className="col-start-3 row-span-4 row-start-1 self-center md:text-right">
                            <Button
                                type="button"
                                variant="ghost"
                                aria-label={`Ubah ${condition.label}`}
                                data-test={`edit-tooth-condition-${condition.id}`}
                                className="h-11 md:h-8"
                                onClick={() => onEdit(condition.id)}
                            >
                                Ubah
                            </Button>
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
