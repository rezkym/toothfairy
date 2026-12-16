import {
    attentionButtonLabel,
    attentionButtonText,
} from '@/components/assistant-calendar/calendar-text';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Tombol "N perlu ditangani" (PK-26, D-529, domains/08-assistant-calendar/ui.md §2.2), berpola `ToolbarPendingButton` tetapi membuka panel
 * (Button, bukan Link); pemanggil menyembunyikannya bila 0. `onOpen` menerima tombolnya sebagai pemicu fokus-kembali.
 */
export function ToolbarAttentionButton({
    count,
    onOpen,
    className,
}: {
    count: number;
    onOpen: (trigger: HTMLElement) => void;
    className?: string;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            data-toolbar-item="attention"
            data-test="calendar-attention-button"
            aria-label={attentionButtonLabel(count)}
            className={cn('h-11 shrink-0 md:h-8', className)}
            onClick={(event) => onOpen(event.currentTarget)}
        >
            <span
                aria-hidden="true"
                className="size-2 shrink-0 rounded-full bg-warning-solid"
            />
            <span className="tabular-nums">{attentionButtonText(count)}</span>
        </Button>
    );
}
