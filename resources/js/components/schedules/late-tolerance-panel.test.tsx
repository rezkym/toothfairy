import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { LateTolerancePanel } from '@/components/schedules/late-tolerance-panel';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: {} })}</form>
    ),
}));

afterEach(cleanup);

function doctor(overrides: Partial<ScheduleDoctor> = {}): ScheduleDoctor {
    return {
        id: 3,
        display_name: 'drg. Alpha',
        branches: [{ id: 1, name: 'Cabang Alpha', timezone: 'Asia/Jakarta' }],
        late_after_minutes: 15,
        late_tolerance_last_change: null,
        late_tolerance_applies_to_other_branches: false,
        ...overrides,
    };
}

const NOTE =
    'Toleransi keterlambatan berlaku di semua cabang tempat dokter ini praktik.';

// Harapan: D-244 P5/P6 + MT-T10.3-01 (`late_tolerance_applies_to_other_branches`): peringatan tampil di dekat kontrol toleransi
// hanya bila dokter juga praktik di cabang lain; teks tanpa nama atau ID cabang lain; terhubung ke input lewat aria-describedby.
describe('LateTolerancePanel peringatan lintas cabang (P5)', () => {
    it('true: peringatan tampil dengan teks persis, tanpa menyebut nama cabang, dan dihubungkan ke input', () => {
        render(
            <LateTolerancePanel
                doctors={[
                    doctor({ late_tolerance_applies_to_other_branches: true }),
                ]}
            />,
        );

        const note = screen.getByText(NOTE);
        expect(note.getAttribute('id')).toBe('late_after_minutes_3-note');
        expect(note.textContent).not.toContain('Cabang');
        expect(
            screen
                .getByLabelText('Toleransi keterlambatan (menit)')
                .getAttribute('aria-describedby'),
        ).toContain('late_after_minutes_3-note');
    });

    it('false: tidak ada peringatan dan input tidak merujuk catatan', () => {
        render(<LateTolerancePanel doctors={[doctor()]} />);

        expect(screen.queryByText(NOTE)).toBeNull();
        expect(
            screen
                .getByLabelText('Toleransi keterlambatan (menit)')
                .getAttribute('aria-describedby'),
        ).toBeNull();
    });
});
