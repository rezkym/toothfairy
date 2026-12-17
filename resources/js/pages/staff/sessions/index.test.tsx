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
import type { Paginated } from '@/components/paginated';
import type {
    AffectedAppointment,
    Session,
    SessionDoctor,
} from '@/components/sessions/session-options';
import Sessions from '@/pages/staff/sessions/index';
import type { BranchQuota } from '@/types';

const { pageState } = vi.hoisted(() => ({
    pageState: { url: '/staff/sessions?date=2036-11-10' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: pageState.url,
        props: { errors: {}, clinicTimezone: 'Asia/Jakarta' },
    }),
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
    pageState.url = '/staff/sessions?date=2036-11-10';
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
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

const DATE = '2036-11-10';

/** Kuota cabang untuk form (D-626): Cempaka kuota awal 9, batas 12; Dahlia kuota awal 4, batas 8. */
const QUOTAS: BranchQuota[] = [
    { branch_id: 1, initial_capacity: 9, max_capacity: 12 },
    { branch_id: 2, initial_capacity: 4, max_capacity: 8 },
];

function doctor(): SessionDoctor {
    return {
        id: 1,
        display_name: 'drg. Heidi Mariska',
        branches: [{ id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jakarta' }],
    };
}

/** Sesi 08.00–08.30 WIB (01.00 UTC) di Cabang Cempaka. */
function session(overrides: Partial<Session> = {}): Session {
    return {
        id: 7,
        doctor_id: 1,
        branch_id: 1,
        starts_at: '2036-11-10T01:00:00.000000Z',
        ends_at: '2036-11-10T01:30:00.000000Z',
        branch_timezone: 'Asia/Jakarta',
        capacity: 5,
        filled_capacity: 2,
        remaining_capacity: 3,
        state: 'open',
        state_label: 'Dibuka',
        affected_appointments: [],
        ...overrides,
    };
}

function affected(
    id: number,
    name: string,
    reference: string,
    status: string,
    label: string,
): AffectedAppointment {
    return {
        id,
        reference_number: reference,
        patient_id: id,
        patient_name: name,
        contact_phone: '6281234567890',
        has_account: true,
        status,
        status_label: label,
    };
}

function pageWith({
    rows = [] as Session[],
    doctors = [doctor()],
    date = DATE,
    total,
    quotas = QUOTAS,
}: {
    rows?: Session[];
    doctors?: SessionDoctor[];
    date?: string;
    total?: number;
    quotas?: BranchQuota[];
} = {}) {
    const sessions: Paginated<Session> = singlePage(rows);

    return render(
        <Sessions
            sessions={{
                ...sessions,
                meta: { ...sessions.meta, total: total ?? rows.length },
            }}
            doctors={doctors}
            filters={{ date, doctor_id: null, branch_id: null, q: null }}
            branchQuotas={quotas}
            sessionStates={[
                { value: 'open', label: 'Dibuka' },
                { value: 'closed', label: 'Ditutup' },
                { value: 'cancelled', label: 'Dibatalkan' },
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

// Harapan: SCHED-06, SCHED-08, SCHED-09, SCHED-12; domains/03-schedule-sessions/ui.md §2 (baris `staff/sessions/index`), design/04-components/02-cards-alerts-badges.md §8.2 (badge SessionState),
// design/04-components/05-overlays-feedback.md §2 (sheet), teks dan pola D-102, D-288/D-291/D-292 (filter berlabel di pemicu, rentang di baris bawah), D-103/D-104
// (pendaftar terdampak). Dipindah dari `SessionManagementFlowTest` (D-402): isi halaman dibuktikan di sini; simpan ke server dan
// fokus nyata tetap di Browser, kontrak props dan filter server di Feature.
describe('staff/sessions — isi halaman (SCHED-08, D-102, D-288, D-291, D-292)', () => {
    it('judul dokumen, h1, filter berlabel di pemicu, tombol utama, rentang baris bawah, kolom tabel, dan isi baris', () => {
        pageWith({ rows: [session()] });

        expect(document.title).toBe('Sesi');
        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe(
            'Sesi',
        );
        // D-292: tanggal = tombol popover berisi tanggal ringkas; D-291: label di dalam pemicu ("Dokter: Semua").
        expect(field('filter-date').textContent).toContain(
            'Tanggal: 10 Nov 2036',
        );
        expect(field('filter-doctor').textContent).toContain('Dokter: Semua');
        expect(field('filter-doctor').getAttribute('aria-label')).toBe(
            'Dokter',
        );
        expect(field('filter-branch').textContent).toContain('Cabang: Semua');
        expect(field('filter-branch').getAttribute('aria-label')).toBe(
            'Cabang',
        );
        expect(byTest('add-session-button').textContent).toBe(
            'Buat sesi manual',
        );
        // D-288: teks "1 sesi" dihapus; jumlah tetap terbaca di rentang baris bawah.
        expect(
            document.querySelector(
                '[data-test="session-table-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('1–1 dari 1');

        const head = byTest('session-table').querySelector(
            'thead',
        ) as HTMLElement;

        for (const title of ['Tanggal', 'Dokter', 'Cabang']) {
            expect(
                head.querySelector(`[aria-label="Urutkan ${title}"]`)
                    ?.textContent,
            ).toContain(title);
        }

        for (const title of ['Jam', 'Terisi', 'Status']) {
            expect(head.textContent).toContain(title);
        }

        const row = byTest('session-7');

        expect(row.textContent).toContain('10 Nov 2036');
        expect(row.textContent).toContain('08.00–08.30 WIB');
        expect(row.textContent).toContain('drg. Heidi Mariska');
        expect(row.textContent).toContain('Cabang Cempaka');
        expect(byTest('session-7-filled').textContent).toContain('2/5');
        expect(row.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Dibuka',
        );
        expect(byTest('edit-session-7').getAttribute('aria-label')).toBe(
            'Ubah sesi 10 Nov 2036 08.00–08.30 WIB',
        );
    });

    it('jam sesi memakai zona cabang (WITA), label badge per state, dan urutan baris dari server tidak diubah', () => {
        pageWith({
            rows: [
                session({
                    id: 1,
                    starts_at: '2036-11-10T00:00:00.000000Z',
                    ends_at: '2036-11-10T00:30:00.000000Z',
                    branch_timezone: 'Asia/Makassar',
                }),
                session({
                    id: 2,
                    state: 'closed',
                    state_label: 'Ditutup',
                    branch_timezone: 'Asia/Makassar',
                }),
                session({
                    id: 3,
                    state: 'cancelled',
                    state_label: 'Dibatalkan',
                    branch_timezone: 'Asia/Makassar',
                }),
            ],
            doctors: [
                {
                    ...doctor(),
                    branches: [
                        {
                            id: 1,
                            name: 'Cabang Timur',
                            timezone: 'Asia/Makassar',
                        },
                    ],
                },
            ],
        });

        const badge = (id: number) =>
            byTest(`session-${id}`).querySelector(
                '[data-slot="badge"]',
            ) as HTMLElement;

        expect(byTest('session-1').textContent).toContain('08.00–08.30 WITA');
        expect(badge(2).textContent).toBe('Ditutup');
        expect(badge(3).textContent).toBe('Dibatalkan');
        // Urut tanggal/jam dikerjakan SQL (Feature `SessionListSortTest`); halaman tidak mengurutkan ulang.
        expect(
            [...byTest('session-table').querySelectorAll('tbody tr')].map(
                (tr) => tr.getAttribute('data-test'),
            ),
        ).toEqual(['session-1', 'session-2', 'session-3']);
    });

    it('tanpa sesi: kalimat kosong dalam satu baris tabel dan rentang "0 dari 0"; tanpa praktik tombol utama nonaktif dengan keterangan', () => {
        pageWith();

        expect(byTest('session-empty').textContent).toBe(
            'Belum ada sesi pada tanggal ini.',
        );
        expect(
            byTest('session-table').querySelectorAll('tbody tr'),
        ).toHaveLength(1);
        expect(
            document.querySelector(
                '[data-test="session-table-pagination"] [data-slot="pagination-range"]',
            )?.textContent,
        ).toBe('0 dari 0');
        expect(
            document.querySelector('[data-test="no-practice-hint"]'),
        ).toBeNull();

        cleanup();
        pageWith({ doctors: [] });

        expect(
            (byTest('add-session-button') as HTMLButtonElement).disabled,
        ).toBe(true);
        expect(byTest('no-practice-hint').textContent).toBe(
            'Belum ada praktik aktif yang dapat Anda atur.',
        );
    });

    it('tanggal bawaan hari ini menurut zona klinik: pemicu "Tanggal: Hari ini", pilihan cepat "Hari ini" satu-satunya aktif, hari terpilih di kalender (D-100, D-292)', () => {
        // 2036-11-09 17.00 UTC = Senin 10 November 2036 00.00 WIB: hari ini menurut zona klinik, bukan UTC.
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2036-11-09T17:00:00Z'));
        pageWith();

        expect(field('filter-date').textContent).toContain('Tanggal: Hari ini');

        fireEvent.click(field('filter-date'));

        const popover = byTest('session-filter-date-popover');
        const pressed = popover.querySelectorAll('button[aria-pressed="true"]');

        expect(pressed).toHaveLength(1);
        expect(pressed[0].textContent).toBe('Hari ini');
        expect(
            popover.querySelector(
                'td[data-day="2036-11-10"][data-selected="true"]',
            ),
        ).not.toBeNull();
    });
});

describe('staff/sessions — sheet Buat sesi manual (SCHED-06, D-102)', () => {
    it('label field, dokter dan cabang terpilih, nilai awal tanggal filter dan kuota default, tanpa field status', async () => {
        pageWith();

        fireEvent.click(byTest('add-session-button'));
        await screen.findByRole('dialog');

        expect(within(dialog()).getByRole('heading').textContent).toBe(
            'Buat sesi manual',
        );

        const labels: [string, string][] = [
            ['doctor_id', 'Dokter'],
            ['branch_id', 'Cabang'],
            ['date', 'Tanggal'],
            ['start_time', 'Jam mulai'],
            ['end_time', 'Jam selesai'],
            ['capacity', 'Kuota'],
        ];

        for (const [id, text] of labels) {
            expect(
                document.querySelector(`label[for="${id}"]`)?.textContent,
            ).toBe(text);
        }

        expect(field('doctor_id').textContent).toContain('drg. Heidi Mariska');
        expect(field('branch_id').textContent).toContain('Cabang Cempaka');
        expect(hiddenDate()?.value).toBe(DATE);
        expect(field('date').tagName).toBe('BUTTON');
        expect(field('date').textContent).toBe('10 Nov 2036');
        expect(field('capacity').value).toBe('9');
        expect(document.getElementById('state')).toBeNull();
        expect(byTest('save-session-button').textContent).toBe('Simpan');
        expect(byTest('cancel-session-button').textContent).toBe('Kembali');
    });

    it('D-626: kuota terisi kuota awal cabang, batas maksimal cabang di atribut max dan teks bantu, tanpa teks bantu pendaftar', async () => {
        pageWith();

        fireEvent.click(byTest('add-session-button'));
        await screen.findByRole('dialog');

        expect(field('capacity').value).toBe('9');
        expect(field('capacity').getAttribute('max')).toBe('12');
        expect(document.getElementById('capacity-max-help')?.textContent).toBe(
            'Maksimal 12 pasien per sesi di cabang ini.',
        );
        expect(document.getElementById('capacity-hint')).toBeNull();
        expect(field('capacity').getAttribute('aria-describedby')).toBe(
            'capacity-max-help',
        );
    });

    it('D-626: dokter dengan dua cabang: kuota kosong sampai cabang dipilih, lalu berganti mengikuti cabang terpilih', async () => {
        pageWith({
            doctors: [
                {
                    ...doctor(),
                    branches: [
                        ...doctor().branches,
                        {
                            id: 2,
                            name: 'Cabang Dahlia',
                            timezone: 'Asia/Jakarta',
                        },
                    ],
                },
            ],
        });

        fireEvent.click(byTest('add-session-button'));
        await screen.findByRole('dialog');

        expect(field('capacity').value).toBe('');
        expect(document.getElementById('capacity-max-help')).toBeNull();

        const branch = document.querySelector(
            'select[name="branch_id"]',
        ) as HTMLSelectElement;

        fireEvent.change(branch, { target: { value: '2' } });
        expect(field('capacity').value).toBe('4');
        expect(field('capacity').getAttribute('max')).toBe('8');
        expect(document.getElementById('capacity-max-help')?.textContent).toBe(
            'Maksimal 8 pasien per sesi di cabang ini.',
        );

        fireEvent.change(branch, { target: { value: '1' } });
        expect(field('capacity').value).toBe('9');
        expect(field('capacity').getAttribute('max')).toBe('12');
    });
});

describe('staff/sessions — sheet Ubah sesi dan pendaftar terdampak (SCHED-09, SCHED-12, D-102, D-103, D-104)', () => {
    it('nilai lokal, dokter dan cabang sebagai deskripsi (tanpa field), teks bantu kuota, dan Status berisi state saat ini', async () => {
        pageWith({ rows: [session()] });

        fireEvent.click(byTest('edit-session-7'));
        await screen.findByRole('dialog');

        expect(within(dialog()).getByRole('heading').textContent).toBe(
            'Ubah sesi',
        );
        expect(dialog().textContent).toContain(
            'drg. Heidi Mariska · Cabang Cempaka',
        );
        expect(document.getElementById('doctor_id')).toBeNull();
        expect(document.getElementById('branch_id')).toBeNull();
        expect(hiddenDate()?.value).toBe(DATE);
        expect(field('date').tagName).toBe('BUTTON');
        expect(field('date').textContent).toBe('10 Nov 2036');
        expect(field('start_time').value).toBe('08.00');
        expect(field('end_time').value).toBe('08.30');
        expect(hiddenTime('start_time')?.value).toBe('08:00');
        expect(hiddenTime('end_time')?.value).toBe('08:30');
        expect(field('capacity').value).toBe('5');
        expect(document.getElementById('capacity-hint')?.textContent).toContain(
            '2 pendaftar memakai kuota.',
        );
        // D-626: bantuan batas cabang menyusul bantuan pendaftar; aria-describedby galat lalu bantuan.
        expect(document.getElementById('capacity-max-help')?.textContent).toBe(
            'Maksimal 12 pasien per sesi di cabang ini.',
        );
        expect(field('capacity').getAttribute('max')).toBe('12');
        expect(field('capacity').getAttribute('aria-describedby')).toBe(
            'capacity-hint capacity-max-help',
        );
        expect(document.querySelector('label[for="state"]')?.textContent).toBe(
            'Status',
        );
        expect(field('state').textContent).toContain('Dibuka');
    });

    it('daftar terdampak baca-saja: judul, keterangan, nama + nomor referensi + badge status, urut dari server, di atas field form, tanpa tautan atau aksi', async () => {
        pageWith({
            rows: [
                session({
                    affected_appointments: [
                        affected(
                            11,
                            'Siti Aminah',
                            'BK-20361110-0001',
                            'registered',
                            'Terdaftar',
                        ),
                        affected(
                            12,
                            'Budi Santoso',
                            'BK-20361110-0002',
                            'pending_approval',
                            'Menunggu Persetujuan',
                        ),
                    ],
                }),
            ],
        });

        fireEvent.click(byTest('edit-session-7'));
        await screen.findByRole('dialog');

        const section = byTest('affected-appointments');

        expect(
            within(dialog()).getByRole('heading', { level: 3 }).textContent,
        ).toBe('Pendaftar terdampak');
        expect(section.textContent).toContain(
            'Pendaftaran berikut terdampak perubahan jam, tanggal, atau status sesi ini.',
        );

        const first = byTest('affected-appointment-11');
        const second = byTest('affected-appointment-12');

        expect(first.textContent).toContain('Siti Aminah');
        expect(first.textContent).toContain('BK-20361110-0001');
        expect(second.textContent).toContain('Budi Santoso');
        expect(second.textContent).toContain('BK-20361110-0002');

        const badge = (row: HTMLElement) =>
            row.querySelector('[data-slot="badge"]') as HTMLElement;

        expect(badge(first).textContent).toBe('Terdaftar');
        expect(badge(second).textContent).toBe('Menunggu Persetujuan');
        expect(
            [
                ...document.querySelectorAll(
                    '[data-test^="affected-appointment-"]',
                ),
            ].map((row) => row.getAttribute('data-test')),
        ).toEqual(['affected-appointment-11', 'affected-appointment-12']);
        expect(section.querySelectorAll('a, button, [tabindex]')).toHaveLength(
            0,
        );
        // Seksi berada di atas field form (D-104 butir 1).
        expect(
            section.compareDocumentPosition(field('date')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('sesi tanpa daftar terdampak dan sheet Buat sesi manual tidak memuat seksi pendaftar terdampak', async () => {
        pageWith({ rows: [session()] });

        fireEvent.click(byTest('edit-session-7'));
        await screen.findByRole('dialog');

        expect(
            document.querySelector('[data-test="affected-appointments"]'),
        ).toBeNull();

        fireEvent.keyDown(dialog(), { key: 'Escape' });
        cleanup();
        pageWith({ rows: [session()] });
        fireEvent.click(byTest('add-session-button'));
        await screen.findByRole('dialog');

        expect(
            document.querySelector('[data-test="affected-appointments"]'),
        ).toBeNull();
    });
});
