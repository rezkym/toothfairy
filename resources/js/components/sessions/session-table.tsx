import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { sessionColumns } from '@/components/sessions/session-columns';
import { SessionActionsProvider } from '@/components/sessions/session-context';
import { sessionLabel } from '@/components/sessions/session-options';
import type {
    Session,
    SessionDoctor,
} from '@/components/sessions/session-options';
import { index } from '@/routes/staff/sessions';

/**
 * Tabel sesi (design/06 §4, SCHED-06/08; teks D-102; D-265): Data Table dengan urut kolom (tanggal, dokter, cabang),
 * pilih baris, paginasi server, dan "Ubah" per baris. Ponsel: daftar dua baris (design/03 §6).
 */
export function SessionTable({
    sessions,
    doctors,
    onEdit,
    isFiltered,
}: {
    sessions: Paginated<Session>;
    doctors: SessionDoctor[];
    onEdit: (id: number) => void;
    isFiltered: boolean;
}) {
    const table = useDataTable({
        columns: sessionColumns,
        rows: sessions.data,
        paginator: sessions,
        getRowId: (session) => String(session.id),
        url: index().url,
        getRowLabel: sessionLabel,
    });

    return (
        <SessionActionsProvider value={{ doctors, onEdit }}>
            <DataTable
                table={table}
                data-test="session-table"
                emptyState={
                    <p
                        data-test="session-empty"
                        className="text-sm text-muted-foreground"
                    >
                        {isFiltered
                            ? 'Tidak ada sesi yang cocok. Periksa kata kunci.'
                            : 'Belum ada sesi pada tanggal ini.'}
                    </p>
                }
                pagination={{ label: 'Halaman daftar sesi' }}
                rowProps={(session) => ({
                    'data-test': `session-${session.id}`,
                })}
            />
        </SessionActionsProvider>
    );
}
