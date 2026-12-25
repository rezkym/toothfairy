import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, it, vi } from 'vite-plus/test';

import { singlePage } from '@/components/paginated';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';
import { ScheduleTable } from '@/components/schedules/schedule-table';
import { expectEmptyTable } from '@/test-support/ui/empty-table-expectation';

// Harapan: design/04-components/03-tables-lists.md §Tabel dan bingkai gulir + D-273 (keadaan kosong tetap berbentuk tabel: judul semua kolom tetap, satu baris isi memuat
// kalimat halaman, sel menjangkau semua kolom); kolom "Dokter" hanya bila lebih dari satu dokter (domains/03-schedule-sessions/ui.md §2, D-91).
// D-285: jadwal rutin kini Data Table dengan paginator; `useDataTable` membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/staff/schedules',
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
}));

afterEach(cleanup);

function doctor(id: number): ScheduleDoctor {
    return {
        id,
        display_name: `drg. Dokter ${id}`,
        branches: [{ id: 1, name: 'Cabang Melati', timezone: 'Asia/Jakarta' }],
        late_after_minutes: null,
        late_tolerance_last_change: null,
        late_tolerance_applies_to_other_branches: false,
        late_tolerance_limit_minutes: null,
    };
}

function renderEmpty(doctors: ScheduleDoctor[]) {
    render(
        <ScheduleTable
            schedules={singlePage([])}
            doctors={doctors}
            emptyState={
                <p data-test="schedule-empty">Belum ada jadwal rutin.</p>
            }
            onEdit={vi.fn()}
        />,
    );
}

describe('ScheduleTable kosong tetap berbentuk tabel (D-273)', () => {
    it('satu dokter: tujuh kolom tanpa "Dokter", satu baris memuat kalimat kosong', () => {
        renderEmpty([doctor(1)]);

        expectEmptyTable(
            screen.getByRole('table'),
            7,
            'schedule-empty',
            'Belum ada jadwal rutin.',
        );
    });

    it('lebih dari satu dokter: delapan kolom termasuk "Dokter", sel menjangkau semuanya', () => {
        renderEmpty([doctor(1), doctor(2)]);

        expectEmptyTable(
            screen.getByRole('table'),
            8,
            'schedule-empty',
            'Belum ada jadwal rutin.',
        );
    });
});
