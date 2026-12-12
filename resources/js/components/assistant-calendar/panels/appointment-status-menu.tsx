import { ChevronDown } from 'lucide-react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { CalendarAppointmentActions } from '@/types/assistant-calendar';

/** Aksi dropdown (urutan domains/08-assistant-calendar/ui.md §4); "Selesai" tombol terpisah di kaki panel (D-312 U3 (3)). */
export type StatusActionKind =
    | 'check_in'
    | 'call'
    | 'mark_no_show'
    | 'restore'
    | 'cancel';

const MENU_ORDER: StatusActionKind[] = [
    'check_in',
    'call',
    'mark_no_show',
    'restore',
    'cancel',
];

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/**
 * Dropdown Status di kartu pasien panel detail (domains/08-assistant-calendar/ui-panels.md §3.10): pemicu = badge status (label server) + chevron, berisi
 * hanya aksi yang diizinkan server (`actions`). Tanpa aksi: badge saja.
 */
export function AppointmentStatusMenu({
    status,
    statusLabel,
    actions,
    disabled,
    onSelect,
}: {
    status: string;
    statusLabel: string;
    actions: CalendarAppointmentActions;
    disabled: boolean;
    onSelect: (kind: StatusActionKind) => void;
}) {
    const allowed = MENU_ORDER.filter((kind) => actions[kind]);
    const badge = (
        <Badge tone={appointmentStatusTone(status)}>{statusLabel}</Badge>
    );

    if (allowed.length === 0) {
        return badge;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    disabled={disabled}
                    aria-label={PANEL_TEXT.detail.statusMenu(statusLabel)}
                    className="h-11 gap-1 px-2 md:h-10"
                >
                    {badge}
                    <ChevronDown aria-hidden className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {allowed.map((kind) => (
                    <DropdownMenuItem
                        key={kind}
                        className={MENU_ITEM}
                        onSelect={() => onSelect(kind)}
                    >
                        {PANEL_TEXT.statusActions[kind]}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
