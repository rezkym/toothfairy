import { ToothConditionColor } from '@/components/admin/tooth-condition-color';
import type { ToothCondition } from '@/components/admin/tooth-condition-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';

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
        <table
            data-test="tooth-condition-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Kode</th>
                    <th className={HEAD}>Label</th>
                    <th className={HEAD}>Simbol</th>
                    <th className={HEAD}>Warna</th>
                    <th className={HEAD}>Status</th>
                    <th className={HEAD}>
                        <span className="sr-only">Aksi</span>
                    </th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {conditions.map((condition) => (
                    <tr
                        key={condition.id}
                        data-test={`tooth-condition-${condition.id}`}
                        className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
                    >
                        <td
                            className={`col-start-1 row-start-2 min-w-0 text-xs break-words text-muted-foreground md:whitespace-nowrap ${CELL}`}
                        >
                            {condition.code}
                        </td>
                        <td
                            className={`col-start-1 row-start-1 min-w-0 ${CELL}`}
                        >
                            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                {condition.label}
                            </p>
                        </td>
                        <td
                            className={`col-start-1 row-start-3 flex min-w-0 flex-wrap items-center gap-x-1 text-sm break-words md:whitespace-nowrap ${CELL}`}
                        >
                            <span className="text-muted-foreground md:hidden">
                                Simbol:
                            </span>
                            {condition.symbol ?? (
                                <span className="text-muted-foreground">
                                    Belum diatur
                                </span>
                            )}
                        </td>
                        <td
                            className={`col-start-1 row-start-4 flex items-center gap-x-1 text-sm ${CELL}`}
                        >
                            <span className="text-muted-foreground md:hidden">
                                Warna:
                            </span>
                            <ToothConditionColor color={condition.color} />
                        </td>
                        <td className={`col-start-2 row-start-1 ${CELL}`}>
                            <Badge
                                tone={
                                    condition.is_active ? 'success' : 'neutral'
                                }
                            >
                                {condition.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </td>
                        <td
                            className={`col-start-3 row-span-4 row-start-1 self-center md:text-right ${CELL}`}
                        >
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
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
