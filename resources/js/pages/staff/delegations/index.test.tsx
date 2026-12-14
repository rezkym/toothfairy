import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import type { ReactNode } from 'react';
import type {
    AssistantDelegation,
    Delegation,
    DelegationRequest,
    DelegationRequestPrefill,
} from '@/components/delegations/delegation-options';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';
import Delegations from '@/pages/staff/delegations/index';

const { pageState, routerGet, routerPost } = vi.hoisted(() => ({
    pageState: {
        url: '/staff/delegations',
        audience: 'doctor' as 'doctor' | 'assistant',
    },
    routerGet: vi.fn(),
    routerPost: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: { delete: vi.fn(), post: routerPost, get: routerGet },
    usePage: () => ({
        url: pageState.url,
        props: {
            errors: {},
            maxDelegationValidUntil: '2026-12-31T16:00:00.000000Z',
            clinicTimezone: 'Asia/Jakarta',
            auth: {
                user:
                    pageState.audience === 'doctor'
                        ? {
                              roles: ['doctor'],
                              permissions: ['assistants.manage'],
                          }
                        : { roles: ['assistant'], permissions: [] },
            },
        },
    }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

beforeEach(() => {
    pageState.url = '/staff/delegations';
    pageState.audience = 'doctor';
    routerGet.mockReset();
    routerPost.mockReset();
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

const FIELDS = [{ value: 'complaint', label: 'Keluhan' }];

function delegation(id: number): Delegation {
    return {
        id,
        assistant_name: `Asisten ${id}`,
        branch_id: 1,
        branch_name: 'Cabang Makassar',
        branch_timezone: 'Asia/Makassar',
        allowed_fields: FIELDS,
        can_manage_visibility: false,
        valid_until: '2036-11-20T09:00:00.000000Z',
        status: 'active',
        status_label: 'Aktif',
    };
}

function request(id: number): DelegationRequest {
    return {
        id,
        doctor_id: 1,
        doctor_name: 'drg. Edrizal',
        assistant_name: `Pemohon ${id}`,
        branch_id: 1,
        branch_name: 'Cabang Makassar',
        branch_timezone: 'Asia/Makassar',
        requested_fields: FIELDS,
        requested_valid_until: '2036-11-20T09:00:00.000000Z',
        can_manage_visibility: false,
        reason: 'Membantu melengkapi catatan.',
        status: 'pending',
        status_label: 'Menunggu',
        review_note: null,
    };
}

function paginated<T>(data: T[], total: number): Paginated<T> {
    const page = singlePage(data);

    return { ...page, meta: { ...page.meta, total } };
}

type Filters = {
    delegations_q: string | null;
    requests_q: string | null;
    my_delegations_q: string | null;
    my_requests_q: string | null;
};

const NO_FILTERS: Filters = {
    delegations_q: null,
    requests_q: null,
    my_delegations_q: null,
    my_requests_q: null,
};

/** Halaman dengan total tiap daftar dan prop `attention` yang dapat diatur (pil mengikuti `attention`, bukan `meta.total`). */
function pageElement({
    delegations = 7,
    requests = 3,
    attention = { delegations: 2, requests: 3 },
    filters = NO_FILTERS,
    shown = [1],
    prefill = null,
}: {
    prefill?: DelegationRequestPrefill | null;
    delegations?: number;
    requests?: number;
    attention?: { delegations: number; requests: number };
    filters?: Filters;
    /** Id delegasi yang ada di `data` (default satu baris, id 1). */
    shown?: number[];
} = {}) {
    const isDoctor = pageState.audience === 'doctor';
    const mine: AssistantDelegation[] = [];

    return (
        <Delegations
            delegations={paginated(
                isDoctor ? shown.map(delegation) : [],
                isDoctor ? delegations : 0,
            )}
            assistants={[
                {
                    assistant_user_id: 9,
                    name: 'Sari Asisten',
                    branch_id: 1,
                    branch_name: 'Cabang Makassar',
                    branch_timezone: 'Asia/Makassar',
                },
            ]}
            fields={FIELDS}
            requests={paginated(
                isDoctor && requests > 0 ? [request(1)] : [],
                isDoctor ? requests : 0,
            )}
            myDelegations={paginated(mine, isDoctor ? 0 : delegations)}
            myRequests={paginated(
                !isDoctor && requests > 0 ? [request(2)] : [],
                isDoctor ? 0 : requests,
            )}
            filters={filters}
            attention={attention}
            doctorOptions={[
                {
                    doctor_id: 1,
                    doctor_name: 'drg. Edrizal',
                    branch_id: 1,
                    branch_name: 'Cabang Makassar',
                    branch_timezone: 'Asia/Makassar',
                },
            ]}
            prefill={prefill}
        />
    );
}

function pageWith(options: Parameters<typeof pageElement>[0] = {}) {
    return render(pageElement(options));
}

function tab(name: string): HTMLElement {
    return screen.getByRole('tab', { name });
}

/** Membuka "Baris per halaman" di panel tab aktif dan memilih opsi (pola `data-table-per-page.test.tsx`). */
function pickPerPage(option: string): void {
    const panel = screen.getByRole('tabpanel');

    fireEvent.keyDown(within(panel).getByLabelText('Baris per halaman'), {
        key: 'Enter',
    });
    fireEvent.keyDown(screen.getByRole('option', { name: option }), {
        key: 'Enter',
    });
}

// Harapan: D-333 (user 2 Des 2026) — staff/delegations berupa dua tab bergaris (Delegasi, Permintaan) di semua lebar layar
// untuk dokter dan asisten, menggantikan dua kolom dan segmen ponsel D-332; pil merah berisi angka perhatian di sudut kanan
// atas tiap tab (hilang bila 0); cari, urut, per-page, dan paginasi per tab.
describe.each([['doctor'], ['assistant']] as const)(
    'staff/delegations — dua tab dan pil perhatian (D-333), audiens %s',
    (audience) => {
        beforeEach(() => {
            pageState.audience = audience;
        });

        it('tablist bernama "Daftar delegasi" berisi tab Delegasi dan Permintaan, bawaan Delegasi terpilih; tanpa segmen radio dan tanpa judul seksi', () => {
            pageWith({ attention: { delegations: 0, requests: 0 } });

            const list = screen.getByRole('tablist', {
                name: 'Daftar delegasi',
            });

            expect(
                [...list.querySelectorAll('[role="tab"]')].map(
                    (item) => item.textContent,
                ),
            ).toEqual(['Delegasi', 'Permintaan']);
            expect(tab('Delegasi').getAttribute('aria-selected')).toBe('true');
            expect(tab('Permintaan').getAttribute('aria-selected')).toBe(
                'false',
            );
            expect(screen.queryByRole('radiogroup')).toBeNull();
            expect(screen.queryAllByRole('heading', { level: 2 })).toHaveLength(
                0,
            );
            expect(
                document.querySelector(
                    '[data-test="delegations-tab-delegasi"]',
                ),
            ).toBe(tab('Delegasi'));
            expect(
                document.querySelector(
                    '[data-test="delegations-tab-permintaan"]',
                ),
            ).toBe(tab('Permintaan'));
        });

        it('hanya panel tab aktif yang dirender, bernama oleh tabnya; tabel memakai layout bawaan (bukan container) dan tanpa tombol Detail', () => {
            pageWith();
            const panel = screen.getByRole('tabpanel', { name: /^Delegasi/ });
            const table = panel.querySelector(
                '[data-test="delegation-table"]',
            ) as HTMLElement;

            expect(
                document.querySelector(
                    '[data-test="delegation-request-table"]',
                ),
            ).toBeNull();
            expect(
                document.querySelector(
                    '[data-test="my-delegation-request-table"]',
                ),
            ).toBeNull();
            expect(table.classList.contains('md:table')).toBe(true);
            expect(table.classList.contains('@table:table')).toBe(false);
            expect(table.closest('.\\@container')).toBeNull();
            expect(
                screen.queryByRole('button', { name: /detail/i }),
            ).toBeNull();
        });

        it('pil: angka dari attention (bukan meta.total), nama tab "Delegasi, 2 segera berakhir" dan "Permintaan, 3 menunggu", pil aria-hidden', () => {
            pageWith({ delegations: 7, requests: 9 });

            expect(tab('Delegasi, 2 segera berakhir')).not.toBeNull();
            expect(tab('Permintaan, 3 menunggu')).not.toBeNull();
            for (const [id, value] of [
                ['delegasi', '2'],
                ['permintaan', '3'],
            ]) {
                const pill = document.querySelector(
                    `[data-test="delegations-tab-${id}-pill"]`,
                ) as HTMLElement;

                expect(pill.textContent).toBe(value);
                expect(pill.getAttribute('aria-hidden')).toBe('true');
            }
        });

        it('pil bergaya merah (destructive), bulat, statis di DALAM pemicu tab di kanan label (self-start ke sudut kanan atas), angka tabular tanpa "99+" (R6)', () => {
            pageWith({ attention: { delegations: 120, requests: 3 } });
            const pill = document.querySelector(
                '[data-test="delegations-tab-delegasi-pill"]',
            ) as HTMLElement;

            expect(pill.textContent).toBe('120');
            for (const token of [
                'self-start',
                'rounded-full',
                'bg-destructive',
                'text-primary-foreground',
                'text-xs',
                'tabular-nums',
            ]) {
                expect(pill.classList.contains(token), token).toBe(true);
            }
            // Dalam pemicu (area klik dan cincin fokus ikut mencakup pil); tanpa kelas posisi absolut yang tak terpakai.
            expect(pill.parentElement?.getAttribute('role')).toBe('tab');
            expect(pill.classList.contains('absolute')).toBe(false);
            expect(pill.classList.contains('left-full')).toBe(false);
            expect(pill.outerHTML).not.toMatch(/#[0-9a-fA-F]{3,8}\b|\[\d+px\]/);
        });

        it('angka 0 → pil tidak dirender dan nama tab tanpa keterangan', () => {
            pageWith({ attention: { delegations: 0, requests: 0 } });

            expect(tab('Delegasi')).not.toBeNull();
            expect(tab('Permintaan')).not.toBeNull();
            expect(document.querySelector('[data-test$="-pill"]')).toBeNull();
        });

        it('hanya satu pil bila hanya satu daftar yang perlu perhatian', () => {
            pageWith({ attention: { delegations: 0, requests: 4 } });

            expect(tab('Delegasi')).not.toBeNull();
            expect(tab('Permintaan, 4 menunggu')).not.toBeNull();
            expect(
                document.querySelectorAll('[data-test$="-pill"]'),
            ).toHaveLength(1);
        });

        it('?tab=permintaan langsung membuka Permintaan (tautan notifikasi dan menu); nilai tab tidak dikenal = Delegasi', () => {
            pageState.url = '/staff/delegations?tab=permintaan';
            const { unmount } = pageWith();

            expect(
                tab('Permintaan, 3 menunggu').getAttribute('aria-selected'),
            ).toBe('true');
            expect(
                screen.getByRole('tabpanel', { name: /^Permintaan/ }),
            ).not.toBeNull();
            unmount();

            pageState.url = '/staff/delegations?tab=lain';
            pageWith();

            expect(
                tab('Delegasi, 2 segera berakhir').getAttribute(
                    'aria-selected',
                ),
            ).toBe('true');
        });

        it('memilih Permintaan: router.get dengan tab=permintaan dan semua kunci lain terbawa (cari, urut, halaman, per-page setiap tab)', () => {
            pageState.url =
                '/staff/delegations?delegations_q=sari&requests_q=budi&delegations_sort=assistant&delegations_direction=desc&delegations_page=2&requests_per_page=20';
            pageWith();

            fireEvent.mouseDown(tab('Permintaan, 3 menunggu'));

            expect(routerGet).toHaveBeenCalledTimes(1);
            expect(routerGet).toHaveBeenCalledWith(
                '/staff/delegations',
                {
                    delegations_q: 'sari',
                    requests_q: 'budi',
                    delegations_sort: 'assistant',
                    delegations_direction: 'desc',
                    delegations_page: '2',
                    requests_per_page: '20',
                    tab: 'permintaan',
                },
                expect.objectContaining({
                    preserveState: true,
                    preserveScroll: true,
                }),
            );
            expect(routerGet.mock.calls[0][2]).not.toHaveProperty(
                'replace',
                true,
            );
        });

        it('memilih Delegasi dari Permintaan membuang kunci tab dan mempertahankan kunci lain', () => {
            pageState.url =
                '/staff/delegations?tab=permintaan&requests_q=a&requests_page=2';
            pageWith();

            fireEvent.mouseDown(tab('Delegasi, 2 segera berakhir'));

            expect(routerGet).toHaveBeenCalledWith(
                '/staff/delegations',
                { requests_q: 'a', requests_page: '2' },
                expect.objectContaining({ preserveState: true }),
            );
        });

        it('optimistis (R6): tab terpilih langsung berpindah saat dipilih, sebelum server menjawab; kunjungan selesai mengembalikan ke URL', () => {
            pageWith();

            fireEvent.mouseDown(tab('Permintaan, 3 menunggu'));

            expect(
                tab('Permintaan, 3 menunggu').getAttribute('aria-selected'),
            ).toBe('true');
            expect(
                tab('Delegasi, 2 segera berakhir').getAttribute(
                    'aria-selected',
                ),
            ).toBe('false');
            // Server menjawab (URL tetap di sini): state sementara dilepas dan kembali mengikuti URL.
            act(() => {
                routerGet.mock.calls[0][2].onFinish();
            });
            expect(
                tab('Delegasi, 2 segera berakhir').getAttribute(
                    'aria-selected',
                ),
            ).toBe('true');
        });

        it('satu klik (mouseDown lalu fokus Radix) = satu kunjungan', () => {
            pageWith();
            const target = tab('Permintaan, 3 menunggu');

            fireEvent.mouseDown(target);
            fireEvent.focus(target);

            expect(routerGet).toHaveBeenCalledTimes(1);
        });

        it('klik Permintaan lalu langsung Delegasi sebelum server menjawab: kunjungan kedua tanpa kunci tab; selesainya kunjungan pertama tidak membalik pilihan', () => {
            pageWith();

            fireEvent.mouseDown(tab('Permintaan, 3 menunggu'));
            fireEvent.mouseDown(tab('Delegasi, 2 segera berakhir'));

            expect(routerGet).toHaveBeenCalledTimes(2);
            expect(routerGet.mock.calls[1][1]).not.toHaveProperty('tab');
            act(() => {
                routerGet.mock.calls[0][2].onFinish();
            });
            expect(
                tab('Delegasi, 2 segera berakhir').getAttribute(
                    'aria-selected',
                ),
            ).toBe('true');
        });

        it('menekan tab yang sudah aktif tidak memuat ulang', () => {
            pageWith();

            fireEvent.mouseDown(tab('Delegasi, 2 segera berakhir'));

            expect(routerGet).not.toHaveBeenCalled();
        });

        it('satu kolom cari per tab, id unik: Delegasi = delegation-search, Permintaan = delegation-request-search, placeholder per tab', () => {
            pageWith();
            const delegasi = document.querySelector(
                '#delegation-search',
            ) as HTMLInputElement;

            expect(
                document.querySelectorAll('input[type="search"]'),
            ).toHaveLength(1);
            expect(delegasi.placeholder).toBe(
                audience === 'doctor'
                    ? 'Cari nama asisten atau cabang'
                    : 'Cari nama dokter atau cabang',
            );
        });

        it('kolom cari Permintaan berdiri sendiri: id delegation-request-search dan nilai dari kunci daftarnya (bukan kunci Delegasi)', () => {
            const delegationsKey =
                audience === 'doctor' ? 'delegations_q' : 'my_delegations_q';
            const requestsKey =
                audience === 'doctor' ? 'requests_q' : 'my_requests_q';
            pageState.url = `/staff/delegations?tab=permintaan&${delegationsKey}=Sari&${requestsKey}=Budi`;
            pageWith({
                filters: {
                    ...NO_FILTERS,
                    [delegationsKey]: 'Sari',
                    [requestsKey]: 'Budi',
                },
            });
            const search = document.querySelector(
                '#delegation-request-search',
            ) as HTMLInputElement;

            expect(document.querySelector('#delegation-search')).toBeNull();
            expect(search.value).toBe('Budi');
        });

        it('mengetik di Delegasi memakai kunci daftarnya, membuang halaman Delegasi saja, dan membawa cari serta halaman Permintaan', () => {
            const delegationsKey =
                audience === 'doctor' ? 'delegations_q' : 'my_delegations_q';
            const requestsKey =
                audience === 'doctor' ? 'requests_q' : 'my_requests_q';
            const delegationsPage =
                audience === 'doctor'
                    ? 'delegations_page'
                    : 'my_delegations_page';
            const requestsPage =
                audience === 'doctor' ? 'requests_page' : 'my_requests_page';
            pageState.url = `/staff/delegations?${requestsKey}=Budi&${delegationsPage}=3&${requestsPage}=2&tab=delegasi`;
            pageWith({ filters: { ...NO_FILTERS, [requestsKey]: 'Budi' } });
            const input = document.querySelector(
                '#delegation-search',
            ) as HTMLInputElement;

            fireEvent.change(input, { target: { value: 'Sari' } });
            fireEvent.submit(input.closest('form') as HTMLFormElement);

            expect(routerGet).toHaveBeenCalledTimes(1);
            const [, params] = routerGet.mock.calls[0];

            expect(params).toMatchObject({
                [delegationsKey]: 'Sari',
                [requestsKey]: 'Budi',
                tab: 'delegasi',
            });
            expect(params).not.toHaveProperty(delegationsPage);
            expect(params).toHaveProperty(requestsPage, '2');
            expect(params).not.toHaveProperty('q');
        });

        // D-331, D-333 (dipindah dari `DataTableTopBarTest`, D-402): "Baris per halaman" milik tiap tab memakai kunci daftarnya
        // sendiri dan mengembalikan daftar itu ke halaman 1; kunci daftar lain dan tab terbawa. Server menerapkan kunci itu:
        // Feature `DelegationListPaginationTest` (D-286, D-303).
        it('D-331, D-333: tab Delegasi — memilih Baris per halaman 20 mengirim kunci per-page Delegasi, membuang halaman Delegasi saja, dan membawa cari serta halaman Permintaan', () => {
            const prefix = audience === 'doctor' ? '' : 'my_';
            pageState.url = `/staff/delegations?${prefix}delegations_q=Sari&${prefix}delegations_page=2&${prefix}requests_page=3&${prefix}requests_per_page=25`;
            pageWith();

            pickPerPage('20');

            expect(routerGet).toHaveBeenCalledTimes(1);
            const [url, params, options] = routerGet.mock.calls[0];

            expect(url).toBe('/staff/delegations');
            expect(params).toEqual({
                [`${prefix}delegations_q`]: 'Sari',
                [`${prefix}delegations_per_page`]: '20',
                [`${prefix}requests_page`]: '3',
                [`${prefix}requests_per_page`]: '25',
            });
            expect(options).toMatchObject({
                preserveState: true,
                preserveScroll: true,
            });
        });

        it('D-331, D-333: tab Permintaan — memilih Baris per halaman 20 mengirim kunci per-page Permintaan, membuang halaman Permintaan saja, membawa tab=permintaan; tab Permintaan tetap terpilih dan panelnya memuat pemilih', () => {
            const prefix = audience === 'doctor' ? '' : 'my_';
            pageState.url = `/staff/delegations?tab=permintaan&${prefix}requests_page=2&${prefix}delegations_page=3`;
            pageWith();

            expect(
                tab('Permintaan, 3 menunggu').getAttribute('aria-selected'),
            ).toBe('true');
            expect(
                within(
                    screen.getByRole('tabpanel', { name: /^Permintaan/ }),
                ).getByLabelText('Baris per halaman'),
            ).not.toBeNull();

            pickPerPage('20');

            expect(routerGet).toHaveBeenCalledTimes(1);
            const [url, params] = routerGet.mock.calls[0];

            expect(url).toBe('/staff/delegations');
            expect(params).toEqual({
                tab: 'permintaan',
                [`${prefix}requests_per_page`]: '20',
                [`${prefix}delegations_page`]: '3',
            });
        });
    },
);

describe('staff/delegations — dokter tanpa permintaan (D-332 mengganti D-174 a, dipertahankan D-333)', () => {
    it('tab Permintaan tetap ada dengan keadaan kosong "Belum ada permintaan delegasi." dan tanpa pil', () => {
        pageState.url = '/staff/delegations?tab=permintaan';
        pageWith({
            delegations: 7,
            requests: 0,
            attention: { delegations: 0, requests: 0 },
        });

        expect(
            document.querySelector('[data-test="delegation-request-table"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="delegation-request-empty"]')
                ?.textContent,
        ).toBe('Belum ada permintaan delegasi.');
        expect(tab('Permintaan')).not.toBeNull();
    });

    it('dengan kata cari Permintaan tanpa hasil memakai kalimat "Tidak ada permintaan yang cocok. Periksa kata kunci."', () => {
        pageState.url = '/staff/delegations?tab=permintaan&requests_q=zzz';
        pageWith({
            delegations: 0,
            requests: 0,
            attention: { delegations: 0, requests: 0 },
            filters: { ...NO_FILTERS, requests_q: 'zzz' },
        });

        expect(
            document.querySelector('[data-test="delegation-request-empty"]')
                ?.textContent,
        ).toBe('Tidak ada permintaan yang cocok. Periksa kata kunci.');
    });

    it('kata cari Delegasi tidak mengubah kalimat kosong Permintaan (cari per tab)', () => {
        pageState.url = '/staff/delegations?tab=permintaan&delegations_q=zzz';
        pageWith({
            delegations: 0,
            requests: 0,
            attention: { delegations: 0, requests: 0 },
            filters: { ...NO_FILTERS, delegations_q: 'zzz' },
        });

        expect(
            document.querySelector('[data-test="delegation-request-empty"]')
                ?.textContent,
        ).toBe('Belum ada permintaan delegasi.');
    });
});

// Harapan: D-87 + D-333 — judul seksi dihapus (tab menjadi judul): pemicu yang hilang setelah baris berubah mengembalikan
// fokus ke pemicu tab Permintaan (setelah Setujui/Tolak) atau tab Delegasi (setelah Cabut).
describe('staff/delegations — fokus cadangan ke pemicu tab (D-87, D-333)', () => {
    it('dokter: sheet permintaan ditutup saat barisnya sudah hilang dari props → fokus ke tab Permintaan', async () => {
        pageState.url = '/staff/delegations?tab=permintaan';
        const { rerender } = pageWith();

        fireEvent.click(
            document.querySelector(
                '[data-test="view-delegation-request-1"]',
            ) as HTMLElement,
        );
        expect(await screen.findByRole('dialog')).not.toBeNull();

        rerender(
            pageElement({
                requests: 0,
                attention: { delegations: 2, requests: 0 },
            }),
        );
        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        await waitFor(() =>
            expect(document.activeElement).toBe(
                document.querySelector(
                    '[data-test="delegations-tab-permintaan"]',
                ),
            ),
        );
    });

    it('dokter: dialog Cabut ditutup saat tombol Cabut sudah hilang → fokus ke tab Delegasi', async () => {
        const { rerender } = pageWith({ shown: [1, 2] });

        fireEvent.click(
            document.querySelector(
                '[data-test="revoke-delegation-1"]',
            ) as HTMLElement,
        );
        expect(await screen.findByRole('dialog')).not.toBeNull();

        rerender(pageElement({ shown: [2] }));
        fireEvent.keyDown(document.activeElement ?? document.body, {
            key: 'Escape',
        });

        await waitFor(() =>
            expect(document.activeElement).toBe(
                document.querySelector(
                    '[data-test="delegations-tab-delegasi"]',
                ),
            ),
        );
    });
});

// D-173 (dipindah dari `AssistantDelegationsIndexTest`, D-402): `prefill` dari server (tautan Visibilitas) membuka sheet "Minta
// izin edit" sendiri dengan dokter + cabang terpilih dan izin tampilan tercentang; field, tanggal, dan alasan kosong. Penyaringan
// parameter URL ada di Feature `DelegationIndexTest` (prefill hanya dari pasangan opsi aktif).
describe('staff/delegations — prefill sheet Minta izin edit untuk asisten (D-173)', () => {
    it('prefill membuka sheet dengan dokter + cabang terpilih dan izin tampilan tercentang; tanpa prefill sheet tertutup', () => {
        pageState.audience = 'assistant';
        pageWith();

        expect(screen.queryByRole('dialog')).toBeNull();

        cleanup();
        pageWith({
            prefill: {
                doctor_id: 1,
                branch_id: 1,
                can_manage_visibility: true,
            },
        });

        expect(screen.getByRole('dialog')).not.toBeNull();
        expect(
            screen.getByText('Minta izin edit', { selector: 'h2' }),
        ).not.toBeNull();
        expect(screen.getByLabelText('Dokter dan cabang').textContent).toBe(
            'drg. Edrizal · Cabang Makassar',
        );
        expect(
            screen
                .getByLabelText('Boleh mengatur apa yang dilihat pasien')
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen.getByLabelText('Keluhan').getAttribute('aria-checked'),
        ).toBe('false');
        expect(
            (screen.getByLabelText('Berlaku sampai') as HTMLInputElement).value,
        ).toBe('');
        expect(
            (screen.getByLabelText('Alasan') as HTMLTextAreaElement).value,
        ).toBe('');
    });
});

// D-172 + design/04-components/05-overlays-feedback.md §7 (dipindah dari `StaffDelegationsIndexTest`, D-402): permintaan yang sudah diputuskan di tempat lain
// dijawab 422 oleh server saat dokter menekan Setujui. Halaman meneruskan galat itu ke sheet sebagai alert (role="alert")
// dan sheet tetap terbuka. Server dan teks galatnya dibuktikan Feature `MedicalEditDelegationRequestTest`; di sini hanya
// sambungan halaman (`onError` router -> prop `error` sheet).
describe('staff/delegations — 422 saat Setujui tampil sebagai alert di sheet yang tetap terbuka (D-172, design/04-components/05-overlays-feedback.md §7)', () => {
    it('onError router menampilkan "Permintaan delegasi ini sudah diputuskan." sebagai alert, sheet tidak menutup, dan POST ke rute approve', async () => {
        pageState.url = '/staff/delegations?tab=permintaan';
        pageWith();

        fireEvent.click(
            document.querySelector(
                '[data-test="view-delegation-request-1"]',
            ) as HTMLElement,
        );
        expect(await screen.findByRole('dialog')).not.toBeNull();
        expect(
            document.querySelector('[data-test="delegation-request-error"]'),
        ).toBeNull();

        fireEvent.click(
            document.querySelector(
                '[data-test="approve-delegation-request-button"]',
            ) as HTMLElement,
        );

        expect(routerPost).toHaveBeenCalledTimes(1);
        expect(routerPost.mock.calls[0][0]).toBe(
            '/staff/delegation-requests/1/approve',
        );

        act(() => {
            routerPost.mock.calls[0][2].onError({
                delegation_request: 'Permintaan delegasi ini sudah diputuskan.',
            });
        });

        const alert = document.querySelector(
            '[data-test="delegation-request-error"]',
        ) as HTMLElement;

        expect(alert.textContent).toBe(
            'Permintaan delegasi ini sudah diputuskan.',
        );
        expect(alert.getAttribute('role')).toBe('alert');
        expect(screen.getByRole('dialog')).not.toBeNull();
    });
});
