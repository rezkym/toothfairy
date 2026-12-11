import { Link, usePage } from '@inertiajs/react';
import { AdminListSection } from '@/components/admin/admin-list-section';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import type { Paginated } from '@/components/paginated';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format-date';
import { index, show } from '@/routes/admin/consent-texts';

/** Bentuk `ConsentTextResource` (domains/11-admin-settings/backend.md §5, D-216): tanpa `body`. */
export type ConsentTextRow = {
    id: number;
    consent_type: string;
    version: number;
    title: string;
    is_active: boolean;
    published_at: string | null;
    created_at: string;
};

function CreatedCell({ text }: { text: ConsentTextRow }) {
    const { clinicTimezone } = usePage().props;

    return (
        <>
            <span className="md:hidden">Dibuat: </span>
            {formatDateTime(text.created_at, clinicTimezone)}
        </>
    );
}

function PublishedCell({ text }: { text: ConsentTextRow }) {
    const { clinicTimezone } = usePage().props;

    return (
        <>
            <span className="md:hidden">Diterbitkan: </span>
            {text.published_at ? (
                formatDateTime(text.published_at, clinicTimezone)
            ) : (
                <span className="text-muted-foreground">—</span>
            )}
        </>
    );
}

const columnHelper = createDataTableColumnHelper<ConsentTextRow>();

/**
 * Kolom daftar versi teks persetujuan (domains/11-admin-settings/ui.md §2, teks D-217 a; D-265): Versi, Judul, Dibuat, Diterbitkan (tanggal + jam zona
 * klinik, "—" bila belum pernah diterbitkan), Status (badge Aktif/Nonaktif) dan "Buka". Tanpa urut kolom (urutan server: versi
 * terbesar dulu). Ponsel: baris 1 versi + judul + status + "Buka", baris 2-3 tanggal berlabel.
 */
const consentTextColumns = columnHelper.columns([
    columnHelper.accessor('version', {
        id: 'version',
        header: 'Versi',
        cell: ({ row }) => `Versi ${row.original.version}`,
        meta: {
            cell: 'col-start-1 row-start-1 text-base font-semibold whitespace-nowrap tabular-nums md:text-sm md:font-medium',
        },
    }),
    columnHelper.accessor('title', {
        id: 'title',
        header: 'Judul',
        meta: {
            cell: 'col-start-2 row-start-1 min-w-0 text-base break-words md:text-sm',
        },
    }),
    columnHelper.accessor('created_at', {
        id: 'created_at',
        header: 'Dibuat',
        cell: ({ row }) => <CreatedCell text={row.original} />,
        meta: {
            cell: 'col-span-2 col-start-1 row-start-2 text-muted-foreground tabular-nums md:whitespace-nowrap',
        },
    }),
    columnHelper.accessor('published_at', {
        id: 'published_at',
        header: 'Diterbitkan',
        cell: ({ row }) => <PublishedCell text={row.original} />,
        meta: {
            cell: 'col-span-2 col-start-1 row-start-3 text-muted-foreground tabular-nums md:whitespace-nowrap',
        },
    }),
    columnHelper.accessor('is_active', {
        id: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={row.original.is_active ? 'success' : 'neutral'}>
                {row.original.is_active ? 'Aktif' : 'Nonaktif'}
            </Badge>
        ),
        meta: { cell: 'col-start-3 row-start-1' },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => (
            <Button asChild variant="ghost" className="h-11 md:h-8">
                <Link
                    href={show.url(row.original.id)}
                    aria-label={`Buka versi ${row.original.version}`}
                    data-test={`open-consent-text-${row.original.id}`}
                >
                    Buka
                </Link>
            </Button>
        ),
        meta: {
            hideHeader: true,
            cell: 'col-start-3 row-span-2 row-start-2 self-center justify-self-end md:text-right',
        },
    }),
]);

/**
 * Daftar versi teks persetujuan `admin/consent-texts` (domains/11-admin-settings/ui.md §2, OPS-09; D-255, D-265): kolom cari otomatis dan Data Table
 * berpaginasi (`AdminListSection`).
 */
export function ConsentTextTable({
    texts,
    q,
}: {
    texts: Paginated<ConsentTextRow>;
    q: string | null;
}) {
    return (
        <AdminListSection
            id="consent-text"
            data-test="consent-text-table"
            noun="versi"
            search={{
                label: 'Cari teks persetujuan',
                placeholder: 'Judul atau nomor versi',
            }}
            url={index.url()}
            q={q}
            list={texts}
            columns={consentTextColumns}
            getRowId={(text) => String(text.id)}
            emptyText="Belum ada versi teks persetujuan."
            paginationLabel="Halaman daftar versi teks persetujuan"
            rowProps={(text) => ({
                'data-test': `consent-text-${text.id}`,
                className: 'grid-cols-[auto_minmax(0,1fr)_auto]',
            })}
        />
    );
}
