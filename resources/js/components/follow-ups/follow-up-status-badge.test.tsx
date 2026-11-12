import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';

// Harapan: design/04 §5 (status = teks dari server + warna), §5.2 `FollowUpStatus`: scheduled → info, completed → success,
// cancelled → neutral; label glossary §5.4 dari `status_label`.
afterEach(() => cleanup());

describe('FollowUpStatusBadge (design/04 §5.2, glossary §5.4)', () => {
    it.each([
        ['scheduled', 'Terjadwal', 'bg-info-soft'],
        ['completed', 'Selesai', 'bg-success-soft'],
        ['cancelled', 'Dibatalkan', 'bg-muted'],
    ] as const)('%s → teks "%s" dengan tone %s', (status, label, tone) => {
        render(<FollowUpStatusBadge status={status} statusLabel={label} />);

        expect(screen.getByText(label).className).toContain(tone);
    });
});
