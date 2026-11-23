import { INVITE_KEYS } from '@/components/assistants/assistant-options';
import type { Invite } from '@/components/assistants/assistant-options';
import { inviteColumns } from '@/components/assistants/invite-columns';
import { RevokeActionProvider } from '@/components/assistants/revoke-action-context';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/assistants';

/**
 * Tabel undangan (design/06 §4, ACCESS-03; teks D-84, D-249; D-265): Data Table dengan urut kolom (cabang, kedaluwarsa),
 * pilih baris, paginasi `invites_page`, dan "Batalkan" untuk undangan `can_revoke`. Ponsel: daftar dua baris.
 */
export function InviteTable({
    invites,
    onRevoke,
    isFiltered,
}: {
    invites: Paginated<Invite>;
    onRevoke: (id: number) => void;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: inviteColumns,
        rows: invites.data,
        paginator: invites,
        getRowId: (invite) => String(invite.id),
        url: index().url,
        keys: INVITE_KEYS,
        getRowLabel: (invite) => `undangan ${invite.branch_name}`,
    });

    return (
        <RevokeActionProvider value={{ onRevoke }}>
            <DataTable
                table={table}
                data-test="invite-table"
                emptyState={
                    <p
                        data-test="invite-empty"
                        className="text-sm text-muted-foreground"
                    >
                        {isFiltered
                            ? 'Tidak ada undangan yang cocok. Periksa kata kunci.'
                            : 'Belum ada undangan.'}
                    </p>
                }
                pagination={{ label: 'Halaman daftar undangan' }}
                rowProps={(invite) => ({ 'data-test': `invite-${invite.id}` })}
            />
        </RevokeActionProvider>
    );
}
