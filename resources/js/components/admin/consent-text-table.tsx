import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/format-date';
import { show } from '@/routes/admin/consent-texts';

const COLUMN_COUNT = 6;

/** Bentuk `ConsentTextResource` (03-system-design §2.2, D-216): tanpa `body`. */
export type ConsentTextRow = {
    id: number;
    consent_type: string;
    version: number;
    title: string;
    is_active: boolean;
    published_at: string | null;
    created_at: string;
};

/**
 * Daftar versi teks persetujuan (design/06 §5, teks D-217 a): Versi, Judul, Dibuat, Diterbitkan (tanggal + jam zona klinik,
 * "—" bila belum pernah diterbitkan), Status (badge Aktif/Nonaktif) dan "Buka". Urutan baris = urutan server (versi terbesar
 * dulu). Ponsel menjadi daftar (design/03 §6): baris 1 versi + judul + status + "Buka", baris 2-3 tanggal berlabel.
 * Tanpa baris tabel tetap tampil dan `emptyState` berada di satu baris yang menjangkau semua kolom (D-273).
 */
export function ConsentTextTable({
    texts,
    emptyState,
}: {
    texts: ConsentTextRow[];
    emptyState: ReactNode;
}) {
    const { clinicTimezone } = usePage().props;

    return (
        <Table data-test="consent-text-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Versi</TableHead>
                    <TableHead>Judul</TableHead>
                    <TableHead>Dibuat</TableHead>
                    <TableHead>Diterbitkan</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {texts.length === 0 && (
                    <TableEmpty columnCount={COLUMN_COUNT}>
                        {emptyState}
                    </TableEmpty>
                )}
                {texts.map((text) => (
                    <TableRow
                        key={text.id}
                        data-test={`consent-text-${text.id}`}
                        className="grid-cols-[auto_minmax(0,1fr)_auto]"
                    >
                        <TableCell className="col-start-1 row-start-1 text-base font-semibold whitespace-nowrap tabular-nums md:text-sm md:font-medium">
                            Versi {text.version}
                        </TableCell>
                        <TableCell className="col-start-2 row-start-1 min-w-0 text-base break-words md:text-sm">
                            {text.title}
                        </TableCell>
                        <TableCell className="col-span-2 col-start-1 row-start-2 text-muted-foreground tabular-nums md:whitespace-nowrap">
                            <span className="md:hidden">Dibuat: </span>
                            {formatDateTime(text.created_at, clinicTimezone)}
                        </TableCell>
                        <TableCell className="col-span-2 col-start-1 row-start-3 text-muted-foreground tabular-nums md:whitespace-nowrap">
                            <span className="md:hidden">Diterbitkan: </span>
                            {text.published_at ? (
                                formatDateTime(
                                    text.published_at,
                                    clinicTimezone,
                                )
                            ) : (
                                <span className="text-muted-foreground">—</span>
                            )}
                        </TableCell>
                        <TableCell className="col-start-3 row-start-1">
                            <Badge
                                tone={text.is_active ? 'success' : 'neutral'}
                            >
                                {text.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </TableCell>
                        <TableCell className="col-start-3 row-span-2 row-start-2 self-center justify-self-end md:text-right">
                            <Button
                                asChild
                                variant="ghost"
                                className="h-11 md:h-8"
                            >
                                <Link
                                    href={show.url(text.id)}
                                    aria-label={`Buka versi ${text.version}`}
                                    data-test={`open-consent-text-${text.id}`}
                                >
                                    Buka
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
