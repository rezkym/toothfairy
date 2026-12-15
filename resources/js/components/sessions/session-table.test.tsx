import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ComponentProps } from 'react';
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
    Session,
    SessionDoctor,
} from '@/components/sessions/session-options';
import { SessionTable } from '@/components/sessions/session-table';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/sessions?date=2036-11-10' },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ url: pageState.url }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

// Harapan: domains/03-schedule-sessions/ui.md §2 `staff/sessions/index` (kolom tanggal, jam, dokter, cabang, terisi/kapasitas, badge sesi,
// badge "Terdampak"), D-102 (teks kolom/kosong; "Ubah" per baris), D-265 + spec jalur E MT-T13.5-01 (kolom dapat diurutkan:
// Tanggal, Dokter, Cabang; Jam/Terisi/Status/Aksi tidak; pilih baris; kunci query bawaan; "Halaman daftar sesi"),
// design/05-ux-writing.md §15.1 (tanggal d MMM yyyy, jam HH.mm–HH.mm + singkatan zona cabang).
const DOCTORS: SessionDoctor[] = [
    {
        id: 1,
        display_name: 'drg. Satu',
        branches: [
            { id: 2, name: 'Cabang Bulan', timezone: 'Asia/Jakarta' },
            { id: 3, name: 'Cabang Cahaya', timezone: 'Asia/Makassar' },
        ],
    },
];

const SESSION: Session = {
    id: 7,
    doctor_id: 1,
    branch_id: 3,
    starts_at: '2036-11-10T00:00:00.000000Z',
    ends_at: '2036-11-10T00:30:00.000000Z',
    branch_timezone: 'Asia/Makassar',
    capacity: 5,
    filled_capacity: 3,
    remaining_capacity: 2,
    state: 'open',
    state_label: 'Buka',
    affected_appointments: [],
};

const AFFECTED: Session = {
    ...SESSION,
    id: 8,
    branch_id: 2,
    branch_timezone: 'Asia/Jakarta',
    state: 'closed',
    state_label: 'Tutup',
    affected_appointments: [
        {
            id: 1,
            reference_number: 'BK-001',
            patient_id: 1,
            patient_name: 'Sari',
            contact_phone: '6281234567890',
            has_account: true,
            status: 'registered',
            status_label: 'Terdaftar',
        },
    ],
};

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function renderTable(
    sessions: Session[] = [SESSION, AFFECTED],
    props: { onEdit?: (id: number) => void; isFiltered?: boolean } = {},
) {
    const element = (rows: Session[]) => (
        <SessionTable
            sessions={singlePage(rows)}
            doctors={DOCTORS}
            onEdit={props.onEdit ?? vi.fn()}
            isFiltered={props.isFiltered ?? false}
        />
    );
    const view = render(element(sessions));

    return {
        ...view,
        rerenderRows: (rows: Session[]) => view.rerender(element(rows)),
    };
}

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/sessions?date=2036-11-10';
});

afterEach(cleanup);

describe('SessionTable — kolom dan isi baris (domains/03-schedule-sessions/ui.md §2, D-102)', () => {
    it('judul kolom berurutan Tanggal, Jam, Dokter, Cabang, Terisi, Status, Aksi', () => {
        renderTable();

        const headers = screen
            .getAllByRole('columnheader')
            .map((header) => header.textContent ?? '');

        expect(headers).toEqual(
            [
                'Tanggal',
                'Jam',
                'Dokter',
                'Cabang',
                'Terisi',
                'Status',
                'Aksi',
            ].map((title) => expect.stringMatching(`^${title}`)),
        );
    });

    it('baris: tanggal dan jam di zona cabang, dokter, cabang, terisi/kapasitas, badge status berlabel server', () => {
        renderTable();

        const row = byTest('session-7');
        expect(row.tagName).toBe('TR');
        expect(row.textContent).toContain('10 Nov 2036');
        expect(row.textContent).toContain('08.00–08.30 WITA');
        expect(row.textContent).toContain('drg. Satu');
        expect(row.textContent).toContain('Cabang Cahaya');
        expect(byTest('session-7-filled').textContent).toContain('3/5');
        expect(byTest('session-7-filled').className).toContain('tabular-nums');
        expect(within(row).getByText('Buka').getAttribute('data-slot')).toBe(
            'badge',
        );
    });

    it('badge warning "Terdampak" hanya pada sesi dengan daftar terdampak, di sel yang sama dengan badge status', () => {
        renderTable();

        expect(
            document.querySelector('[data-test="session-7-affected"]'),
        ).toBeNull();
        // Baris tanpa daftar terdampak hanya punya satu badge (status), tidak ada badge lain di sel Status.
        expect(
            byTest('session-7').querySelectorAll('[data-slot="badge"]').length,
        ).toBe(1);
        const affected = byTest('session-8-affected');
        expect(affected.textContent).toBe('Terdampak');
        expect(affected.getAttribute('data-tone')).toBe('warning');
        expect(affected.closest('td')).toBe(
            within(byTest('session-8')).getByText('Tutup').closest('td'),
        );
    });
});

describe('SessionTable — sesi Dibatalkan yang punya pendaftaran batal (PK-28b, D-645)', () => {
    const CANCELLED: Session = {
        ...SESSION,
        id: 9,
        state: 'cancelled',
        state_label: 'Dibatalkan',
        filled_capacity: 0,
        remaining_capacity: 5,
        affected_appointments: [
            {
                id: 2,
                reference_number: 'BK-002',
                patient_id: 2,
                patient_name: 'Budi',
                contact_phone: null,
                has_account: false,
                status: 'cancelled',
                status_label: 'Dibatalkan',
            },
        ],
    };

    it('PK-28b, D-645, D-104: sesi Dibatalkan tetap bertanda "Terdampak" (warning) di sel Status, di samping badge danger "Dibatalkan", selama daftar terdampak memuat pendaftaran batal', () => {
        renderTable([SESSION, CANCELLED]);

        const row = byTest('session-9');
        const affected = byTest('session-9-affected');
        const status = within(row).getByText('Dibatalkan', {
            selector: '[data-slot="badge"]',
        });

        expect(status.getAttribute('data-tone')).toBe('danger');
        expect(affected.textContent).toBe('Terdampak');
        expect(affected.getAttribute('data-tone')).toBe('warning');
        expect(affected.closest('td')).toBe(status.closest('td'));
    });
});

describe('SessionTable — aksi Ubah (D-102)', () => {
    it('tombol "Ubah" bernama sesi tanggal jam, memanggil onEdit dengan id, tanpa membuka baris lain', () => {
        const onEdit = vi.fn();
        renderTable([SESSION, AFFECTED], { onEdit });

        const button = byTest('edit-session-7');
        expect(button.getAttribute('aria-label')).toBe(
            'Ubah sesi 10 Nov 2036 08.00–08.30 WITA',
        );
        fireEvent.click(button);

        expect(onEdit).toHaveBeenCalledTimes(1);
        expect(onEdit).toHaveBeenCalledWith(7);
    });
});

describe('SessionTable — urut kolom (D-265)', () => {
    it('hanya Tanggal, Dokter, dan Cabang yang berupa tombol urut', () => {
        renderTable();

        for (const title of ['Tanggal', 'Dokter', 'Cabang']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        for (const title of ['Jam', 'Terisi', 'Status', 'Aksi']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
    });

    it('klik judul: sort dan direction dikirim, filter tanggal dan q terbawa, page kembali ke 1', () => {
        pageState.url = '/staff/sessions?date=2036-11-10&q=Satu&page=2';
        renderTable();

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Dokter' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/sessions',
            { date: '2036-11-10', q: 'Satu', sort: 'doctor', direction: 'asc' },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('aria-sort mengikuti sort dan direction di URL', () => {
        pageState.url =
            '/staff/sessions?date=2036-11-10&sort=branch&direction=desc';
        renderTable();

        expect(
            screen
                .getByRole('columnheader', { name: /Cabang/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
        expect(
            screen
                .getByRole('columnheader', { name: /Tanggal/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });
});

describe('SessionTable — tanpa kotak pilih (D-271 (4))', () => {
    it('tanpa kotak pilih dan tanpa ringkasan pilihan (tidak ada aksi massal)', () => {
        renderTable();

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();
    });
});

describe('SessionTable — kosong dan paginasi (D-102, D-255)', () => {
    it('tanpa sesi dan tanpa kata cari: tabel tetap ada, kalimat "Belum ada sesi pada tanggal ini." di dalam sel (D-273)', () => {
        renderTable([]);

        expect(byTest('session-empty').textContent).toBe(
            'Belum ada sesi pada tanggal ini.',
        );
        expect(byTest('session-empty').closest('tbody td')).not.toBeNull();
        expect(document.querySelector('table')).not.toBeNull();
    });

    it('tanpa hasil untuk kata cari: "Tidak ada sesi yang cocok. Periksa kata kunci."', () => {
        renderTable([], { isFiltered: true });

        expect(byTest('session-empty').textContent).toBe(
            'Tidak ada sesi yang cocok. Periksa kata kunci.',
        );
    });

    it('paginasi berlabel "Halaman daftar sesi" tampil bila lebih dari satu halaman', () => {
        render(
            <SessionTable
                sessions={{
                    ...singlePage([SESSION]),
                    meta: { total: 21, last_page: 2, from: 1, to: 20 },
                    links: { prev: null, next: '/staff/sessions?page=2' },
                }}
                doctors={DOCTORS}
                onEdit={vi.fn()}
                isFiltered={false}
            />,
        );

        expect(
            screen.getByRole('navigation', { name: 'Halaman daftar sesi' }),
        ).toBeTruthy();
    });
});
