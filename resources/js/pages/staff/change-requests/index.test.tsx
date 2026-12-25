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
    beforeAll,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { changeRequest } from '@/test-support/change-requests/change-request-fixture';
import type {
    ChangeRequest,
    ChangeRequestFilters,
} from '@/components/change-requests/change-request-options';
import { singlePage } from '@/components/paginated';
import ChangeRequests from '@/pages/staff/change-requests/index';

const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
    router: { get, post },
    usePage: () => ({
        props: { errors: {} },
        url: '/staff/change-requests?status=pending',
    }),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

// D-402: isi halaman `staff/change-requests/index` dibuktikan di sini (dulu Browser `StaffChangeRequestsIndexTest`, ID
// sumber sama). Props, scope, dan otorisasi: Feature `ChangeRequestIndexTest`/`ReviewMedicalChangeRequestTest`; isi
// komponen per elemen: `change-request-*.test.tsx`.
beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

beforeEach(() => {
    get.mockReset();
    post.mockReset();
});

afterEach(cleanup);

function renderPage(
    rows: ChangeRequest[],
    status: ChangeRequestFilters['status'] = 'pending',
) {
    return render(
        <ChangeRequests
            changeRequests={singlePage(rows)}
            filters={{ status, q: null }}
        />,
    );
}

const byTest = (testId: string) =>
    document.querySelector(`[data-test="${testId}"]`);

const RANGE =
    '[data-test="change-request-pagination"] [data-slot="pagination-range"]';

describe('staff/change-requests isi halaman (D-176, D-177, D-288)', () => {
    it('MED-04, domains/06-clinical-records/ui.md §2.5, design/03-layout-navigation-sidebar.md §2.1, design/03-layout-navigation-tab.md §7, D-177 b/d, D-288: dokter — judul, tab Menunggu aktif, tabel baris pending', () => {
        renderPage([
            changeRequest({ id: 9 }),
            changeRequest({
                id: 10,
                created_at: '2036-11-10T02:00:00.000000Z',
            }),
        ]);

        expect(document.querySelector('title')?.textContent).toBe(
            'Permintaan perubahan',
        );
        expect(document.querySelector('h1')?.textContent).toBe(
            'Permintaan perubahan',
        );
        expect(
            document.querySelector(
                'nav[aria-label="Status permintaan perubahan"] a[aria-current="page"]',
            )?.textContent,
        ).toBe('Menunggu');
        expect(document.querySelector(RANGE)?.textContent).toBe('1–2 dari 2');
        expect(
            document.querySelectorAll(
                '[data-test="change-request-table"] tbody tr',
            ),
        ).toHaveLength(2);
        expect(byTest('change-request-9')?.textContent).toContain(
            'Siti Aminah',
        );
        expect(byTest('change-request-9')?.textContent).toContain(
            'No. RM RM-2036-00001',
        );
        expect(byTest('change-request-9-fields')?.textContent).toContain(
            'Keluhan',
        );
        expect(byTest('change-request-9-fields')?.textContent).toContain(
            'Catatan internal',
        );
        expect(byTest('change-request-9-requester')?.textContent).toContain(
            'Sari Asisten',
        );
        expect(byTest('change-request-9-created')?.textContent).toContain(
            '10 Nov 2036, 11.00 WITA',
        );
        expect(byTest('change-request-9-status')?.textContent).toContain(
            'Menunggu',
        );
    });

    it('MED-05, domains/06-clinical-records/ui.md §2.5, design/04-components/05-overlays-feedback.md §8, D-176, D-177 b: tab Selesai ber-URL menampilkan Disetujui/Ditolak/Konflik, catatan penolakan, dan teks kosong tiap tab', () => {
        renderPage(
            [
                changeRequest({
                    id: 11,
                    status: 'rejected',
                    status_label: 'Ditolak',
                    review_note: 'Data sudah benar.',
                }),
                changeRequest({
                    id: 12,
                    status: 'conflict',
                    status_label: 'Konflik',
                }),
            ],
            'completed',
        );

        expect(
            document.querySelector(
                'nav[aria-label="Status permintaan perubahan"] a[aria-current="page"]',
            )?.textContent,
        ).toBe('Selesai');
        expect(
            byTest('change-request-tab-completed')?.getAttribute('href'),
        ).toBe('/staff/change-requests?status=completed');
        expect(byTest('change-request-11-status')?.textContent).toContain(
            'Ditolak',
        );
        expect(byTest('change-request-11-review-note')?.textContent).toContain(
            'Catatan penolakan: Data sudah benar.',
        );
        expect(byTest('change-request-12-status')?.textContent).toContain(
            'Konflik',
        );

        cleanup();
        renderPage([], 'pending');

        expect(byTest('change-request-empty')?.textContent).toBe(
            'Tidak ada permintaan perubahan yang menunggu persetujuan.',
        );

        cleanup();
        renderPage([], 'completed');

        expect(byTest('change-request-empty')?.textContent).toBe(
            'Belum ada permintaan perubahan yang selesai.',
        );
    });

    it('D-175, design/04-components/05-overlays-feedback.md §7, D-177 b: 422 saat Setujui (sudah diputuskan di tempat lain) tampil sebagai alert di sheet yang tetap terbuka', () => {
        renderPage([changeRequest({ id: 9 })]);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Lihat permintaan Siti Aminah',
            }),
        );
        fireEvent.click(byTest('approve-change-request-button') as Element);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/staff/change-requests/9/approve');

        post.mock.calls[0][2].onError({
            change_request: 'Permintaan perubahan ini sudah diputuskan.',
        });

        return vi.waitFor(() => {
            const error = byTest('change-request-error');

            expect(error?.textContent).toBe(
                'Permintaan perubahan ini sudah diputuskan.',
            );
            expect(error?.getAttribute('role')).toBe('alert');
            expect(byTest('change-request-sheet')).not.toBeNull();
        });
    });

    it('design/04-components/04-data-table.md §Paginasi, D-176 b, D-177 b/f, D-286, D-294: paginator bawaan 10 — rentang "1–10 dari 21" di baris bawah, "Ke halaman berikutnya" dan "terakhir" membawa status di URL', () => {
        const rows = Array.from({ length: 10 }, (_, index) =>
            changeRequest({ id: 100 + index }),
        );

        render(
            <ChangeRequests
                changeRequests={{
                    data: rows,
                    meta: {
                        current_page: 1,
                        per_page: 10,
                        total: 21,
                        last_page: 3,
                        from: 1,
                        to: 10,
                    },
                    links: {
                        prev: null,
                        next: '/staff/change-requests?status=pending&page=2',
                    },
                }}
                filters={{ status: 'pending', q: null }}
            />,
        );

        const pagination = byTest('change-request-pagination') as HTMLElement;

        expect(document.querySelector(RANGE)?.textContent).toBe('1–10 dari 21');
        expect(
            document.querySelectorAll(
                '[data-test="change-request-table"] tbody tr',
            ),
        ).toHaveLength(10);
        expect(
            pagination
                .querySelector('button[aria-label="Ke halaman sebelumnya"]')
                ?.hasAttribute('disabled'),
        ).toBe(true);

        fireEvent.click(
            within(pagination).getByRole('button', {
                name: 'Ke halaman berikutnya',
            }),
        );

        expect(get).toHaveBeenLastCalledWith(
            '/staff/change-requests',
            { status: 'pending', page: '2' },
            expect.anything(),
        );

        fireEvent.click(
            within(pagination).getByRole('button', {
                name: 'Ke halaman terakhir',
            }),
        );

        expect(get).toHaveBeenLastCalledWith(
            '/staff/change-requests',
            { status: 'pending', page: '3' },
            expect.anything(),
        );
    });
});
