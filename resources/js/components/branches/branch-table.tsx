import type { ReactNode } from 'react';
import type { Branch } from '@/components/branches/branch-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ExpandableText } from '@/components/expandable-text';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

const COLUMN_COUNT = 5;

/**
 * Tabel cabang `admin/branches` (design/06 §5, SCHED-01, OPS-07; teks D-77, D-255): nama, alamat ("Tampilkan selengkapnya"
 * bila panjang), zona waktu, badge Aktif/Nonaktif, dan satu tombol ghost "Ubah". Di ponsel menjadi daftar dua baris
 * (design/03 §6): baris 1 nama + status, baris 2 alamat · zona waktu. Sheet ubah dimiliki halaman. Tanpa baris tabel
 * tetap tampil dan `emptyState` berada di satu baris yang menjangkau semua kolom (D-273).
 */
export function BranchTable({
    branches,
    emptyState,
    onEdit,
}: {
    branches: Branch[];
    emptyState: ReactNode;
    onEdit: (id: number) => void;
}) {
    return (
        <Table data-test="branch-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Nama</TableHead>
                    <TableHead>Alamat</TableHead>
                    <TableHead>Zona waktu</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {branches.length === 0 && (
                    <TableEmpty columnCount={COLUMN_COUNT}>
                        {emptyState}
                    </TableEmpty>
                )}
                {branches.map((branch) => (
                    <TableRow
                        key={branch.id}
                        data-test={`branch-${branch.id}`}
                        className="grid-cols-[minmax(0,1fr)_auto_auto] gap-y-0"
                    >
                        <TableCell className="col-start-1 row-start-1 min-w-0">
                            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                {branch.name}
                            </p>
                        </TableCell>
                        <TableCell className="col-start-1 row-start-2 min-w-0 text-sm text-muted-foreground">
                            {branch.address === null ? (
                                '—'
                            ) : (
                                <ExpandableText>
                                    {branch.address}
                                </ExpandableText>
                            )}
                        </TableCell>
                        <TableCell className="col-start-2 row-start-2 text-sm text-muted-foreground">
                            {branch.timezone}
                        </TableCell>
                        <TableCell className="col-start-2 row-start-1">
                            <Badge
                                tone={branch.is_active ? 'success' : 'neutral'}
                            >
                                {branch.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </TableCell>
                        <TableCell className="col-start-3 row-span-2 row-start-1 self-center md:text-right">
                            <Button
                                type="button"
                                variant="ghost"
                                aria-label={`Ubah ${branch.name}`}
                                data-test={`edit-branch-${branch.id}`}
                                className="h-11 md:h-8"
                                onClick={() => onEdit(branch.id)}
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
