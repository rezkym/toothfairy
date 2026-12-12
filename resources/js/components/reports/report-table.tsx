import { Card } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';

const COLUMN_COUNT = 2;

export type ReportRow = { key: string | number; name: string; count: number };

/**
 * Tabel ringkas laporan dua kolom (design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/03-layout-navigation.md §6, D-210 a): kartu dasar berjudul, opsional satu catatan,
 * kolom identitas lalu "Kunjungan" rata kanan `tabular-nums`; tetap tabel di semua lebar, bergulir di bingkainya sendiri
 * dengan kolom pertama menempel; bingkai `ui/table` adalah kontainer gulirnya (D-273). Kosong: tabel dan judul tetap
 * tampil, kalimat kosong di satu baris yang menjangkau kedua kolom (D-273, design/04-components/05-overlays-feedback.md §8).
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
        <Card
            role="region"
            data-test={testId}
            aria-labelledby={titleId}
            className={cn('min-w-0 gap-0', className)}
        >
            <h2 id={titleId} className="text-base font-semibold">
                {title}
            </h2>
            {note !== undefined && (
                <p className="mt-1 text-sm text-muted-foreground">{note}</p>
            )}

            <div className="mt-2">
                <Table className="table">
                    <TableHeader className="not-sr-only table-header-group">
                        <TableRow variant="head">
                            <TableHead className="sticky left-0 bg-card md:bg-muted">
                                {nameHeader}
                            </TableHead>
                            <TableHead className="text-right tabular-nums">
                                Kunjungan
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody className="table-row-group">
                        {rows.length === 0 && (
                            // Bukan TableEmpty: tabel laporan tetap ber-layout tabel di ponsel, jadi baris kosongnya
                            // harus `table-row` agar sel menjangkau kedua kolom.
                            <TableRow variant="empty" className="table-row">
                                <TableCell
                                    data-slot="table-empty"
                                    colSpan={COLUMN_COUNT}
                                    className="px-3 py-8 text-center text-muted-foreground"
                                >
                                    <p data-test={`${testId}-empty`}>
                                        {emptyText}
                                    </p>
                                </TableCell>
                            </TableRow>
                        )}
                        {rows.map((row) => (
                            <TableRow
                                key={row.key}
                                className="group/row table-row min-h-0 py-0"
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
        </Card>
    );
}
