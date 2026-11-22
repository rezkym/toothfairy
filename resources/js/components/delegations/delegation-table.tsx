import {
    DELEGATION_STATUS_TONE,
    delegationChips,
} from '@/components/delegations/delegation-options';
import type {
    AssistantDelegation,
    Delegation,
} from '@/components/delegations/delegation-options';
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
import { formatDateTimeWithZone } from '@/lib/format-date';

/**
 * Tabel delegasi dokter (design/06 §4, design/04 §7.1, teks D-171): asisten, field (chip neutral; izin tampilan sebagai chip
 * teks D-25), cabang, berlaku sampai (tanggal + jam + singkatan zona cabang), badge `DelegationStatus` berlabel server.
 * Ponsel: daftar baris (nama + badge; cabang; chip; "Berlaku sampai:"; Cabut), pola `staff/assistants/index` (D-84).
 * Tombol "Cabut" hanya untuk status selain Dicabut (D-170); dialognya diurus halaman lewat `onRevoke`.
 * Audiens asisten (D-173, D-174): kolom "Dokter" (`doctor_name`), tanpa Cabut dan tanpa kolom aksi, teks kosong sendiri.
 */
export function DelegationTable(
    props:
        | {
              audience?: 'doctor';
              delegations: Delegation[];
              onRevoke: (id: number) => void;
              isFiltered?: boolean;
          }
        | {
              audience: 'assistant';
              delegations: AssistantDelegation[];
              isFiltered?: boolean;
          },
) {
    const isAssistant = props.audience === 'assistant';
    const rows = isAssistant
        ? props.delegations.map((delegation) => ({
              delegation,
              name: delegation.doctor_name,
          }))
        : props.delegations.map((delegation) => ({
              delegation,
              name: delegation.assistant_name,
          }));
    const onRevoke = isAssistant ? undefined : props.onRevoke;

    return (
        <>
            <Table data-test="delegation-table">
                <TableHeader>
                    <TableRow variant="head">
                        <TableHead>
                            {isAssistant ? 'Dokter' : 'Asisten'}
                        </TableHead>
                        <TableHead>Field</TableHead>
                        <TableHead>Cabang</TableHead>
                        <TableHead>Berlaku sampai</TableHead>
                        <TableHead>Status</TableHead>
                        {onRevoke && (
                            <TableHead>
                                <span className="sr-only">Aksi</span>
                            </TableHead>
                        )}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.map(({ delegation, name }) => (
                        <DelegationRow
                            key={delegation.id}
                            delegation={delegation}
                            name={name}
                            onRevoke={onRevoke}
                        />
                    ))}
                </TableBody>
            </Table>
            {rows.length === 0 && (
                <p
                    data-test="delegation-empty"
                    className="text-sm text-muted-foreground"
                >
                    {props.isFiltered
                        ? 'Tidak ada delegasi yang cocok. Periksa kata kunci.'
                        : isAssistant
                          ? 'Belum ada delegasi. Minta izin edit bila Anda perlu mengubah catatan medis tertentu.'
                          : 'Belum ada delegasi. Beri delegasi agar asisten dapat mengubah catatan medis tertentu.'}
                </p>
            )}
        </>
    );
}

function DelegationRow({
    delegation,
    name,
    onRevoke,
}: {
    delegation: Delegation;
    name: string;
    onRevoke?: (id: number) => void;
}) {
    const id = delegation.id;
    const chips = delegationChips(
        delegation.allowed_fields,
        delegation.can_manage_visibility,
    );

    return (
        <TableRow data-test={`delegation-${id}`} className="gap-y-2">
            <TableCell className="col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium">
                {name}
            </TableCell>
            <TableCell
                data-test={`delegation-${id}-fields`}
                className="col-span-2 col-start-1 row-start-3 min-w-0"
            >
                <ul className="flex flex-wrap gap-1.5">
                    {chips.map((label) => (
                        <li key={label}>
                            <Badge tone="neutral">{label}</Badge>
                        </li>
                    ))}
                </ul>
            </TableCell>
            <TableCell
                data-test={`delegation-${id}-branch`}
                className="col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground"
            >
                {delegation.branch_name}
            </TableCell>
            <TableCell
                data-test={`delegation-${id}-valid-until`}
                className="col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums"
            >
                <span className="md:hidden">Berlaku sampai: </span>
                {formatDateTimeWithZone(
                    delegation.valid_until,
                    delegation.branch_timezone,
                )}
            </TableCell>
            <TableCell
                data-test={`delegation-${id}-status`}
                className="col-start-2 row-start-1 text-right md:text-left"
            >
                <Badge tone={DELEGATION_STATUS_TONE[delegation.status]}>
                    {delegation.status_label}
                </Badge>
            </TableCell>
            {onRevoke && (
                <TableCell className="col-start-2 row-start-2 self-center text-right">
                    {delegation.status !== 'revoked' && (
                        <Button
                            type="button"
                            variant="outline"
                            aria-label={`Cabut delegasi ${delegation.assistant_name}`}
                            data-test={`revoke-delegation-${id}`}
                            className="h-11 text-danger-foreground md:h-8"
                            onClick={() => onRevoke(id)}
                        >
                            Cabut
                        </Button>
                    )}
                </TableCell>
            )}
        </TableRow>
    );
}
