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

import { changeRequest } from '@/components/change-requests/change-request-fixture';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { ChangeRequestTable } from '@/components/change-requests/change-request-table';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/change-requests?status=pending' },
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

// Harapan: design/06 §4 (tabel: pasien, field, pengaju, waktu, badge; asisten melihat alasan penolakan), design/04 §5.2
// (`ChangeRequestStatus` pending warning, approved success, rejected/conflict danger), §7.1 (header, identitas paling
// tegas), kontrak item D-176, teks D-177 b/c (kolom "Pasien" + baris "No. RM", "Field" chip neutral, "Pengaju", "Waktu"
// di zona cabang, "Status"; nama = tombol "Lihat permintaan {pasien}"; "Catatan penolakan: {catatan}"), D-265 (Data Table:
// urut kolom di server pada Pasien, Pengaju, Waktu; pilih baris; paginasi di dalam tabel).
const onOpen = vi.fn();

afterEach(() => {
    cleanup();
    onOpen.mockReset();
});

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/change-requests?status=pending';
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function renderTable(
    items: ChangeRequest[],
    paginated: Paginated<ChangeRequest> = singlePage(items),
) {
    return render(
        <ChangeRequestTable
            changeRequests={paginated}
            onOpen={onOpen}
            emptyState={<p data-test="change-request-empty">Kosong.</p>}
        />,
    );
}

/** Judul kolom tanpa kolom pilih baris (D-265: checkbox "Pilih semua baris di halaman ini"). */
function columnTitles(): (string | null)[] {
    return screen
        .getAllByRole('columnheader')
        .filter(
            (header) =>
                within(header).queryByRole('checkbox', {
                    name: 'Pilih semua baris di halaman ini',
                }) === null,
        )
        .map(
            (header) =>
                header.querySelector('button')?.textContent ??
                header.textContent,
        );
}

describe('ChangeRequestTable (D-176, D-177)', () => {
    it('header kolom Pasien, Field, Pengaju, Waktu, Status', () => {
        renderTable([changeRequest()]);

        expect(columnTitles()).toEqual([
            'Pasien',
            'Field',
            'Pengaju',
            'Waktu',
            'Status',
        ]);
    });

    it('baris: pasien + No. RM, chip neutral per field (termasuk Catatan internal), pengaju, waktu zona cabang, badge warning', () => {
        renderTable([changeRequest()]);

        expect(byTest('change-request-9').textContent).toContain('Siti Aminah');
        expect(byTest('change-request-9').textContent).toContain(
            'No. RM RM-2036-00001',
        );
        const chips = [
            ...byTest('change-request-9-fields').querySelectorAll(
                '[data-slot="badge"]',
            ),
        ];
        expect(chips.map((chip) => chip.textContent)).toEqual([
            'Keluhan',
            'Catatan internal',
        ]);
        expect(chips[0].className).toContain('text-neutral-foreground');
        expect(byTest('change-request-9-requester').textContent).toBe(
            'Sari Asisten',
        );
        expect(byTest('change-request-9-created').textContent).toContain(
            '10 Nov 2036, 11.00 WITA',
        );
        const badge = byTest('change-request-9-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe('Menunggu');
        expect(badge?.className).toContain('text-warning-foreground');
    });

    it.each([
        ['approved', 'Disetujui', 'text-success-foreground'],
        ['rejected', 'Ditolak', 'text-danger-foreground'],
        ['conflict', 'Konflik', 'text-danger-foreground'],
    ] as const)('tone badge %s = design/04 §5.2', (status, label, tone) => {
        renderTable([
            changeRequest({
                status,
                status_label: label,
                can: { approve: false, reject: false },
            }),
        ]);

        const badge = byTest('change-request-9-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe(label);
        expect(badge?.className).toContain(tone);
    });

    it('baris Ditolak menampilkan "Catatan penolakan: {catatan}"; status lain tidak', () => {
        renderTable([
            changeRequest({
                status: 'rejected',
                status_label: 'Ditolak',
                review_note: 'Data sudah benar.',
                can: { approve: false, reject: false },
            }),
            changeRequest({ id: 10 }),
        ]);

        expect(byTest('change-request-9-review-note').textContent).toBe(
            'Catatan penolakan: Data sudah benar.',
        );
        expect(
            document.querySelector(
                '[data-test="change-request-10-review-note"]',
            ),
        ).toBeNull();
    });

    it('tombol nama berlabel "Lihat permintaan {pasien}" dan klik baris membuka detail', () => {
        renderTable([changeRequest()]);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Lihat permintaan Siti Aminah',
            }),
        );
        fireEvent.click(byTest('change-request-9-requester'));

        expect(onOpen).toHaveBeenNthCalledWith(1, 9);
        expect(onOpen).toHaveBeenNthCalledWith(2, 9);
        expect(onOpen).toHaveBeenCalledTimes(2);
    });
});

// D-265, jawaban orchestrator jalur D: urut di server pada Pasien (`patient`), Pengaju (`requester`), Waktu (`created`);
// Field dan Status tidak dapat diurutkan; parameter `status` dan `q` terbawa saat urut.
describe('ChangeRequestTable sebagai Data Table (D-265)', () => {
    it('hanya kolom Pasien, Pengaju, dan Waktu yang dapat diurutkan', () => {
        renderTable([changeRequest()]);

        const labels = screen
            .getAllByRole('button', { name: /^Urutkan / })
            .map((button) => button.getAttribute('aria-label'));

        expect(labels).toEqual([
            'Urutkan Pasien',
            'Urutkan Pengaju',
            'Urutkan Waktu',
        ]);
    });

    it.each([
        ['Urutkan Pasien', 'patient'],
        ['Urutkan Pengaju', 'requester'],
        ['Urutkan Waktu', 'created'],
    ])(
        'klik "%s" mengurutkan menaik di server dan membawa status',
        (name, column) => {
            pageState.url = '/staff/change-requests?status=completed&q=Siti';
            renderTable([changeRequest()]);

            fireEvent.click(screen.getByRole('button', { name }));

            expect(get).toHaveBeenCalledWith(
                '/staff/change-requests',
                {
                    status: 'completed',
                    q: 'Siti',
                    sort: column,
                    direction: 'asc',
                },
                expect.anything(),
            );
        },
    );

    it('aria-sort pada th mengikuti URL', () => {
        pageState.url =
            '/staff/change-requests?status=pending&sort=created&direction=desc';
        renderTable([changeRequest()]);

        expect(
            screen
                .getByRole('columnheader', { name: /Waktu/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
        expect(
            screen
                .getByRole('columnheader', { name: /Pasien/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });

    it('klik kotak pilih baris tidak membuka detail; ringkasan "n dari m baris dipilih"', () => {
        renderTable([
            changeRequest(),
            changeRequest({ id: 10, patient_name: 'Budi Santoso' }),
        ]);

        fireEvent.click(
            screen.getByRole('checkbox', { name: 'Pilih Siti Aminah' }),
        );

        expect(onOpen).not.toHaveBeenCalled();
        expect(byTest('change-request-table-selection').textContent).toBe(
            '1 dari 2 baris dipilih',
        );
    });

    it('paginasi "Halaman daftar permintaan perubahan" dengan data-test change-request-pagination', () => {
        renderTable([changeRequest()], {
            data: [changeRequest()],
            meta: { total: 21, last_page: 2, from: 1, to: 20 },
            links: {
                prev: null,
                next: '/staff/change-requests?status=pending&page=2',
            },
        });

        const nav = byTest('change-request-pagination');

        expect(nav.getAttribute('aria-label')).toBe(
            'Halaman daftar permintaan perubahan',
        );
        expect(
            within(nav)
                .getByRole('link', { name: 'Berikutnya' })
                .getAttribute('href'),
        ).toBe('/staff/change-requests?status=pending&page=2');
    });

    it('tanpa permintaan: slot keadaan kosong menggantikan tabel', () => {
        renderTable([]);

        expect(screen.queryByRole('table')).toBeNull();
        expect(byTest('change-request-empty').textContent).toBe('Kosong.');
    });
});
