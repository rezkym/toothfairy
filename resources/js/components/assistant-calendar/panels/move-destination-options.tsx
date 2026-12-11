import { MoveChoiceRow } from '@/components/assistant-calendar/panels/move-choice-row';
import {
    currentPosition,
    isSameDay,
} from '@/components/assistant-calendar/panels/move-dialog-choice';
import type { Choice } from '@/components/assistant-calendar/panels/move-dialog-choice';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { formatSessionTime } from '@/components/sessions/session-options';
import { Button } from '@/components/ui/button';
import { formatShortDateInZone } from '@/lib/format-date';
import type { CalendarSession } from '@/types/assistant-calendar';

/**
 * Grup radio "Tujuan" dialog Pindahkan (domains/08-assistant-calendar/ui-calendar-grid.md §3.7): "Tetap di sesi ini" (urut ulang), sesi tujuan dari tampilan yang
 * terbuka (nonaktif + alasan server bila tidak tersedia), dan tautan "Pilih tanggal lain".
 */
export function MoveDestinationOptions({
    session,
    appointmentId,
    choice,
    canReorder,
    canReschedule,
    targets,
    otherDateHref,
    onChoose,
}: {
    session: CalendarSession;
    appointmentId: number;
    choice: Choice;
    canReorder: boolean;
    canReschedule: boolean;
    targets: CalendarSession[];
    otherDateHref: string | null;
    onChoose: (choice: Choice) => void;
}) {
    return (
        <div className="grid gap-2">
            <p id="move-destination" className="text-sm font-medium">
                {PANEL_TEXT.move.destination}
            </p>
            <div
                role="radiogroup"
                aria-labelledby="move-destination"
                className="grid gap-2"
            >
                {canReorder && (
                    <MoveChoiceRow
                        label={PANEL_TEXT.move.stayInSession}
                        checked={choice?.kind === 'reorder'}
                        onChange={() =>
                            onChoose({
                                kind: 'reorder',
                                position: currentPosition(
                                    session,
                                    appointmentId,
                                ),
                            })
                        }
                    />
                )}
                {targets.map((item) => {
                    const { available, reason: unavailable } = item.move_target;

                    return (
                        <MoveChoiceRow
                            key={item.id}
                            label={PANEL_TEXT.move.sessionRow(
                                formatSessionTime(item),
                                item.doctor_name,
                                item.branch_name,
                                item.remaining_capacity,
                            )}
                            detail={
                                isSameDay(item, session)
                                    ? null
                                    : formatShortDateInZone(
                                          item.starts_at,
                                          item.branch_timezone,
                                      )
                            }
                            disabled={!available}
                            reason={unavailable}
                            checked={
                                choice?.kind === 'reschedule' &&
                                choice.sessionId === item.id
                            }
                            onChange={() =>
                                onChoose({
                                    kind: 'reschedule',
                                    sessionId: item.id,
                                })
                            }
                        />
                    );
                })}
            </div>
            {otherDateHref !== null && canReschedule && (
                <Button
                    asChild
                    variant="link"
                    className="h-auto justify-start px-0"
                >
                    <a href={otherDateHref}>{PANEL_TEXT.move.otherDate}</a>
                </Button>
            )}
        </div>
    );
}
