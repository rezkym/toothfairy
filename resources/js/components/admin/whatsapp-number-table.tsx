import { Link, router, usePage } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { useRef, useState } from 'react';
import { WhatsappSessionDialog } from '@/components/admin/whatsapp-session-dialogs';
import type { SessionAction } from '@/components/admin/whatsapp-session-dialogs';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { Badge } from '@/components/ui/badge';
import type { BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { show } from '@/routes/admin/whatsapp';
import * as branches from '@/routes/admin/whatsapp/branches';
import * as main from '@/routes/admin/whatsapp/main';

export type WhatsappNumber = {
    session: string;
    name: string;
    branch: { id: number; name: string } | null;
    phone_masked: string | null;
    account_name: string | null;
    state: 'connected' | 'disconnected' | 'needs_pairing' | 'not_configured';
    state_label: string;
    last_connected_at: string | null;
    failures_24h: number | null;
};

const tones: Record<WhatsappNumber['state'], BadgeTone> = {
    connected: 'success',
    disconnected: 'danger',
    needs_pairing: 'warning',
    not_configured: 'neutral',
};

function NumberActions({ row }: { row: WhatsappNumber }) {
    const [dialog, setDialog] = useState<{
        action: SessionAction;
        trigger: HTMLElement | null;
    } | null>(null);
    const menu = useRef<HTMLButtonElement>(null);
    const [connecting, setConnecting] = useState(false);
    const { branch, name, state } = row;
    if (state === 'not_configured' && branch) {
        return (
            <Button
                type="button"
                size="sm"
                variant="outline"
                className="h-11 md:h-8"
                aria-label={`Hubungkan ${name}`}
                disabled={connecting}
                onClick={() => {
                    setConnecting(true);
                    router.post(
                        branches.connect.url(branch.id),
                        {},
                        {
                            preserveScroll: true,
                            onFinish: () => setConnecting(false),
                        },
                    );
                }}
            >
                {connecting && <Spinner />}Hubungkan
            </Button>
        );
    }
    const scan = state === 'needs_pairing';
    return (
        <div className="flex flex-wrap items-center justify-end gap-1 xl:flex-nowrap">
            {scan ? (
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    className="h-11 md:h-8"
                >
                    <Link
                        href={
                            branch ? branches.qr.url(branch.id) : main.qr.url()
                        }
                        aria-label={`Scan QR ${name}`}
                        preserveScroll
                    >
                        Scan QR
                    </Link>
                </Button>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="h-11 text-danger-foreground hover:text-danger-foreground md:h-8"
                    aria-label={`Sambung ulang ${name}`}
                    onClick={(e) =>
                        setDialog({ action: 'reset', trigger: e.currentTarget })
                    }
                >
                    Sambung ulang
                </Button>
            )}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        ref={menu}
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-11 md:size-8"
                        data-test={`whatsapp-menu-${branch?.id ?? 'main'}`}
                        aria-label={`Menu ${name}`}
                    >
                        <EllipsisVertical aria-hidden />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    onCloseAutoFocus={(event) => {
                        if (dialog) event.preventDefault();
                    }}
                >
                    {scan && (
                        <DropdownMenuItem
                            onSelect={() =>
                                setDialog({
                                    action: 'reset',
                                    trigger: menu.current,
                                })
                            }
                        >
                            Sambung ulang
                        </DropdownMenuItem>
                    )}
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() =>
                            setDialog({
                                action: 'destroy',
                                trigger: menu.current,
                            })
                        }
                    >
                        Hapus sesi
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            {dialog && (
                <WhatsappSessionDialog
                    row={row}
                    {...dialog}
                    onClose={() => setDialog(null)}
                />
            )}
        </div>
    );
}

function Value({
    label,
    value,
}: {
    label: string;
    value: string | number | null;
}) {
    return (
        <>
            <span className="text-muted-foreground md:hidden">{label} </span>
            <span
                className={value === null ? 'text-muted-foreground' : undefined}
            >
                {value ?? '—'}
            </span>
        </>
    );
}

function LastConnected({ iso }: { iso: string | null }) {
    const { clinicTimezone } = usePage().props;
    return (
        <Value
            label="Terakhir tersambung:"
            value={iso ? formatDateTimeWithZone(iso, clinicTimezone) : null}
        />
    );
}

// Saat sidebar mulai tampil, ruang tabel masih selebar tablet.
const COLUMN_PADDING = 'lg:px-2 xl:px-3';
const column = createDataTableColumnHelper<WhatsappNumber>();
const columns = column.columns([
    column.accessor('name', {
        id: 'name',
        header: 'Cabang',
        cell: ({ row }) => (
            <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                {row.original.name}
            </p>
        ),
        meta: {
            cell: `${COLUMN_PADDING} col-start-1 row-start-1 min-w-0`,
            head: COLUMN_PADDING,
        },
    }),
    column.accessor('phone_masked', {
        id: 'phone',
        header: 'Nomor WhatsApp',
        cell: ({ row }) => (
            <Value label="Nomor:" value={row.original.phone_masked} />
        ),
        meta: {
            cell: `${COLUMN_PADDING} col-span-full row-start-2 text-sm tabular-nums`,
            head: COLUMN_PADDING,
        },
    }),
    column.accessor('account_name', {
        id: 'account',
        header: 'Nama akun',
        cell: ({ row }) => (
            <Value label="Nama akun:" value={row.original.account_name} />
        ),
        meta: {
            cell: `${COLUMN_PADDING} col-span-full row-start-3 min-w-0 text-sm break-words`,
            head: COLUMN_PADDING,
        },
    }),
    column.accessor('state', {
        id: 'state',
        header: 'Status',
        cell: ({ row }) => (
            <>
                <Badge tone={tones[row.original.state]}>
                    {row.original.state_label}
                </Badge>
                {row.original.state === 'not_configured' && (
                    <p
                        data-test="whatsapp-main-fallback"
                        className="text-xs text-muted-foreground"
                    >
                        (memakai nomor utama)
                    </p>
                )}
            </>
        ),
        meta: {
            cell: `${COLUMN_PADDING} col-start-2 row-start-1 text-right md:text-left`,
            head: COLUMN_PADDING,
        },
    }),
    column.accessor('last_connected_at', {
        id: 'last',
        header: 'Terakhir tersambung',
        cell: ({ row }) => (
            <LastConnected iso={row.original.last_connected_at} />
        ),
        meta: {
            cell: `${COLUMN_PADDING} col-span-full row-start-4 text-sm break-words tabular-nums`,
            head: COLUMN_PADDING,
        },
    }),
    column.accessor('failures_24h', {
        id: 'failures',
        header: 'Gagal kirim 24 jam',
        cell: ({ row }) => (
            <Value
                label="Gagal kirim 24 jam:"
                value={row.original.failures_24h}
            />
        ),
        meta: {
            cell: `${COLUMN_PADDING} col-span-full row-start-5 text-sm tabular-nums md:text-right`,
            head: `${COLUMN_PADDING} text-right`,
        },
    }),
    column.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <NumberActions row={row.original} />,
        meta: {
            cell: `${COLUMN_PADDING} col-span-full row-start-6 text-right`,
            head: COLUMN_PADDING,
            hideHeader: true,
        },
    }),
]);

export function WhatsappNumberTable({
    numbers,
}: {
    numbers: WhatsappNumber[];
}) {
    const table = useDataTable({
        columns,
        rows: numbers,
        getRowId: (row) => row.session,
        url: show.url(),
        selectable: false,
    });
    return (
        <DataTable
            table={table}
            data-test="whatsapp-number-table"
            emptyState={
                <span data-test="whatsapp-numbers-empty">
                    Belum ada nomor WhatsApp.
                </span>
            }
        />
    );
}
