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
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b border-rule">
                                <th className="sticky left-0 h-10 bg-card pr-3 text-left font-medium text-muted-foreground">
                                    {nameHeader}
                                </th>
                                <th className="h-10 pl-3 text-right font-medium text-muted-foreground tabular-nums">
                                    Kunjungan
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr
                                    key={row.key}
                                    className="group/row border-b border-rule last:border-b-0 hover:bg-accent"
                                >
                                    <td className="sticky left-0 h-12 bg-card py-3 pr-3 font-medium break-words group-hover/row:bg-accent">
                                        {row.name}
                                    </td>
                                    <td className="h-12 py-3 pl-3 text-right font-medium tabular-nums">
                                        {row.count.toLocaleString('id-ID')}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
