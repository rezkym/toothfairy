import { Link } from '@inertiajs/react';
import {
    pendingButtonLabel,
    pendingButtonText,
} from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import { index as approvals } from '@/routes/staff/approvals';

/** Tombol "N menunggu" ke halaman Persetujuan (D-315); pemanggil menyembunyikannya bila 0. */
export function ToolbarPendingButton({ count }: { count: number }) {
    return (
        <Button
            asChild
            variant="outline"
            size="sm"
            data-toolbar-item="pending"
            className="h-11 shrink-0 md:h-8"
        >
            <Link
                href={approvals.url()}
                data-test="calendar-pending-button"
                aria-label={pendingButtonLabel(count)}
            >
                <span
                    aria-hidden="true"
                    className="size-2 shrink-0 rounded-full bg-warning-solid"
                />
                <span className="tabular-nums">{pendingButtonText(count)}</span>
            </Link>
        </Button>
    );
}
