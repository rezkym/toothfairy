import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { LateTolerancePanel } from '@/components/schedules/late-tolerance-panel';
import type { ScheduleDoctor } from '@/components/schedules/schedule-options';

const state = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({ props: { clinicTimezone: 'Asia/Jakarta' } }),
    Form: ({ children }: { children: (state: object) => ReactNode }) => (
        <form>{children({ processing: false, errors: state.errors })}</form>
    ),
}));

afterEach(() => {
    cleanup();
    state.errors = {};
});

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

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

    // design/06-accessibility.md §Nama aksesibel, field, dan perubahan dinamis: galat lalu bantuan; catatan tetap tampil saat galat.
    it('true dengan galat server: aria-describedby galat lalu catatan, catatan tetap tampil', () => {
        state.errors = { late_after_minutes: 'Toleransi minimal 1 menit.' };
        render(
            <LateTolerancePanel
                doctors={[
                    doctor({ late_tolerance_applies_to_other_branches: true }),
                ]}
            />,
        );

        expect(
            screen
                .getByLabelText('Toleransi keterlambatan (menit)')
                .getAttribute('aria-describedby'),
        ).toBe('late_after_minutes_3-error late_after_minutes_3-note');
        expect(screen.getByText(NOTE)).not.toBeNull();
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

// D-96 (dipindah dari `ScheduleManagementFlowTest`, D-402): nilai aktif di teks dan field ("Belum diatur" bila kosong); baris pengubah
// terakhir (R-03) hanya bila ada riwayat, memakai zona klinik, dan tanpa "oleh" bila nama null.
describe('LateTolerancePanel nilai aktif dan pengubah terakhir (D-96, R-03)', () => {
    it.each([
        [20, 'Toleransi saat ini: 20 menit', '20'],
        [null, 'Toleransi saat ini: Belum diatur', ''],
    ])(
        'nilai %s: teks "%s" dan field berisi "%s", label dan tombol Simpan',
        (minutes, text, value) => {
            render(
                <LateTolerancePanel
                    doctors={[doctor({ late_after_minutes: minutes })]}
                />,
            );

            expect(
                document.querySelector('[data-test="late-tolerance-3-current"]')
                    ?.textContent,
            ).toBe(text);
            expect(
                (
                    screen.getByLabelText(
                        'Toleransi keterlambatan (menit)',
                    ) as HTMLInputElement
                ).value,
            ).toBe(value);
            expect(
                document.querySelector('[data-test="save-late-tolerance-3"]')
                    ?.textContent,
            ).toBe('Simpan');
        },
    );

    it('pengubah terakhir dengan nama akun: nama dan waktu zona klinik', () => {
        render(
            <LateTolerancePanel
                doctors={[
                    doctor({
                        late_tolerance_last_change: {
                            causer_name: 'Siti Asisten',
                            changed_at: '2036-11-15T12:00:00.000000Z',
                        },
                    }),
                ]}
            />,
        );

        expect(
            document.querySelector('[data-test="late-tolerance-3-last-change"]')
                ?.textContent,
        ).toBe('Terakhir diubah oleh Siti Asisten pada 15 Nov 2036, 19.00 WIB');
    });

    it('nama pengubah null: waktu tetap tampil tanpa nama dan tanpa "oleh"', () => {
        render(
            <LateTolerancePanel
                doctors={[
                    doctor({
                        late_tolerance_last_change: {
                            causer_name: null,
                            changed_at: '2036-11-15T12:00:00.000000Z',
                        },
                    }),
                ]}
            />,
        );

        const line = document.querySelector(
            '[data-test="late-tolerance-3-last-change"]',
        );
        expect(line?.textContent).toBe(
            'Terakhir diubah pada 15 Nov 2036, 19.00 WIB',
        );
        expect(line?.textContent).not.toContain('oleh');
    });

    it('tanpa riwayat perubahan: baris pengubah terakhir tidak tampil', () => {
        render(<LateTolerancePanel doctors={[doctor()]} />);

        expect(
            document.querySelector('[data-test="late-tolerance-3-current"]')
                ?.textContent,
        ).toBe('Toleransi saat ini: 15 menit');
        expect(
            document.querySelector(
                '[data-test="late-tolerance-3-last-change"]',
            ),
        ).toBeNull();
        expect(document.body.textContent).not.toContain('Terakhir diubah');
    });
});

// Harapan: SCHED-14, D-96 butir 1 (satu blok per dokter berisi nilainya sendiri, bukan per cabang), D-94 C5 ("Belum diatur").
// Dipindah dari `ScheduleManagementFlowTest` (D-402).
describe('LateTolerancePanel satu blok per dokter (D-96)', () => {
    it('dua dokter: tiap dokter punya blok sendiri berisi nama dan nilainya, null = "Belum diatur"', () => {
        render(
            <LateTolerancePanel
                doctors={[
                    doctor({
                        id: 3,
                        display_name: 'drg. Pertama',
                        late_after_minutes: 10,
                    }),
                    doctor({
                        id: 4,
                        display_name: 'drg. Kedua',
                        late_after_minutes: null,
                    }),
                ]}
            />,
        );

        const first = byTest('late-tolerance-3');
        const second = byTest('late-tolerance-4');

        expect(first.textContent).toContain('drg. Pertama');
        expect(byTest('late-tolerance-3-current').textContent).toBe(
            'Toleransi saat ini: 10 menit',
        );
        expect(second.textContent).toContain('drg. Kedua');
        expect(byTest('late-tolerance-4-current').textContent).toBe(
            'Toleransi saat ini: Belum diatur',
        );
        expect(
            document.querySelectorAll(
                '[data-test^="late-tolerance-"][data-test$="-current"]',
            ),
        ).toHaveLength(2);
    });
});
