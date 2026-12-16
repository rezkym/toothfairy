import { useRef } from 'react';
import { NeedsAttentionAppointmentList } from '@/components/dashboard/needs-attention-appointment-list';
import { useNoShowDialog } from '@/components/dashboard/use-no-show-dialog';
import { NeedsAttentionSessionList } from '@/components/dashboard/needs-attention-session-list';
import {
    attentionTotal,
    needsAttentionText,
} from '@/components/dashboard/needs-attention-text';
import { PanelHeader } from '@/components/assistant-calendar/panels/panel-layer';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { Button } from '@/components/ui/button';
import type {
    NeedsAttention,
    NeedsAttentionSessionRow,
} from '@/types/needs-attention';

type Props = {
    /** Props kalender terbaru (ikut reload periodik, tanpa endpoint); kosong atau tidak ada = tidak ada lagi yang perlu ditangani. */
    needsAttention: NeedsAttention | undefined;
    isFirst: boolean;
    onOpenDate: (row: NeedsAttentionSessionRow) => void;
    onClose: () => void;
    /** Dialog Tandai Tidak Hadir terbuka atau tertutup: halaman menjeda muat ulang kalender selama terbuka. */
    onDialogOpenChange: (open: boolean) => void;
};

/**
 * Panel "Perlu ditangani" (domains/08-assistant-calendar/ui-panels.md, PK-26, D-529): daftar yang sama dengan kartu dashboard petugas; tombol
 * baris "Buka tanggal" membuka kalender di tanggal sesi dan dokter itu. Tidak ada baris = kalimat kosong (tombol toolbar ikut hilang).
 */
export function NeedsAttentionPanel({
    needsAttention,
    isFirst,
    onOpenDate,
    onClose,
    onDialogOpenChange,
}: Props) {
    const sessions = needsAttention?.sessions;
    const appointments = needsAttention?.appointments;
    const body = useRef<HTMLDivElement>(null);
    const noShow = useNoShowDialog({
        fallback: () => body.current,
        onOpenChange: onDialogOpenChange,
    });

    return (
        <>
            <PanelHeader
                title={PANEL_TEXT.needsAttention.title}
                isFirst={isFirst}
                onClose={onClose}
            />
            <div
                ref={body}
                tabIndex={-1}
                className="flex-1 overflow-x-hidden overflow-y-auto p-4 outline-hidden md:p-6"
            >
                {attentionTotal(needsAttention) === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {needsAttentionText.empty}
                    </p>
                ) : (
                    <div className="space-y-6">
                        {sessions !== undefined && sessions.total > 0 && (
                            <section className="space-y-3">
                                <p className="text-sm text-muted-foreground">
                                    {needsAttentionText.sessionsSubtitle}
                                </p>
                                <NeedsAttentionSessionList
                                    sessions={sessions}
                                    rowClassName="rounded-lg bg-muted p-3"
                                    action={(row) => (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="h-11 w-full shrink-0 md:h-10 md:w-auto"
                                            onClick={() => onOpenDate(row)}
                                        >
                                            {needsAttentionText.openDate}
                                        </Button>
                                    )}
                                />
                            </section>
                        )}
                        {appointments !== undefined &&
                            appointments.total > 0 && (
                                <section className="space-y-3">
                                    <p className="text-sm text-muted-foreground">
                                        {
                                            needsAttentionText.appointmentsSubtitle
                                        }
                                    </p>
                                    <NeedsAttentionAppointmentList
                                        appointments={appointments}
                                        // Dua aksi tidak muat di samping meta pada panel 540 px: ditumpuk di bawahnya, jarak 8 px di semua lebar (gap-2 menimpa xl:gap-4 daftar bersama).
                                        rowClassName="rounded-lg bg-muted p-3 xl:flex-col xl:items-stretch xl:justify-start xl:gap-2"
                                        onMarkNoShow={noShow.open}
                                    />
                                </section>
                            )}
                    </div>
                )}
                {noShow.dialog}
            </div>
        </>
    );
}
