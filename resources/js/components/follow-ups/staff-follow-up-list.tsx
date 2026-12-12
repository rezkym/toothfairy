import { usePage } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { ExpandableText } from '@/components/expandable-text';
import type { StaffFollowUp } from '@/components/follow-ups/follow-up';
import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';
import {
    StaffFollowUpListProvider,
    useFollowUpRowActions,
} from '@/components/follow-ups/staff-follow-up-list-context';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatLongCalendarDate } from '@/lib/format-date';

/** Aksi baris dokter pemilik (D-188, D-190 b): "Ubah" (sheet), "Tandai selesai" dan "Batalkan jadwal kontrol" (dialog). */
export type FollowUpRowActions = {
    onEdit: (followUp: StaffFollowUp) => void;
    onComplete: (followUp: StaffFollowUp) => void;
    onCancel: (followUp: StaffFollowUp) => void;
};

type Props = {
    emptyText: string;
    followUps: StaffFollowUp[];
    actions?: FollowUpRowActions;
};

/** Nama tanggal untuk `aria-label` aksi baris: tanggal lengkap atau "tanpa tanggal" (D-190 d). */
export function followUpDateLabel(followUp: StaffFollowUp): string {
    return followUp.due_on === null
        ? 'tanpa tanggal'
        : formatLongCalendarDate(followUp.due_on);
}

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

const columnHelper = createDataTableColumnHelper<StaffFollowUp>();

/** Ghost "Ubah" dan menu titik tiga, hanya pada baris `can_update` (D-188, D-190 b); baris lain kosong. */
function FollowUpActionsCell({ followUp }: { followUp: StaffFollowUp }) {
    const actions = useFollowUpRowActions();

    if (!followUp.can_update) {
        return null;
    }

    const dateLabel = followUpDateLabel(followUp);

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            <Button
                type="button"
                variant="ghost"
                aria-label={`Ubah jadwal kontrol ${dateLabel}`}
                data-test={`follow-up-edit-${followUp.id}`}
                className="rounded-lg px-3"
                onClick={() => actions.onEdit(followUp)}
            >
                Ubah
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Menu jadwal kontrol ${dateLabel}`}
                        data-test={`follow-up-menu-${followUp.id}`}
                        className="size-11 shrink-0 md:size-10"
                    >
                        <EllipsisVertical aria-hidden className="size-5" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        className={MENU_ITEM}
                        onSelect={() => actions.onComplete(followUp)}
                    >
                        Tandai selesai
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        className={MENU_ITEM}
                        onSelect={() => actions.onCancel(followUp)}
                    >
                        Batalkan jadwal kontrol
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

const dueOnColumn = columnHelper.accessor('due_on', {
    id: 'due_on',
    header: 'Tanggal kontrol',
    cell: ({ row }) =>
        row.original.due_on === null
            ? 'Tanpa tanggal kontrol'
            : formatLongCalendarDate(row.original.due_on),
    meta: {
        cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold break-words tabular-nums md:text-sm md:font-medium',
    },
});

const statusColumn = columnHelper.accessor('status', {
    id: 'status',
    header: 'Status',
    cell: ({ row }) => (
        <FollowUpStatusBadge
            status={row.original.status}
            statusLabel={row.original.status_label}
        />
    ),
    meta: { cell: 'col-start-2 row-start-1 text-right md:text-left' },
});

const noteColumn = columnHelper.accessor('note', {
    id: 'note',
    header: 'Saran kontrol',
    cell: ({ row }) => (
        <div className="whitespace-pre-line">
            <ExpandableText>{row.original.note ?? '—'}</ExpandableText>
        </div>
    ),
    meta: {
        cell: 'col-span-2 col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:w-1/2 md:min-w-40',
    },
});

/**
 * Kolom tab Kontrol `staff/visits/show` (domains/06-clinical-records/ui.md §2.3, MED-07; D-189, D-190, D-265), diturunkan dari daftar baris lama:
 * tanggal kontrol lengkap ("Tanpa tanggal kontrol" bila kosong), status, dan Saran kontrol utuh ("—" bila kosong). Kolom
 * aksi ("Ubah" + menu titik tiga) hanya ada bila halaman memberi `actions` (dokter pemilik). Tanpa urut kolom.
 */
const readonlyColumns = columnHelper.columns([
    dueOnColumn,
    statusColumn,
    noteColumn,
]);

const actionColumns = columnHelper.columns([
    dueOnColumn,
    statusColumn,
    noteColumn,
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <FollowUpActionsCell followUp={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-span-2 col-start-1 row-start-3 md:col-span-1',
        },
    }),
]);

/**
 * Tabel tab Kontrol petugas (domains/06-clinical-records/ui.md §2.3, design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, design/04-components/05-overlays-feedback.md §8, MED-07, D-189, D-190, D-265, D-273): judul "Jadwal kontrol" +
 * Data Table bergaris tanpa cari dan tanpa paginasi (dimuat utuh), tanpa teks jumlah. Dengan `actions`, baris `can_update`
 * mendapat ghost "Ubah" dan menu titik tiga ("Tandai selesai", "Batalkan jadwal kontrol") di kolom aksi. Tanpa baris, tabel
 * tetap tampil dan `emptyText` ada di dalamnya. Dipakai tab Kontrol `staff/visits/show`; tab Kontrol `staff/patients/show`
 * adalah Data Table berpaginasi (`StaffPatientFollowUpTable`).
 */
export function StaffFollowUpList({ emptyText, followUps, actions }: Props) {
    const { url } = usePage();
    const table = useDataTable({
        columns: actions === undefined ? readonlyColumns : actionColumns,
        rows: followUps,
        getRowId: (followUp) => String(followUp.id),
        url,
        selectable: false,
    });

    return (
        <section
            data-test="staff-follow-up-list"
            aria-labelledby="staff-follow-up-list-title"
            className="space-y-3"
        >
            <h2
                id="staff-follow-up-list-title"
                className="text-base font-semibold"
            >
                Jadwal kontrol
            </h2>
            <StaffFollowUpListProvider value={actions ?? null}>
                <DataTable
                    table={table}
                    data-test="staff-follow-up-table"
                    emptyState={emptyText}
                    rowProps={(followUp) => ({
                        'data-test': `staff-follow-up-${followUp.id}`,
                    })}
                />
            </StaffFollowUpListProvider>
        </section>
    );
}
