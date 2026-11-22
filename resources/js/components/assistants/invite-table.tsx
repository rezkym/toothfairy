import { INVITE_TONE } from '@/components/assistants/assistant-options';
import type { Invite } from '@/components/assistants/assistant-options';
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
 * Tabel undangan (design/06 §4, ACCESS-03; teks D-84, D-249): kode tersamar, cabang, badge `InviteStatus`, kedaluwarsa, dan
 * "Batalkan" untuk undangan `can_revoke` (aturan dari server). Ponsel: daftar dua baris (design/03 §6).
 */
export function InviteTable({
    invites,
    onRevoke,
}: {
    invites: Invite[];
    onRevoke: (id: number) => void;
}) {
    return (
        <Table data-test="invite-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Kode</TableHead>
                    <TableHead>Cabang</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>Kedaluwarsa</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {invites.map((invite) => (
                    <TableRow key={invite.id} data-test={`invite-${invite.id}`}>
                        <TableCell
                            data-test={`invite-${invite.id}-code`}
                            className="col-start-1 row-start-1 min-w-0 text-base font-semibold tracking-widest tabular-nums md:text-sm md:font-medium"
                        >
                            {invite.masked_code}
                        </TableCell>
                        <TableCell
                            data-test={`invite-${invite.id}-branch`}
                            className="col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground"
                        >
                            {invite.branch_name}
                        </TableCell>
                        <TableCell
                            data-test={`invite-${invite.id}-status`}
                            className="col-start-2 row-start-1 text-right md:text-left"
                        >
                            <Badge tone={INVITE_TONE[invite.status]}>
                                {invite.status_label}
                            </Badge>
                        </TableCell>
                        <TableCell
                            data-test={`invite-${invite.id}-expires`}
                            className="col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums"
                        >
                            <span className="md:hidden">Kedaluwarsa: </span>
                            {formatDateTimeWithZone(
                                invite.expires_at,
                                invite.branch_timezone,
                            )}
                        </TableCell>
                        <TableCell className="col-start-2 row-start-2 self-center text-right">
                            {invite.can_revoke && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    aria-label={`Batalkan undangan ${invite.branch_name}`}
                                    data-test={`revoke-invite-${invite.id}`}
                                    className="h-11 text-danger-foreground md:h-8"
                                    onClick={() => onRevoke(invite.id)}
                                >
                                    Batalkan
                                </Button>
                            )}
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
