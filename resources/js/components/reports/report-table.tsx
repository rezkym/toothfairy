import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';

export type ReportRow = { key: string | number; name: string; count: number };

/**
 * Tabel ringkas laporan dua kolom (design/04 §7.1, design/03 §6, D-210 a): kartu dasar berjudul, opsional satu catatan,
 * kolom identitas lalu "Kunjungan" rata kanan `tabular-nums`; tetap tabel di semua lebar, bergulir di bingkainya sendiri
 * dengan kolom pertama menempel. Kosong: bingkai + judul + satu kalimat (design/04 §10).
 */
export function ReportTable({
    testId,
    title,
    note,
    nameHeader,
    rows,
    emptyText,
    className,
}: {
    testId: string;
    title: string;
    note?: string;
    nameHeader: string;
    rows: ReportRow[];
    emptyText: string;
    className?: string;
}) {
    const titleId = `${testId}-title`;

    return (
        <section
            data-test={testId}
            aria-labelledby={titleId}
            className={cn(
                'min-w-0 rounded-2xl border border-border bg-card p-4 md:p-5',
                className,
            )}
        >
            <h2 id={titleId} className="text-base font-semibold">
                {title}
            </h2>
            {note !== undefined && (
                <p className="mt-1 text-sm text-muted-foreground">{note}</p>
            )}

            {rows.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    {emptyText}
                </p>
            ) : (
                <div className="mt-2 overflow-x-auto">
                    <Table className="table">
                        <TableHeader className="not-sr-only table-header-group">
                            <TableRow
                                variant="head"
                                className="border-b border-rule"
                            >
                                <TableHead className="sticky left-0 bg-card">
                                    {nameHeader}
                                </TableHead>
                                <TableHead className="text-right tabular-nums">
                                    Kunjungan
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody className="table-row-group">
                            {rows.map((row) => (
                                <TableRow
                                    key={row.key}
                                    className="group/row table-row min-h-0 py-0 last:border-b-0"
                                >
                                    <TableCell className="sticky left-0 bg-card px-2 font-medium break-words group-hover/row:bg-accent lg:px-3">
                                        {row.name}
                                    </TableCell>
                                    <TableCell className="px-2 text-right font-medium tabular-nums lg:px-3">
                                        {row.count.toLocaleString('id-ID')}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </section>
    );
}
