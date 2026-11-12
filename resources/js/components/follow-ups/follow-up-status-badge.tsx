import type { FollowUpStatus } from '@/components/follow-ups/follow-up';
import { followUpStatusTone } from '@/components/follow-ups/follow-up';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

/** Badge `FollowUpStatus` (design/04 §5/§5.2): teks dari server (`status_label`), tone pelengkap, tidak pernah terpotong. */
export function FollowUpStatusBadge({
    status,
    statusLabel,
    className,
}: {
    status: FollowUpStatus;
    statusLabel: string;
    className?: string;
}) {
    return (
        <Badge
            tone={followUpStatusTone(status)}
            className={cn('shrink-0 whitespace-nowrap', className)}
        >
            {statusLabel}
        </Badge>
    );
}
