import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';

// Harapan: design/04-components/02-cards-alerts-badges.md §7 (status = teks dari server + warna), design/04-components/02-cards-alerts-badges.md §8.2 `FollowUpStatus`: scheduled → info, completed → success,
// cancelled → neutral; label domains/06-clinical-records/spec.md §6 dari `status_label`.
afterEach(() => cleanup());

describe('FollowUpStatusBadge (design/04-components/02-cards-alerts-badges.md §8.2, domains/06-clinical-records/spec.md §6)', () => {
    it.each([
        ['scheduled', 'Terjadwal', 'info'],
        ['completed', 'Selesai', 'success'],
        ['cancelled', 'Dibatalkan', 'neutral'],
    ] as const)('%s → teks "%s" dengan tone %s', (status, label, tone) => {
        render(<FollowUpStatusBadge status={status} statusLabel={label} />);

        expect(screen.getByText(label).getAttribute('data-tone')).toBe(tone);
    });
});
