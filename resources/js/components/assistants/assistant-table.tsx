import { assistantColumns } from '@/components/assistants/assistant-columns';
import { ASSISTANT_KEYS } from '@/components/assistants/assistant-options';
import type { Assistant } from '@/components/assistants/assistant-options';
import { RevokeActionProvider } from '@/components/assistants/revoke-action-context';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/assistants';

/**
 * Tabel asisten (design/06 §4, ACCESS-03; teks D-84, D-87; D-265): Data Table dengan urut kolom (nama, cabang, sejak),
 * pilih baris, paginasi `assistants_page`, dan "Cabut" per baris yang belum Dicabut. Ponsel: daftar dua baris.
 */
export function AssistantTable({
    assistants,
    onRevoke,
    isFiltered,
}: {
    assistants: Paginated<Assistant>;
    onRevoke: (id: number) => void;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: assistantColumns,
        rows: assistants.data,
        paginator: assistants,
        getRowId: (assistant) => String(assistant.id),
        url: index().url,
        keys: ASSISTANT_KEYS,
        getRowLabel: (assistant) => assistant.name,
    });

    return (
        <RevokeActionProvider value={{ onRevoke }}>
            <DataTable
                table={table}
                data-test="assistant-table"
                emptyState={
                    <p
                        data-test="assistant-empty"
                        className="text-sm text-muted-foreground"
                    >
                        {isFiltered
                            ? 'Tidak ada asisten yang cocok. Periksa kata kunci.'
                            : 'Belum ada asisten. Buat undangan agar asisten dapat bergabung.'}
                    </p>
                }
                pagination={{ label: 'Halaman daftar asisten' }}
                rowProps={(assistant) => ({
                    'data-test': `assistant-${assistant.id}`,
                })}
            />
        </RevokeActionProvider>
    );
}
