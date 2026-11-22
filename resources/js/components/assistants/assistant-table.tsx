import { ASSIGNMENT_TONE } from '@/components/assistants/assistant-options';
import type { Assistant } from '@/components/assistants/assistant-options';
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
import { formatDateTime } from '@/lib/format-date';

/**
 * Tabel asisten (design/06 §4, ACCESS-03; teks D-84, D-87): nama, cabang, badge `AssignmentStatus`, sejak, dan "Cabut" per
 * baris yang belum Dicabut. Ponsel: daftar dua baris (design/03 §6).
 */
export function AssistantTable({
    assistants,
    onRevoke,
}: {
    assistants: Assistant[];
    onRevoke: (id: number) => void;
}) {
    return (
        <Table data-test="assistant-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Nama</TableHead>
                    <TableHead>Cabang</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>Sejak</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {assistants.map((assistant) => (
                    <TableRow
                        key={assistant.id}
                        data-test={`assistant-${assistant.id}`}
                    >
                        <TableCell className="col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium">
                            {assistant.name}
                        </TableCell>
                        <TableCell
                            data-test={`assistant-${assistant.id}-branch`}
                            className="col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground"
                        >
                            {assistant.branch_name}
                        </TableCell>
                        <TableCell
                            data-test={`assistant-${assistant.id}-status`}
                            className="col-start-2 row-start-1 text-right md:text-left"
                        >
                            <Badge tone={ASSIGNMENT_TONE[assistant.status]}>
                                {assistant.status_label}
                            </Badge>
                        </TableCell>
                        <TableCell
                            data-test={`assistant-${assistant.id}-since`}
                            className="col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums"
                        >
                            <span className="md:hidden">Sejak: </span>
                            {assistant.created_at === null
                                ? '—'
                                : formatDateTime(
                                      assistant.created_at,
                                      assistant.branch_timezone,
                                  )}
                        </TableCell>
                        <TableCell className="col-start-2 row-start-2 self-center text-right">
                            {assistant.status !== 'revoked' && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-label={`Cabut ${assistant.name}`}
                                    data-test={`revoke-assignment-${assistant.id}`}
                                    className="h-11 text-danger-foreground md:h-8"
                                    onClick={() => onRevoke(assistant.id)}
                                >
                                    Cabut
                                </Button>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
