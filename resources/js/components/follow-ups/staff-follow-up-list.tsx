import { CalendarClock, EllipsisVertical } from 'lucide-react';

import type { StaffFollowUp } from '@/components/follow-ups/follow-up';
import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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

/**
 * Daftar tab Kontrol petugas (design/06 §4, design/04 §7.1/§7.2/§10, MED-07, D-189, D-190): judul "Jadwal kontrol" + total,
 * per baris kotak ikon netral, tanggal lengkap (atau "Tanpa tanggal kontrol") + Saran kontrol (atau "—"), badge status.
 * Dengan `actions`, baris `can_update` mendapat ghost "Ubah" dan menu titik tiga ("Tandai selesai", "Batalkan jadwal
 * kontrol"). Dipakai tab Kontrol `staff/visits/show`; tab Kontrol `staff/patients/show` adalah Data Table
 * (`StaffPatientFollowUpTable`, D-265).
 */
export function StaffFollowUpList({
    emptyText,
    followUps,
    actions: rowActions,
}: Props) {
    return (
        <Card
            role="region"
            data-test="staff-follow-up-list"
            aria-labelledby="staff-follow-up-list-title"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <h2
                    id="staff-follow-up-list-title"
                    className="text-base font-semibold"
                >
                    Jadwal kontrol
                </h2>
                {followUps.length > 0 && (
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {`${followUps.length} jadwal kontrol`}
                    </p>
                )}
            </div>

            {followUps.length === 0 ? (
                <p className="text-base text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="flex flex-col">
                    {followUps.map((followUp) => {
                        const actions = followUp.can_update
                            ? rowActions
                            : undefined;
                        const dateLabel = followUpDateLabel(followUp);

                        return (
                            <li
                                key={followUp.id}
                                data-test={`staff-follow-up-${followUp.id}`}
                                className="flex items-start gap-3 border-b border-rule py-3 last:border-b-0"
                            >
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                                    <CalendarClock
                                        aria-hidden
                                        className="size-5"
                                    />
                                </div>

                                <div className="grid min-w-0 flex-1 gap-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <p className="text-base font-semibold break-words tabular-nums">
                                                {followUp.due_on === null
                                                    ? 'Tanpa tanggal kontrol'
                                                    : formatLongCalendarDate(
                                                          followUp.due_on,
                                                      )}
                                            </p>
                                            <FollowUpStatusBadge
                                                status={followUp.status}
                                                statusLabel={
                                                    followUp.status_label
                                                }
                                            />
                                        </div>
                                        <p className="text-sm break-words whitespace-pre-line text-muted-foreground">
                                            {followUp.note ?? '—'}
                                        </p>
                                    </div>

                                    {actions !== undefined && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                aria-label={`Ubah jadwal kontrol ${dateLabel}`}
                                                data-test={`follow-up-edit-${followUp.id}`}
                                                className="rounded-lg px-3"
                                                onClick={() =>
                                                    actions.onEdit(followUp)
                                                }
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
                                                        <EllipsisVertical
                                                            aria-hidden
                                                            className="size-5"
                                                        />
                                                    </Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end">
                                                    <DropdownMenuItem
                                                        className={MENU_ITEM}
                                                        onSelect={() =>
                                                            actions.onComplete(
                                                                followUp,
                                                            )
                                                        }
                                                    >
                                                        Tandai selesai
                                                    </DropdownMenuItem>
                                                    <DropdownMenuItem
                                                        className={MENU_ITEM}
                                                        onSelect={() =>
                                                            actions.onCancel(
                                                                followUp,
                                                            )
                                                        }
                                                    >
                                                        Batalkan jadwal kontrol
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </div>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </Card>
    );
}
