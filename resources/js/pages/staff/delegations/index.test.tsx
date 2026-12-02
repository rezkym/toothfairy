import {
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
} from '@/components/delegations/delegation-options';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';
import Delegations from '@/pages/staff/delegations/index';

const { pageState, routerGet } = vi.hoisted(() => ({
    pageState: {
        url: '/staff/delegations',
        audience: 'doctor' as 'doctor' | 'assistant',
    },
    routerGet: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: { delete: vi.fn(), post: vi.fn(), get: routerGet },
    usePage: () => ({
        url: pageState.url,
        props: {
            errors: {},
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

/** Halaman dengan total tiap daftar yang dapat diatur (jumlah di segmen mengikuti `meta.total`, bukan panjang `data`). */
function pageElement({
    delegations = 7,
    requests = 3,
    q = null,
    shown = [1],
}: {
    delegations?: number;
    requests?: number;
    q?: string | null;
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
            filters={{ q }}
            doctorOptions={[
                {
                    doctor_id: 1,
                    doctor_name: 'drg. Edrizal',
                    branch_id: 1,
                    branch_name: 'Cabang Makassar',
                    branch_timezone: 'Asia/Makassar',
                },
            ]}
            prefill={null}
        />
    );
}

function pageWith(options: Parameters<typeof pageElement>[0] = {}) {
    return render(pageElement(options));
}

function section(heading: string): HTMLElement {
    return document.querySelector(
        `[aria-labelledby="${heading}"]`,
    ) as HTMLElement;
}

// Harapan: D-332 (user 2 Des 2026) — Delegasi kiri dan Permintaan kanan mulai 768px untuk dokter dan asisten, segmen
// "Delegasi (n) | Permintaan (n)" di ponsel (`?tab=permintaan`), Permintaan dokter selalu tampil; pola D-330.
describe.each([['doctor'], ['assistant']] as const)(
    'staff/delegations — dua kolom dan segmen ponsel (D-332), audiens %s',
    (audience) => {
        beforeEach(() => {
            pageState.audience = audience;
        });

        it('segmen bernama "Tampilkan daftar" berisi dua item dengan jumlah dari meta.total masing-masing', () => {
            pageWith({ delegations: 7, requests: 3 });

            const group = screen.getByRole('radiogroup', {
                name: 'Tampilkan daftar',
            });
            const items = within(group).getAllByRole('radio');

            expect(items.map((item) => item.textContent)).toEqual([
                'Delegasi (7)',
                'Permintaan (3)',
            ]);
            expect(group.className).toContain('md:hidden');
        });

        it('bawaan Delegasi: item aktif terbaca lewat aria-checked, daftar Permintaan tersembunyi di ponsel', () => {
            pageWith();

            expect(
                screen
                    .getByRole('radio', { name: 'Delegasi (7)' })
                    .getAttribute('aria-checked'),
            ).toBe('true');
            expect(
                screen
                    .getByRole('radio', { name: 'Permintaan (3)' })
                    .getAttribute('aria-checked'),
            ).toBe('false');
            expect(section('delegations-h').classList.contains('hidden')).toBe(
                false,
            );
            expect(
                section('delegation-requests-h').classList.contains('hidden'),
            ).toBe(true);
            expect(
                section('delegation-requests-h').classList.contains('md:block'),
            ).toBe(true);
        });

        it('item aktif memakai pil --tab-active dan huruf tebal; item tinggi 44px di ponsel', () => {
            pageWith();
            const active = screen.getByRole('radio', { name: 'Delegasi (7)' });

            expect(active.className).toContain('data-[state=on]:bg-tab-active');
            expect(active.className).toContain(
                'data-[state=on]:text-primary-foreground',
            );
            expect(active.className).toContain('data-[state=on]:font-semibold');
            expect(active.className).toContain('h-11');
        });

        it('memilih Permintaan: router.get ke halaman dengan kunci tab=permintaan, semua kunci query lain terbawa', () => {
            pageState.url =
                '/staff/delegations?q=sari&delegations_sort=assistant&delegations_direction=desc&delegations_page=2&requests_per_page=20&request_doctor_id=1';
            pageWith();

            fireEvent.click(
                screen.getByRole('radio', { name: 'Permintaan (3)' }),
            );

            expect(routerGet).toHaveBeenCalledTimes(1);
            expect(routerGet).toHaveBeenCalledWith(
                '/staff/delegations',
                {
                    q: 'sari',
                    delegations_sort: 'assistant',
                    delegations_direction: 'desc',
                    delegations_page: '2',
                    requests_per_page: '20',
                    request_doctor_id: '1',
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

        it('?tab=permintaan: Permintaan terpilih, daftar Delegasi tersembunyi di ponsel dan keduanya tetap tampil mulai 768px', () => {
            pageState.url = '/staff/delegations?tab=permintaan';
            pageWith();

            expect(
                screen
                    .getByRole('radio', { name: 'Permintaan (3)' })
                    .getAttribute('aria-checked'),
            ).toBe('true');
            expect(section('delegations-h').classList.contains('hidden')).toBe(
                true,
            );
            expect(
                section('delegations-h').classList.contains('md:block'),
            ).toBe(true);
            expect(
                section('delegation-requests-h').classList.contains('hidden'),
            ).toBe(false);
        });

        it('memilih Delegasi dari Permintaan membuang kunci tab (bawaan tanpa kunci) dan mempertahankan kunci lain', () => {
            pageState.url =
                '/staff/delegations?tab=permintaan&q=a&requests_page=2';
            pageWith();

            fireEvent.click(
                screen.getByRole('radio', { name: 'Delegasi (7)' }),
            );

            expect(routerGet).toHaveBeenCalledWith(
                '/staff/delegations',
                { q: 'a', requests_page: '2' },
                expect.objectContaining({ preserveState: true }),
            );
        });

        it('nilai tab yang tidak dikenal dibaca sebagai Delegasi', () => {
            pageState.url = '/staff/delegations?tab=lain';
            pageWith();

            expect(
                screen
                    .getByRole('radio', { name: 'Delegasi (7)' })
                    .getAttribute('aria-checked'),
            ).toBe('true');
            expect(
                section('delegation-requests-h').classList.contains('hidden'),
            ).toBe(true);
        });

        it('menekan item yang sudah aktif tidak mengosongkan pilihan dan tidak memuat ulang', () => {
            pageWith();

            fireEvent.click(
                screen.getByRole('radio', { name: 'Delegasi (7)' }),
            );

            expect(routerGet).not.toHaveBeenCalled();
        });

        it('dua seksi berdampingan mulai 768px, Delegasi dulu lalu Permintaan; judul seksi max-md:sr-only dan target fokus', () => {
            pageWith();
            const left = section('delegations-h');
            const right = section('delegation-requests-h');
            const grid = left.parentElement as HTMLElement;

            expect(right.parentElement).toBe(grid);
            for (const token of [
                'grid',
                'md:grid-cols-2',
                'md:gap-x-4',
                'md:items-start',
            ]) {
                expect(grid.classList.contains(token)).toBe(true);
            }
            expect(
                left.compareDocumentPosition(right) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
            for (const id of [
                'delegations-heading',
                'delegation-requests-heading',
            ]) {
                const heading = document.querySelector(
                    `[data-test="${id}"]`,
                ) as HTMLElement;

                expect(heading.classList.contains('max-md:sr-only')).toBe(true);
                expect(heading.className).not.toContain('not-sr-only');
                expect(heading.getAttribute('tabindex')).toBe('-1');
            }
        });

        it('urutan DOM: bar cari, segmen, lalu dua seksi; bar cari satu untuk keduanya', () => {
            pageWith();
            const search = document.querySelector(
                '#delegation-search',
            ) as HTMLElement;
            const group = screen.getByRole('radiogroup', {
                name: 'Tampilkan daftar',
            });

            expect(
                document.querySelectorAll('input[type="search"]'),
            ).toHaveLength(1);
            expect(
                search.compareDocumentPosition(group) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
            expect(
                group.compareDocumentPosition(section('delegations-h')) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
        });

        it('keempat tabel memakai bentuk ringkas mengikuti lebar kolom (layout container)', () => {
            pageWith();

            const ids =
                audience === 'doctor'
                    ? ['delegation-table', 'delegation-request-table']
                    : ['delegation-table', 'my-delegation-request-table'];

            for (const id of ids) {
                const table = document.querySelector(
                    `[data-test="${id}"]`,
                ) as HTMLElement;

                expect(table.closest('.\\@container')).not.toBeNull();
                expect(table.classList.contains('@table:table')).toBe(true);
                expect(table.classList.contains('md:table')).toBe(false);
            }
        });
    },
);

describe('staff/delegations — dokter tanpa permintaan (D-332 mengganti D-174 a)', () => {
    it('kolom Permintaan tetap tampil dengan keadaan kosong "Belum ada permintaan delegasi."', () => {
        pageWith({ delegations: 7, requests: 0 });

        expect(section('delegation-requests-h')).not.toBeNull();
        expect(
            document.querySelector('[data-test="delegation-request-table"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="delegation-request-empty"]')
                ?.textContent,
        ).toBe('Belum ada permintaan delegasi.');
        expect(
            screen.getByRole('radio', { name: 'Permintaan (0)' }),
        ).not.toBeNull();
    });

    it('dengan kata kunci tanpa hasil memakai kalimat lama "Tidak ada permintaan yang cocok. Periksa kata kunci."', () => {
        pageState.url = '/staff/delegations?q=zzz';
        pageWith({ delegations: 0, requests: 0, q: 'zzz' });

        expect(
            document.querySelector('[data-test="delegation-request-empty"]')
                ?.textContent,
        ).toBe('Tidak ada permintaan yang cocok. Periksa kata kunci.');
    });
});

// Harapan: D-87 + R5 (temuan 7, D-332) — dialog Detail yang barisnya hilang dari props (mis. dicabut dari tab lain lalu
// daftar dimuat ulang) tidak boleh lenyap tanpa mengembalikan fokus: fokus pindah ke judul seksi Delegasi bila pemicunya hilang.
describe('staff/delegations — dialog Detail saat baris hilang (D-87, R5 temuan 7)', () => {
    it('dokter: baris hilang dari props saat dialog terbuka → dialog tertutup dan fokus ke judul seksi Delegasi', async () => {
        const { rerender } = pageWith({ shown: [1, 2] });

        fireEvent.click(
            document.querySelector(
                '[data-test="view-delegation-detail-1"]',
            ) as HTMLElement,
        );
        expect(
            screen.getByRole('dialog', { name: 'Asisten 1' }),
        ).not.toBeNull();

        rerender(pageElement({ shown: [2] }));

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() =>
            expect(document.activeElement).toBe(
                document.querySelector('[data-test="delegations-heading"]'),
            ),
        );
    });
});
