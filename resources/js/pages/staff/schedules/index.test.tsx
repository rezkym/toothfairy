import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { singlePage } from '@/components/paginated';
import type {
    PracticeSchedule,
    ScheduleDoctor,
    ScheduleException,
} from '@/components/schedules/schedule-options';
import Schedules from '@/pages/staff/schedules/index';

const { pageState } = vi.hoisted(() => ({
    pageState: { url: '/staff/schedules' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn(), replace: vi.fn() },
    usePage: () => ({
        url: pageState.url,
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
    Link: ({
        href,
        children,
        preserveScroll: _preserveScroll,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        preserveScroll?: boolean;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    // `Form` Inertia diganti pembungkus sederhana: isi sheet tampil, pengiriman ke server dibuktikan Feature dan Browser.
    Form: ({
        children,
        className,
    }: {
        children: (state: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        className?: string;
    }) => (
        <form className={className}>
            {children({ processing: false, errors: {} })}
        </form>
    ),
}));

beforeEach(() => {
    pageState.url = '/staff/schedules';
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    }));
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const SESSIONS_UNCHANGED =
    'Sesi yang sudah punya pendaftar tidak diubah otomatis.';

function doctor(overrides: Partial<ScheduleDoctor> = {}): ScheduleDoctor {
    return {
        id: 1,
        display_name: 'drg. Heidi Mariska',
        branches: [{ id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jakarta' }],
        late_after_minutes: 15,
        late_tolerance_last_change: null,
        late_tolerance_applies_to_other_branches: false,
        late_tolerance_limit_minutes: 120,
        ...overrides,
    };
}

function schedule(overrides: Partial<PracticeSchedule> = {}): PracticeSchedule {
    return {
        id: 5,
        doctor_id: 1,
        branch_id: 1,
        day_of_week: 2,
        start_time: '08:00',
        end_time: '12:00',
        session_duration_minutes: 30,
        default_capacity: 6,
        is_active: true,
        ...overrides,
    };
}

function exception(
    overrides: Partial<ScheduleException> = {},
): ScheduleException {
    return {
        id: 8,
        doctor_id: 1,
        branch_id: 1,
        date: '2036-11-10',
        reason: 'Cuti',
        ...overrides,
    };
}

function pageWith({
    schedules = [] as PracticeSchedule[],
    exceptions = [] as ScheduleException[],
    doctors = [doctor()],
}: {
    schedules?: PracticeSchedule[];
    exceptions?: ScheduleException[];
    doctors?: ScheduleDoctor[];
} = {}) {
    return render(
        <Schedules
            practiceSchedules={singlePage(schedules)}
            scheduleExceptions={singlePage(exceptions)}
            filters={{ q: null }}
            doctors={doctors}
            branchQuotas={[
                { branch_id: 1, initial_capacity: 9, max_capacity: 12 },
            ]}
        />,
    );
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function field(id: string): HTMLInputElement {
    return document.getElementById(id) as HTMLInputElement;
}

/** Isian tanggal sheet (`DateField`): nilai terkirim ada di isian tersembunyi `date`, tampilannya di teks tombol ber-id `date`. */
function hiddenDate(): HTMLInputElement | null {
    return document.querySelector<HTMLInputElement>(
        'input[type="hidden"][name="date"]',
    );
}

/** Isian jam (`TimeInput`): nilai terkirim `HH:mm` ada di isian tersembunyi ber-`name`, tampilannya di isian terlihat ber-id sama. */
function hiddenTime(name: string): HTMLInputElement | null {
    return document.querySelector<HTMLInputElement>(
        `input[type="hidden"][name="${name}"]`,
    );
}

function dialog(): HTMLElement {
    return screen.getByRole('dialog');
}

// Harapan: SCHED-03, SCHED-04, domains/03-schedule-sessions/ui.md §2 (baris `staff/schedules/index`), design/03-layout-navigation-tab.md §7 (tab ber-URL), D-91 (teks), D-96 (tab
// Toleransi), D-289 (tabel). Dipindah dari `ScheduleManagementFlowTest` (D-402): isi halaman dibuktikan di sini; simpan ke
// server dan fokus nyata tetap di Browser, kontrak props di Feature.
describe('staff/schedules — tab Jadwal rutin (SCHED-03, D-91, D-96)', () => {
    it('judul dokumen, h1, tiga tab (tab rutin aktif), tombol utama, kolom tabel, dan isi baris', () => {
        pageWith({ schedules: [schedule()] });

        expect(document.title).toBe('Jadwal');
        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe(
            'Jadwal',
        );

        const tabs = within(
            screen.getByRole('navigation', { name: 'Bagian jadwal' }),
        ).getAllByRole('link');

        expect(tabs.map((tab) => tab.textContent)).toEqual([
            'Jadwal rutin',
            'Pengecualian',
            'Toleransi keterlambatan',
        ]);
        expect(byTest('tab-routine').getAttribute('aria-current')).toBe('page');
        expect(byTest('tab-exceptions').hasAttribute('aria-current')).toBe(
            false,
        );
        expect(byTest('tab-late-tolerance').getAttribute('href')).toBe(
            '/staff/schedules?tab=late-tolerance',
        );
        expect(byTest('add-schedule-button').textContent).toBe('Tambah jadwal');
        expect(
            document.querySelector('[data-test="add-exception-button"]'),
        ).toBeNull();

        const head = byTest('schedule-table').querySelector(
            'thead',
        ) as HTMLElement;

        for (const title of [
            'Hari',
            'Jam',
            'Durasi sesi',
            'Cabang',
            'Kuota default',
            'Status',
        ]) {
            expect(head.textContent).toContain(title);
        }

        expect(head.textContent).not.toContain('Dokter');

        const row = byTest('schedule-5');

        expect(row.textContent).toContain('Selasa');
        expect(row.textContent).toContain('08.00–12.00 WIB');
        expect(row.textContent).toContain('30 menit');
        expect(row.textContent).toContain('Cabang Cempaka');
        expect(byTest('schedule-5-capacity').textContent).toContain('6');
        expect(row.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Aktif',
        );
        expect(byTest('edit-schedule-5').getAttribute('aria-label')).toBe(
            'Ubah jadwal Selasa 08.00–12.00 WIB',
        );
        expect(screen.queryByText(SESSIONS_UNCHANGED)).toBeNull();
    });

    it('jadwal nonaktif berbadge Nonaktif, jam di zona cabang (WITA), dan urutan baris dari server tidak diubah', () => {
        pageWith({
            doctors: [
                doctor({
                    branches: [
                        {
                            id: 1,
                            name: 'Cabang Timur',
                            timezone: 'Asia/Makassar',
                        },
                    ],
                }),
            ],
            // Urut hari lalu jam dikerjakan SQL (Feature `ScheduleListPaginationTest`); halaman tidak mengurutkan ulang.
            schedules: [
                schedule({ id: 3, day_of_week: 1, start_time: '08:00' }),
                schedule({
                    id: 2,
                    day_of_week: 1,
                    start_time: '13:00',
                    end_time: '15:00',
                }),
                schedule({
                    id: 4,
                    day_of_week: 7,
                    start_time: '08:00',
                    end_time: '10:00',
                    is_active: false,
                }),
            ],
        });

        expect(byTest('schedule-4').textContent).toContain('Minggu');
        expect(
            byTest('schedule-4').querySelector('[data-slot="badge"]')
                ?.textContent,
        ).toBe('Nonaktif');
        expect(byTest('schedule-2').textContent).toContain('13.00–15.00 WITA');
        expect(
            [...byTest('schedule-table').querySelectorAll('tbody tr')].map(
                (row) => row.getAttribute('data-test'),
            ),
        ).toEqual(['schedule-3', 'schedule-2', 'schedule-4']);
    });

    it('tanpa praktik yang dapat diatur: tombol utama nonaktif dan keterangan tampil', () => {
        pageWith({ doctors: [] });

        expect(
            (byTest('add-schedule-button') as HTMLButtonElement).disabled,
        ).toBe(true);
        expect(byTest('no-practice-hint').textContent).toBe(
            'Belum ada praktik aktif yang dapat Anda atur.',
        );
    });

    it('sheet Tambah jadwal: label field, dokter dan cabang terpilih, kuota default = kuota awal cabang dengan batas maksimal cabang, tanpa alert dan tanpa Aktif', async () => {
        pageWith();

        fireEvent.click(byTest('add-schedule-button'));
        await screen.findByRole('dialog');

        expect(within(dialog()).getByRole('heading').textContent).toBe(
            'Tambah jadwal',
        );

        const labels: [string, string][] = [
            ['doctor_id', 'Dokter'],
            ['branch_id', 'Cabang'],
            ['day_of_week', 'Hari'],
            ['start_time', 'Jam mulai'],
            ['end_time', 'Jam selesai'],
            ['session_duration_minutes', 'Durasi sesi (menit)'],
            ['default_capacity', 'Kuota default'],
        ];

        for (const [id, text] of labels) {
            expect(
                document.querySelector(`label[for="${id}"]`)?.textContent,
            ).toBe(text);
        }

        expect(field('doctor_id').textContent).toContain('drg. Heidi Mariska');
        expect(field('branch_id').textContent).toContain('Cabang Cempaka');
        expect(field('default_capacity').value).toBe('9');
        // D-626: batas maksimal cabang di atribut max dan teks bantu.
        expect(field('default_capacity').getAttribute('max')).toBe('12');
        expect(
            document.getElementById('default_capacity-max-help')?.textContent,
        ).toBe('Maksimal 12 pasien per sesi di cabang ini.');
        expect(field('default_capacity').getAttribute('aria-describedby')).toBe(
            'default_capacity-max-help',
        );
        expect(document.getElementById('is_active')).toBeNull();
        expect(within(dialog()).queryByText(SESSIONS_UNCHANGED)).toBeNull();
        expect(byTest('save-schedule-button').textContent).toBe('Simpan');
        expect(byTest('cancel-schedule-button').textContent).toBe('Kembali');
    });

    it('sheet Ubah jadwal: nilai saat ini, alert warning, dokter dan cabang sebagai deskripsi (tanpa field), kotak Aktif tercentang', async () => {
        pageWith({ schedules: [schedule()] });

        fireEvent.click(byTest('edit-schedule-5'));
        await screen.findByRole('dialog');

        expect(within(dialog()).getByRole('heading').textContent).toBe(
            'Ubah jadwal',
        );
        expect(dialog().textContent).toContain(
            'drg. Heidi Mariska · Cabang Cempaka',
        );
        expect(document.getElementById('doctor_id')).toBeNull();
        expect(document.getElementById('branch_id')).toBeNull();
        expect(
            dialog().querySelector('[data-test="sessions-unchanged-alert"]')
                ?.textContent,
        ).toBe(SESSIONS_UNCHANGED);
        expect(field('day_of_week').textContent).toContain('Selasa');
        expect(field('start_time').value).toBe('08.00');
        expect(field('end_time').value).toBe('12.00');
        expect(hiddenTime('start_time')?.value).toBe('08:00');
        expect(hiddenTime('end_time')?.value).toBe('12:00');
        expect(field('session_duration_minutes').value).toBe('30');
        expect(field('default_capacity').value).toBe('6');
        expect(field('default_capacity').getAttribute('max')).toBe('12');
        expect(
            document.querySelector('label[for="is_active"]')?.textContent,
        ).toBe('Aktif');
        expect(field('is_active').getAttribute('aria-checked')).toBe('true');
    });
});

describe('staff/schedules — tab Pengecualian (SCHED-04, D-91, D-289)', () => {
    beforeEach(() => {
        pageState.url = '/staff/schedules?tab=exceptions';
    });

    it('tombol utama berganti ke Tambah pengecualian dan tab Pengecualian aktif', () => {
        pageWith({ exceptions: [exception()] });

        expect(byTest('tab-exceptions').getAttribute('aria-current')).toBe(
            'page',
        );
        expect(byTest('tab-routine').hasAttribute('aria-current')).toBe(false);
        expect(byTest('add-exception-button').textContent).toBe(
            'Tambah pengecualian',
        );
        expect(
            document.querySelector('[data-test="add-schedule-button"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="schedule-table"]'),
        ).toBeNull();
    });

    it('sheet Tambah pengecualian: judul, alert warning, label field (Alasan opsional), Simpan dan Kembali', async () => {
        pageWith();

        fireEvent.click(byTest('add-exception-button'));
        await screen.findByRole('dialog');

        expect(within(dialog()).getByRole('heading').textContent).toBe(
            'Tambah pengecualian',
        );
        expect(
            dialog().querySelector('[data-test="sessions-unchanged-alert"]')
                ?.textContent,
        ).toBe(SESSIONS_UNCHANGED);
        expect(
            document.querySelector('label[for="doctor_id"]')?.textContent,
        ).toBe('Dokter');
        expect(
            document.querySelector('label[for="branch_id"]')?.textContent,
        ).toBe('Cabang');
        expect(document.querySelector('label[for="date"]')?.textContent).toBe(
            'Tanggal',
        );
        expect(document.querySelector('label[for="reason"]')?.textContent).toBe(
            'Alasan (opsional)',
        );
        expect(byTest('save-exception-button').textContent).toBe('Simpan');
        expect(byTest('cancel-exception-button').textContent).toBe('Kembali');
    });

    it('sheet Ubah pengecualian: judul, dokter dan cabang sebagai deskripsi (tanpa field dokter), alert, tanggal dan alasan saat ini', async () => {
        pageWith({ exceptions: [exception()] });

        fireEvent.click(byTest('edit-exception-8'));
        await screen.findByRole('dialog');

        expect(within(dialog()).getByRole('heading').textContent).toBe(
            'Ubah pengecualian',
        );
        expect(dialog().textContent).toContain(
            'drg. Heidi Mariska · Cabang Cempaka',
        );
        expect(document.getElementById('doctor_id')).toBeNull();
        expect(
            dialog().querySelector('[data-test="sessions-unchanged-alert"]')
                ?.textContent,
        ).toBe(SESSIONS_UNCHANGED);
        expect(hiddenDate()?.value).toBe('2036-11-10');
        expect(field('date').tagName).toBe('BUTTON');
        expect(field('date').textContent).toBe('10 Nov 2036');
        expect(field('reason').value).toBe('Cuti');
    });
});

describe('staff/schedules — tab Toleransi keterlambatan (SCHED-14, D-96)', () => {
    beforeEach(() => {
        pageState.url = '/staff/schedules?tab=late-tolerance';
    });

    it('tab aktif, tanpa tombol utama dan tanpa tabel, tiap dokter berblok sendiri', () => {
        pageWith();

        expect(byTest('tab-late-tolerance').getAttribute('aria-current')).toBe(
            'page',
        );
        expect(byTest('tab-routine').hasAttribute('aria-current')).toBe(false);
        expect(
            document.querySelector('[data-test="add-schedule-button"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="add-exception-button"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="schedule-table"]'),
        ).toBeNull();
        expect(byTest('late-tolerance-1').textContent).toContain(
            'drg. Heidi Mariska',
        );
    });

    it('tanpa praktik yang dapat diatur: keterangan tampil dan tidak ada form toleransi', () => {
        pageWith({ doctors: [] });

        expect(byTest('no-practice-hint').textContent).toBe(
            'Belum ada praktik aktif yang dapat Anda atur.',
        );
        expect(
            document.querySelector('input[name="late_after_minutes"]'),
        ).toBeNull();
    });
});
