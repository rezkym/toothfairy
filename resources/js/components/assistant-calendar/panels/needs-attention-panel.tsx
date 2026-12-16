import { NeedsAttentionSessionList } from '@/components/dashboard/needs-attention-session-list';
import { needsAttentionText } from '@/components/dashboard/needs-attention-text';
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
}: Props) {
    const sessions = needsAttention?.sessions;

    return (
        <>
            <PanelHeader
                title={PANEL_TEXT.needsAttention.title}
                isFirst={isFirst}
                onClose={onClose}
            >
                <p className="mt-1 text-sm text-muted-foreground">
                    {needsAttentionText.sessionsSubtitle}
                </p>
            </PanelHeader>
            <div className="flex-1 overflow-x-hidden overflow-y-auto p-4 md:p-6">
                {sessions === undefined || sessions.total === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {needsAttentionText.empty}
                    </p>
                ) : (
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
                )}
            </div>
        </>
    );
}
