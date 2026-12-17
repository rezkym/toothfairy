import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { ScheduleSheet } from '@/components/schedules/schedule-sheet';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';
import { SessionSheet } from '@/components/sessions/session-sheet';
import type { SessionDoctor } from '@/components/sessions/session-options';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Form: ({
        children,
    }: {
        children: (props: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
    }) => <form>{children({ processing: false, errors: state.errors })}</form>,
}));

vi.mock('@/hooks/use-is-phone', () => ({ useIsPhone: () => false }));

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    window.HTMLElement.prototype.scrollIntoView = () => {};
    window.HTMLElement.prototype.hasPointerCapture = () => false;
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    state.errors = {};
});

const BRANCH = { id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jakarta' };

const SCHEDULE_DOCTORS: ScheduleDoctor[] = [
    {
        id: 1,
        display_name: 'drg. Tanpa Toleransi',
        branches: [BRANCH],
        late_after_minutes: null,
        late_tolerance_last_change: null,
        late_tolerance_applies_to_other_branches: false,
        late_tolerance_limit_minutes: null,
    },
    {
        id: 2,
        display_name: 'drg. Punya Toleransi',
        branches: [BRANCH],
        late_after_minutes: 15,
        late_tolerance_last_change: null,
        late_tolerance_applies_to_other_branches: false,
        late_tolerance_limit_minutes: 120,
    },
];

const SESSION_DOCTORS: SessionDoctor[] = SCHEDULE_DOCTORS.map(
    ({ id, display_name, branches, late_after_minutes }) => ({
        id,
        display_name,
        branches,
        late_after_minutes,
    }),
);

function scheduleSheet(doctors = SCHEDULE_DOCTORS) {
    return (
        <ScheduleSheet
            schedule={null}
            doctors={doctors}
            branchQuotas={[]}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
        />
    );
}

function sessionSheet(doctors = SESSION_DOCTORS) {
    return (
        <SessionSheet
            session={null}
            doctors={doctors}
            states={[]}
            defaultDate="2036-11-10"
            branchQuotas={[]}
            open
            onOpenChange={() => {}}
            onCloseAutoFocus={() => {}}
            onSaved={() => {}}
        />
    );
}

function chooseDoctor(name: string) {
    fireEvent.keyDown(document.getElementById('doctor_id') as HTMLElement, {
        key: 'ArrowDown',
    });
    fireEvent.click(screen.getByRole('option', { name }));
}

const LABEL = 'Toleransi keterlambatan (menit)';

// Harapan: PK-24, D-648 (03 spec §Toleransi pasien terlambat, 03 ui §2): form Tambah jadwal dan Buat sesi manual menampilkan
// "Toleransi keterlambatan (menit)" hanya selama dokter terpilih belum punya toleransi; dokter yang sudah punya tidak ditanya.
describe.each([
    ['Tambah jadwal', scheduleSheet],
    ['Buat sesi manual', sessionSheet],
])('%s: isian toleransi keterlambatan (PK-24, D-648)', (_name, sheet) => {
    it('belum ada dokter terpilih: isian tidak tampil', () => {
        render(sheet());

        expect(screen.queryByLabelText(LABEL)).toBeNull();
    });

    it('dokter tanpa toleransi dipilih: isian wajib tampil; berganti ke dokter bertoleransi: isian hilang; kembali: tampil lagi', () => {
        render(sheet());

        chooseDoctor('drg. Tanpa Toleransi');
        const field = screen.getByLabelText(LABEL) as HTMLInputElement;
        expect(field.name).toBe('late_after_minutes');
        expect(field.type).toBe('number');

        chooseDoctor('drg. Punya Toleransi');
        expect(screen.queryByLabelText(LABEL)).toBeNull();

        chooseDoctor('drg. Tanpa Toleransi');
        expect(screen.getByLabelText(LABEL)).not.toBeNull();
    });

    it('dokter tunggal tanpa toleransi (terpilih otomatis): isian langsung tampil', () => {
        render(sheet([SCHEDULE_DOCTORS[0] as never]));

        expect(screen.getByLabelText(LABEL)).not.toBeNull();
    });

    it('dokter tunggal bertoleransi: isian tidak tampil', () => {
        render(sheet([SCHEDULE_DOCTORS[1] as never]));

        expect(screen.queryByLabelText(LABEL)).toBeNull();
    });

    it('galat server pada isian: tampil di bawah isian, aria-invalid dan aria-describedby galat, fokus pindah ke isian', () => {
        const doctors = [SCHEDULE_DOCTORS[0] as never];
        const { rerender } = render(sheet(doctors));

        // Galat datang sesudah kirim: isian sudah ada (dokter tunggal terpilih otomatis) lalu fokus pindah ke sana.
        state.errors = {
            late_after_minutes: 'Toleransi keterlambatan wajib diisi.',
        };
        rerender(sheet(doctors));

        const field = screen.getByLabelText(LABEL);

        expect(
            screen.getByText('Toleransi keterlambatan wajib diisi.'),
        ).not.toBeNull();
        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(field.getAttribute('aria-describedby')).toBe(
            'late_after_minutes-error',
        );
        expect(document.activeElement).toBe(field);
    });
});
