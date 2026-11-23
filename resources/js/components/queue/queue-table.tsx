import { DataTable } from '@/components/data-table/data-table';
import type { DataTableRowProps } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import { QUEUE_COLUMNS } from '@/components/queue/queue-columns';
import type {
    QueueAction,
    QueueAppointment,
} from '@/components/queue/queue-options';
import { QueueRowContext } from '@/components/queue/queue-row-context';
import { QueueSelectedActions } from '@/components/queue/queue-selected-actions';
import { cn } from '@/lib/utils';
import { show } from '@/routes/staff/queue';

/** Grid ponsel: nomor | pasien | status | kolom pilih baris (satu kolom `auto` tambahan di kanan, D-265). */
const ROW_CLASS =
    'grid-cols-[3rem_minmax(0,1fr)_auto_auto] gap-x-2 px-2 md:px-0';

/** Baris `in_service` berlatar `--primary-soft` (design/04 §7.3). */
function queueRowProps(appointment: QueueAppointment): DataTableRowProps {
    return {
        'data-test': `queue-row-${appointment.id}`,
        className: cn(
            ROW_CLASS,
            appointment.status === 'in_service' &&
                'bg-primary-soft hover:bg-primary-soft',
        ),
    };
}

/**
 * Tabel antrean petugas = Data Table (D-265) tanpa urut kolom, paginasi, dan cari; pilih baris memakai id janji, jadi
 * pilihan bertahan saat polling mengganti data; baris terpilih dapat ditandai tidak hadir sekaligus (D-271). Kolom: `queue-columns`; teks dan pola D-149 butir 6–8. Ponsel (<768px):
 * daftar dua baris (design/03 §6).
 */
export function QueueTable({
    appointments,
    timeZone,
    processing,
    onAction,
    onMarkNoShow,
    onRestore,
}: {
    appointments: QueueAppointment[];
    timeZone: string;
    processing: boolean;
    onAction: (appointment: QueueAppointment, action: QueueAction) => void;
    onMarkNoShow?: (appointment: QueueAppointment) => void;
    onRestore?: (appointment: QueueAppointment) => void;
}) {
    const table = useDataTable({
        columns: QUEUE_COLUMNS,
        rows: appointments,
        getRowId: (appointment) => String(appointment.id),
        getRowLabel: (appointment) => appointment.patient_name,
        url: show().url,
    });

    return (
        <QueueRowContext.Provider
            value={{ timeZone, processing, onAction, onMarkNoShow, onRestore }}
        >
            <QueueSelectedActions
                ids={(table.select?.ids ?? []).map(Number)}
                onDone={() => table.select?.clear()}
            />
            <DataTable
                table={table}
                data-test="queue-table"
                emptyState={
                    <p
                        data-test="queue-empty"
                        className="text-sm text-muted-foreground"
                    >
                        Belum ada pasien terdaftar di sesi ini.
                    </p>
                }
                rowProps={queueRowProps}
            />
        </QueueRowContext.Provider>
    );
}
