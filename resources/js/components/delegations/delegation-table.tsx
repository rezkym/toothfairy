import {
    DELEGATION_STATUS_TONE,
    MANAGE_VISIBILITY_LABEL,
} from '@/components/delegations/delegation-options';
import type { Delegation } from '@/components/delegations/delegation-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTimeWithZone } from '@/lib/format-date';

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const ROW =
    'grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';

/**
 * Tabel delegasi dokter (design/06 §4, design/04 §7.1, teks D-171): asisten, field (chip neutral; izin tampilan sebagai chip
 * teks D-25), cabang, berlaku sampai (tanggal + jam + singkatan zona cabang), badge `DelegationStatus` berlabel server.
 * Ponsel: daftar baris (nama + badge; cabang; chip; "Berlaku sampai:"; Cabut), pola `staff/assistants/index` (D-84).
 * Tombol "Cabut" hanya untuk status selain Dicabut (D-170); dialognya diurus halaman lewat `onRevoke`.
 */
export function DelegationTable({
    delegations,
    onRevoke,
}: {
    delegations: Delegation[];
    onRevoke: (id: number) => void;
}) {
    return (
        <>
            <table
                data-test="delegation-table"
                className="block w-full text-sm md:table"
            >
                <thead className="sr-only md:not-sr-only md:table-header-group">
                    <tr className="md:table-row">
                        <th className={HEAD}>Asisten</th>
                        <th className={HEAD}>Field</th>
                        <th className={HEAD}>Cabang</th>
                        <th className={HEAD}>Berlaku sampai</th>
                        <th className={HEAD}>Status</th>
                        <th className={HEAD}>
                            <span className="sr-only">Aksi</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="block md:table-row-group">
                    {delegations.map((delegation) => (
                        <DelegationRow
                            key={delegation.id}
                            delegation={delegation}
                            onRevoke={onRevoke}
                        />
                    ))}
                </tbody>
            </table>
            {delegations.length === 0 && (
                <p
                    data-test="delegation-empty"
                    className="text-sm text-muted-foreground"
                >
                    Belum ada delegasi. Beri delegasi agar asisten dapat
                    mengubah catatan medis tertentu.
                </p>
            )}
        </>
    );
}

function DelegationRow({
    delegation,
    onRevoke,
}: {
    delegation: Delegation;
    onRevoke: (id: number) => void;
}) {
    const id = delegation.id;
    const chips = [
        ...delegation.allowed_fields.map((field) => field.label),
        ...(delegation.can_manage_visibility ? [MANAGE_VISIBILITY_LABEL] : []),
    ];

    return (
        <tr data-test={`delegation-${id}`} className={ROW}>
            <td
                className={`col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium ${CELL}`}
            >
                {delegation.assistant_name}
            </td>
            <td
                data-test={`delegation-${id}-fields`}
                className={`col-span-2 col-start-1 row-start-3 min-w-0 ${CELL}`}
            >
                <ul className="flex flex-wrap gap-1.5">
                    {chips.map((label) => (
                        <li key={label}>
                            <Badge tone="neutral">{label}</Badge>
                        </li>
                    ))}
                </ul>
            </td>
            <td
                data-test={`delegation-${id}-branch`}
                className={`col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground ${CELL}`}
            >
                {delegation.branch_name}
            </td>
            <td
                data-test={`delegation-${id}-valid-until`}
                className={`col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums ${CELL}`}
            >
                <span className="md:hidden">Berlaku sampai: </span>
                {formatDateTimeWithZone(
                    delegation.valid_until,
                    delegation.branch_timezone,
                )}
            </td>
            <td
                data-test={`delegation-${id}-status`}
                className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
            >
                <Badge tone={DELEGATION_STATUS_TONE[delegation.status]}>
                    {delegation.status_label}
                </Badge>
            </td>
            <td
                className={`col-start-2 row-start-2 self-center text-right ${CELL}`}
            >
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
            </td>
        </tr>
    );
}
