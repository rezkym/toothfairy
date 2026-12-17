import { ClockAlert } from 'lucide-react';
import type { QueueSessionDelay } from '@/components/queue/queue-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatTimeWithZone } from '@/lib/format-date';

/** Pemicu aksi merusak di halaman = tombol outline bertuliskan merah; varian destructive hanya di dialog (design/04-components/01-buttons-forms.md). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/** "Lainnya" memuat catatan petugas; alasan lain cukup labelnya (domains/05-queue/ui.md §4). */
function reasonText(delay: QueueSessionDelay): string {
    return delay.reason === 'other'
        ? `${delay.reason_label}: ${delay.note ?? ''}`
        : delay.reason_label;
}

/**
 * Baris tanda jadwal mundur aktif di bawah header antrean (domains/05-queue/ui.md §2 dan §4, D-715): badge warning dengan menit, alasan, pelaku dan jam
 * pemasangan di zona cabang, serta "Ubah" dan "Hapus" bila boleh mengelola. Kartu `border-0 bg-muted` seperti kartu angka; tanpa live region karena
 * polling tidak diumumkan (design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis).
 */
export function QueueDelayBar({
    delay,
    timeZone,
    canManage,
    onEdit,
    onRemove,
}: {
    delay: QueueSessionDelay;
    timeZone: string;
    canManage: boolean;
    /** Null bila halaman tidak punya formulir (`delayForm`): "Ubah" tidak tampil, "Hapus" tidak butuh formulir. */
    onEdit: (() => void) | null;
    onRemove: () => void;
}) {
    return (
        <Card
            data-test="queue-delay-bar"
            className="gap-3 border-0 bg-muted p-4 md:flex-row md:items-center md:justify-between md:p-4"
        >
            <div className="min-w-0 space-y-1">
                <Badge tone="warning" data-test="queue-delay-badge">
                    <ClockAlert aria-hidden="true" />
                    Jadwal mundur sekitar {delay.minutes} menit
                </Badge>
                <p
                    data-test="queue-delay-reason"
                    className="text-sm break-words"
                >
                    {reasonText(delay)}
                </p>
                <p
                    data-test="queue-delay-set-by"
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    Dipasang {delay.set_by_name},{' '}
                    {formatTimeWithZone(delay.set_at, timeZone)}
                </p>
            </div>

            {canManage && (
                <div className="flex gap-2 md:shrink-0">
                    {onEdit !== null && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-test="queue-delay-edit"
                            className="h-11 flex-1 md:h-8 md:flex-none"
                            onClick={onEdit}
                        >
                            Ubah
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        data-test="queue-delay-remove"
                        className={`h-11 flex-1 md:h-8 md:flex-none ${DANGER_OUTLINE}`}
                        onClick={onRemove}
                    >
                        Hapus
                    </Button>
                </div>
            )}
        </Card>
    );
}
