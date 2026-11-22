import { Link } from '@inertiajs/react';
import { CalendarClock, EllipsisVertical } from 'lucide-react';

import type {
    StaffFollowUp,
    StaffPatientFollowUp,
} from '@/components/follow-ups/follow-up';
import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatLongCalendarDate, formatLongDate } from '@/lib/format-date';
import { show } from '@/routes/staff/visits';

/** Aksi baris dokter pemilik (D-188, D-190 b): "Ubah" (sheet), "Tandai selesai" dan "Batalkan jadwal kontrol" (dialog). */
export type FollowUpRowActions = {
    onEdit: (followUp: StaffFollowUp) => void;
    onComplete: (followUp: StaffFollowUp) => void;
    onCancel: (followUp: StaffFollowUp) => void;
};

type Props = {
    emptyText: string;
    /** Jumlah seluruh jadwal kontrol bila daftar berpaginasi (meta.total); bawaan = baris yang tampil. */
    total?: number;
    /** Zona tanggal kunjungan asal (patients/show: `clinicTimezone`, D-73 pola D-187 f). */
    timeZone: string;
} & (
    | {
          variant: 'visit';
          followUps: StaffFollowUp[];
          actions?: FollowUpRowActions;
      }
    | { variant: 'patient'; followUps: StaffPatientFollowUp[] }
);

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
 * `variant="visit"` + `actions`: baris `can_update` mendapat ghost "Ubah" dan menu titik tiga ("Tandai selesai",
 * "Batalkan jadwal kontrol"). `variant="patient"`: + baris kunjungan asal dan "Lihat kunjungan" ke tab Kontrol kunjungan,
 * hanya-baca (D-190 d).
 */
export function StaffFollowUpList(props: Props) {
    const { emptyText, timeZone, followUps } = props;
    const total = props.total ?? followUps.length;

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
                        {`${total} jadwal kontrol`}
                    </p>
                )}
            </div>

            {followUps.length === 0 ? (
                <p className="text-base text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="flex flex-col">
                    {followUps.map((followUp) => {
                        const actions =
                            props.variant === 'visit' && followUp.can_update
                                ? props.actions
                                : undefined;
                        const dateLabel = followUpDateLabel(followUp);
                        const visitDate =
                            'visit_started_at' in followUp
                                ? formatLongDate(
                                      followUp.visit_started_at,
                                      timeZone,
                                  )
                                : null;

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
                                        {'visit_started_at' in followUp && (
                                            <p className="text-sm break-words text-muted-foreground">
                                                {`Kunjungan ${visitDate} · ${followUp.doctor_name}`}
                                            </p>
                                        )}
                                    </div>

                                    {(actions !== undefined ||
                                        'visit_id' in followUp) && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            {actions !== undefined && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        aria-label={`Ubah jadwal kontrol ${dateLabel}`}
                                                        data-test={`follow-up-edit-${followUp.id}`}
                                                        className="rounded-lg px-3"
                                                        onClick={() =>
                                                            actions.onEdit(
                                                                followUp,
                                                            )
                                                        }
                                                    >
                                                        Ubah
                                                    </Button>
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger
                                                            asChild
                                                        >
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
                                                                className={
                                                                    MENU_ITEM
                                                                }
                                                                onSelect={() =>
                                                                    actions.onComplete(
                                                                        followUp,
                                                                    )
                                                                }
                                                            >
                                                                Tandai selesai
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                className={
                                                                    MENU_ITEM
                                                                }
                                                                onSelect={() =>
                                                                    actions.onCancel(
                                                                        followUp,
                                                                    )
                                                                }
                                                            >
                                                                Batalkan jadwal
                                                                kontrol
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                </>
                                            )}
                                            {'visit_id' in followUp && (
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    className="rounded-lg px-3"
                                                >
                                                    <Link
                                                        href={show(
                                                            followUp.visit_id,
                                                            {
                                                                query: {
                                                                    tab: 'follow-ups',
                                                                },
                                                            },
                                                        )}
                                                        aria-label={`Lihat kunjungan ${visitDate}`}
                                                        data-test={`follow-up-visit-${followUp.id}`}
                                                    >
                                                        Lihat kunjungan
                                                    </Link>
                                                </Button>
                                            )}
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
