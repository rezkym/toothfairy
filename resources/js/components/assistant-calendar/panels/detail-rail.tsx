import { Link } from '@inertiajs/react';
import { History, Paperclip, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

const RAIL_BUTTON = 'size-11 rounded-full bg-card';

function RailTooltip({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>{children}</TooltipTrigger>
            <TooltipContent side="right">{label}</TooltipContent>
        </Tooltip>
    );
}

/**
 * Rel ikon kiri panel detail (domains/08-assistant-calendar/ui.md §2.9, D-310 butir 5): Riwayat kunjungan → panel ketiga; Lampiran → wizard
 * langkah 3 (nonaktif bila wizard belum aktif, alasan di tooltip); Profil pasien hanya bila `patient_url` ada (D-132).
 */
export function DetailRail({
    patientUrl,
    filesDisabledReason,
    onOpenHistory,
    onOpenFiles,
}: {
    patientUrl: string | null;
    filesDisabledReason: string | null;
    onOpenHistory: (opener: HTMLElement) => void;
    onOpenFiles: (opener: HTMLElement) => void;
}) {
    const filesLabel = PANEL_TEXT.detail.railFiles;

    return (
        <div className="flex shrink-0 flex-row gap-2 border-b border-border bg-muted p-2 md:flex-col md:border-r md:border-b-0 md:px-3 md:py-4">
            <RailTooltip label={PANEL_TEXT.detail.railHistory}>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className={RAIL_BUTTON}
                    aria-label={PANEL_TEXT.detail.railHistory}
                    onClick={(event) => onOpenHistory(event.currentTarget)}
                >
                    <History aria-hidden />
                </Button>
            </RailTooltip>
            <RailTooltip
                label={
                    filesDisabledReason === null
                        ? filesLabel
                        : `${filesLabel}: ${filesDisabledReason}`
                }
            >
                {/* Tombol nonaktif tidak memicu tooltip; pembungkus tetap bisa difokus agar alasannya terbaca. */}
                <span
                    tabIndex={filesDisabledReason === null ? undefined : 0}
                    className="rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className={RAIL_BUTTON}
                        aria-label={filesLabel}
                        disabled={filesDisabledReason !== null}
                        onClick={(event) => onOpenFiles(event.currentTarget)}
                    >
                        <Paperclip aria-hidden />
                    </Button>
                </span>
            </RailTooltip>
            {patientUrl !== null && (
                <RailTooltip label={PANEL_TEXT.detail.railProfile}>
                    <Button
                        asChild
                        variant="outline"
                        size="icon"
                        className={RAIL_BUTTON}
                    >
                        <Link
                            href={patientUrl}
                            aria-label={PANEL_TEXT.detail.railProfile}
                        >
                            <UserRound aria-hidden />
                        </Link>
                    </Button>
                </RailTooltip>
            )}
        </div>
    );
}
