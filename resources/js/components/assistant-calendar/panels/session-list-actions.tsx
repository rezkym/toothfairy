import { Plus } from 'lucide-react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import type { CalendarSession } from '@/types/assistant-calendar';

/** Aksi bawah panel daftar sesi (domains/08-assistant-calendar/ui-panels.md §3.9): "Daftarkan pasien" atau alasan walk-in, dan "Atur urutan". */
export function SessionListActions({
    session,
    canReorder,
    onOpenWalkIn,
    onReorder,
}: {
    session: CalendarSession;
    canReorder: boolean;
    onOpenWalkIn: (session: CalendarSession, trigger: HTMLElement) => void;
    onReorder: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            {session.walk_in.available ? (
                <Button
                    type="button"
                    variant="outline"
                    onClick={(event) =>
                        onOpenWalkIn(session, event.currentTarget)
                    }
                >
                    <Plus aria-hidden />
                    {PANEL_TEXT.sessionList.register}
                </Button>
            ) : (
                session.walk_in.reason !== null && (
                    <p className="text-sm text-muted-foreground">
                        {session.walk_in.reason}
                    </p>
                )
            )}
            {canReorder && (
                <Button type="button" variant="outline" onClick={onReorder}>
                    {PANEL_TEXT.sessionList.reorder}
                </Button>
            )}
        </div>
    );
}
