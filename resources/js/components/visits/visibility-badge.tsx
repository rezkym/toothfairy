import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps } from 'react';

import { Badge } from '@/components/ui/badge';

/**
 * Status visibilitas untuk pasien (domains/06-clinical-records/ui.md §2.4, D-168 butir c): "Terlihat pasien" (info, ikon Eye) / "Tersembunyi"
 * (neutral, ikon EyeOff). Dipakai kartu tab Pemeriksaan dan baris tab Visibilitas (D-183 c).
 */
export function VisibilityBadge({
    visible,
    ...props
}: { visible: boolean } & Omit<ComponentProps<typeof Badge>, 'tone'>) {
    return visible ? (
        <Badge tone="info" {...props}>
            <Eye aria-hidden />
            Terlihat pasien
        </Badge>
    ) : (
        <Badge tone="neutral" {...props}>
            <EyeOff aria-hidden />
            Tersembunyi
        </Badge>
    );
}
