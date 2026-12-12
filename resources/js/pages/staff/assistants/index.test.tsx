import {
    cleanup,
    fireEvent,
    render,
    screen,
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
import { singlePage } from '@/components/paginated';
import Assistants from '@/pages/staff/assistants/index';

const { pageState, routerGet } = vi.hoisted(() => ({
    pageState: { url: '/staff/assistants' },
    routerGet: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: { delete: vi.fn(), post: vi.fn(), get: routerGet },
    usePage: () => ({ url: pageState.url, props: { errors: {} } }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

// MT-T10.5-02 bagian 1 (jalur M11, D-249; D-237 butir 4): tabel Undangan — aksi "Batalkan undangan" hanya untuk baris
// dengan `can_revoke: true` dari server (frontend tidak menyalin aturan status/kedaluwarsa); tabel asisten tidak berubah.
type Invite = {
    id: number;
    masked_code: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    status: 'pending' | 'accepted' | 'expired' | 'revoked';
    status_label: string;
    expires_at: string;
    can_revoke: boolean;
};

function invite(overrides: Partial<Invite>): Invite {
    return {
        id: 1,
        masked_code: '********',
        branch_id: 1,
        branch_name: 'Cabang Cempaka',
        branch_timezone: 'Asia/Jakarta',
        status: 'pending',
        status_label: 'Menunggu',
        expires_at: '2036-11-15T05:00:00.000Z',
        can_revoke: true,
        ...overrides,
    };
}

beforeEach(() => {
    pageState.url = '/staff/assistants';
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

function renderPage(invites: Invite[]) {
    return render(
        <Assistants
            assistants={singlePage([])}
            invites={singlePage(invites)}
            filters={{ q: null }}
            branches={[{ id: 1, name: 'Cabang Cempaka' }]}
            inviteSettings={{
                valid_days_default: 7,
                valid_days_min: 1,
                valid_days_max: 30,
            }}
        />,
    );
}

describe('staff/assistants — tabel Undangan (D-237 butir 4)', () => {
    it('tombol "Batalkan" hanya pada undangan can_revoke true; header kolom Aksi tersembunyi visual', () => {
        renderPage([
            invite({ id: 1 }),
            invite({
                id: 2,
                status: 'revoked',
                status_label: 'Dicabut',
                can_revoke: false,
            }),
            invite({
                id: 3,
                status: 'expired',
                status_label: 'Kedaluwarsa',
                can_revoke: false,
            }),
            invite({
                id: 4,
                status: 'accepted',
                status_label: 'Diterima',
                can_revoke: false,
            }),
        ]);

        expect(
            document.querySelector('[data-test="revoke-invite-1"]'),
        ).not.toBeNull();
        for (const id of [2, 3, 4]) {
            expect(
                document.querySelector(`[data-test="revoke-invite-${id}"]`),
            ).toBeNull();
        }
        expect(
            document.querySelectorAll(
                '[data-test="invite-table"] tbody button',
            ),
        ).toHaveLength(1);
        expect(
            within(
                document.querySelector(
                    '[data-test="invite-table"] thead',
                ) as HTMLElement,
            ).getByText('Aksi').className,
        ).toContain('sr-only');
    });

    it('nama aksesibel tombol menyebut cabang: "Batalkan undangan Cabang Cempaka"', () => {
        renderPage([invite({ id: 1 })]);

        expect(
            screen.getByRole('button', {
                name: 'Batalkan undangan Cabang Cempaka',
            }),
        ).not.toBeNull();
    });

    it('klik tombol membuka dialog "Batalkan undangan?" tanpa kode undangan', () => {
        renderPage([invite({ id: 1 })]);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Batalkan undangan Cabang Cempaka',
            }),
        );

        expect(
            screen.getByRole('heading', { name: 'Batalkan undangan?' }),
        ).not.toBeNull();
        expect(screen.getByRole('dialog').textContent).not.toContain(
            '********',
        );
    });
});

// Harapan: D-330 (keputusan user 1 Des 2026) — Asisten dan Undangan berdampingan mulai 768px; di ponsel satu daftar sekali waktu
// lewat segmen "Asisten (n) | Undangan (n)"; pilihan disimpan di URL (`?tab=undangan`, bawaan tanpa kunci).
function pageWith(total: { assistants: number; invites: number }) {
    const assistants = singlePage([]);
    const invites = singlePage([invite({ id: 1 })]);

    return render(
        <Assistants
            assistants={{
                ...assistants,
                meta: { ...assistants.meta, total: total.assistants },
            }}
            invites={{
                ...invites,
                meta: { ...invites.meta, total: total.invites },
            }}
            filters={{ q: null }}
            branches={[{ id: 1, name: 'Cabang Cempaka' }]}
            inviteSettings={{
                valid_days_default: 7,
                valid_days_min: 1,
                valid_days_max: 30,
            }}
        />,
    );
}

function section(heading: 'assistants-h' | 'invites-h'): HTMLElement {
    return document.querySelector(
        `[aria-labelledby="${heading}"]`,
    ) as HTMLElement;
}

describe('staff/assistants — dua kolom dan segmen ponsel (D-330)', () => {
    it('segmen bernama "Tampilkan daftar" berisi dua item dengan jumlah dari meta.total masing-masing', () => {
        pageWith({ assistants: 7, invites: 3 });

        const group = screen.getByRole('radiogroup', {
            name: 'Tampilkan daftar',
        });
        const items = within(group).getAllByRole('radio');

        expect(items.map((item) => item.textContent)).toEqual([
            'Asisten (7)',
            'Undangan (3)',
        ]);
        expect(group.className).toContain('md:hidden');
    });

    it('bawaan Asisten: item aktif terbaca lewat aria-checked, daftar Undangan tersembunyi di ponsel', () => {
        pageWith({ assistants: 7, invites: 3 });

        expect(
            screen
                .getByRole('radio', { name: 'Asisten (7)' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('radio', { name: 'Undangan (3)' })
                .getAttribute('aria-checked'),
        ).toBe('false');
        expect(section('assistants-h').classList.contains('hidden')).toBe(
            false,
        );
        expect(section('invites-h').classList.contains('hidden')).toBe(true);
        expect(section('invites-h').classList.contains('md:block')).toBe(true);
    });

    it('item aktif memakai pil --tab-active dan huruf tebal; item tinggi 44px di ponsel', () => {
        pageWith({ assistants: 7, invites: 3 });
        const active = screen.getByRole('radio', { name: 'Asisten (7)' });

        expect(active.className).toContain('data-[state=on]:bg-tab-active');
        expect(active.className).toContain(
            'data-[state=on]:text-primary-foreground',
        );
        expect(active.className).toContain('data-[state=on]:font-semibold');
        expect(active.className).toContain('h-11');
    });

    it('memilih Undangan: router.get ke halaman dengan kunci tab=undangan, semua kunci query lain terbawa', () => {
        pageState.url =
            '/staff/assistants?q=cempaka&assistants_sort=name&assistants_direction=desc&assistants_page=2&invites_per_page=20';
        pageWith({ assistants: 7, invites: 3 });

        fireEvent.click(screen.getByRole('radio', { name: 'Undangan (3)' }));

        expect(routerGet).toHaveBeenCalledTimes(1);
        expect(routerGet).toHaveBeenCalledWith(
            '/staff/assistants',
            {
                q: 'cempaka',
                assistants_sort: 'name',
                assistants_direction: 'desc',
                assistants_page: '2',
                invites_per_page: '20',
                tab: 'undangan',
            },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
        expect(routerGet.mock.calls[0][2]).not.toHaveProperty('replace', true);
    });

    it('?tab=undangan: Undangan terpilih, daftar Asisten tersembunyi di ponsel dan keduanya tetap tampil mulai 768px', () => {
        pageState.url = '/staff/assistants?tab=undangan';
        pageWith({ assistants: 7, invites: 3 });

        expect(
            screen
                .getByRole('radio', { name: 'Undangan (3)' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(section('assistants-h').classList.contains('hidden')).toBe(true);
        expect(section('assistants-h').classList.contains('md:block')).toBe(
            true,
        );
        expect(section('invites-h').classList.contains('hidden')).toBe(false);
    });

    it('memilih Asisten dari Undangan membuang kunci tab (bawaan tanpa kunci) dan mempertahankan kunci lain', () => {
        pageState.url = '/staff/assistants?tab=undangan&q=a&invites_page=2';
        pageWith({ assistants: 7, invites: 3 });

        fireEvent.click(screen.getByRole('radio', { name: 'Asisten (7)' }));

        expect(routerGet).toHaveBeenCalledWith(
            '/staff/assistants',
            { q: 'a', invites_page: '2' },
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('nilai tab yang tidak dikenal dibaca sebagai Asisten', () => {
        pageState.url = '/staff/assistants?tab=lain';
        pageWith({ assistants: 7, invites: 3 });

        expect(
            screen
                .getByRole('radio', { name: 'Asisten (7)' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(section('invites-h').classList.contains('hidden')).toBe(true);
    });

    it('menekan item yang sudah aktif tidak mengosongkan pilihan dan tidak memuat ulang', () => {
        pageWith({ assistants: 7, invites: 3 });

        fireEvent.click(screen.getByRole('radio', { name: 'Asisten (7)' }));

        expect(routerGet).not.toHaveBeenCalled();
        expect(
            screen
                .getByRole('radio', { name: 'Asisten (7)' })
                .getAttribute('aria-checked'),
        ).toBe('true');
    });

    it('dua seksi berdampingan mulai 768px dengan jarak antarkartu; judul seksi sr-only di ponsel dan terlihat mulai 768px', () => {
        pageWith({ assistants: 7, invites: 3 });
        const grid = section('assistants-h').parentElement as HTMLElement;

        expect(section('invites-h').parentElement).toBe(grid);
        for (const token of [
            'grid',
            'md:grid-cols-2',
            'md:gap-x-4',
            'md:items-start',
        ]) {
            expect(grid.classList.contains(token)).toBe(true);
        }
        for (const id of ['assistants-heading', 'invites-heading']) {
            const heading = document.querySelector(
                `[data-test="${id}"]`,
            ) as HTMLElement;

            // `max-md:sr-only` (bukan `sr-only md:not-sr-only`): `not-sr-only` memasang `margin: 0` yang mengalahkan `space-y-3` seksi
            // sehingga jarak judul ke isi kolom hilang mulai 768px.
            expect(heading.classList.contains('max-md:sr-only')).toBe(true);
            expect(heading.className).not.toContain('not-sr-only');
            expect(heading.getAttribute('tabindex')).toBe('-1');
        }
    });

    it('urutan DOM: bar cari, segmen, lalu dua seksi; bar cari satu untuk keduanya', () => {
        pageWith({ assistants: 7, invites: 3 });
        const search = document.querySelector(
            '#assistant-search',
        ) as HTMLElement;
        const group = screen.getByRole('radiogroup', {
            name: 'Tampilkan daftar',
        });

        expect(document.querySelectorAll('input[type="search"]')).toHaveLength(
            1,
        );
        expect(
            search.compareDocumentPosition(group) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            group.compareDocumentPosition(section('assistants-h')) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('kedua tabel memakai bentuk ringkas mengikuti lebar kolom (layout container)', () => {
        pageWith({ assistants: 7, invites: 3 });

        for (const id of ['assistant-table', 'invite-table']) {
            const table = document.querySelector(
                `[data-test="${id}"]`,
            ) as HTMLElement;

            expect(table.closest('.\\@container')).not.toBeNull();
            expect(table.classList.contains('@table:table')).toBe(true);
            expect(table.classList.contains('md:table')).toBe(false);
        }
    });
});

// D-330 + D-255 (bagian dari `StaffAssistantsLayoutTest` yang dipindah dari Browser, D-402): kunci segmen `tab` terbawa saat pindah
// halaman tabel, mencari, dan Reset; kunci halaman KEDUA daftar dibuang saat cari dan Reset (hasil cari mengubah jumlah halaman).
describe('staff/assistants — segmen Undangan bertahan pada paginasi, cari, dan Reset (D-330)', () => {
    function renderTwoPages() {
        const assistants = singlePage([]);
        const invites = singlePage([invite({ id: 1 })]);

        return render(
            <Assistants
                assistants={assistants}
                invites={{
                    ...invites,
                    meta: {
                        ...invites.meta,
                        total: 11,
                        current_page: 1,
                        last_page: 2,
                        per_page: 10,
                        from: 1,
                        to: 10,
                    },
                }}
                filters={{ q: null }}
                branches={[{ id: 1, name: 'Cabang Cempaka' }]}
                inviteSettings={{
                    valid_days_default: 7,
                    valid_days_min: 1,
                    valid_days_max: 30,
                }}
            />,
        );
    }

    it('halaman berikutnya daftar Undangan: invites_page=2 dan tab=undangan terbawa', () => {
        pageState.url = '/staff/assistants?tab=undangan';
        renderTwoPages();

        fireEvent.click(
            within(
                screen.getByRole('navigation', {
                    name: 'Halaman daftar undangan',
                }),
            ).getByRole('button', { name: 'Ke halaman berikutnya' }),
        );

        expect(routerGet).toHaveBeenCalledTimes(1);
        expect(routerGet.mock.calls[0][0]).toBe('/staff/assistants');
        expect(routerGet.mock.calls[0][1]).toEqual({
            tab: 'undangan',
            invites_page: '2',
        });
    });

    it('cari: q diisi, tab terbawa, kunci halaman kedua daftar dibuang', () => {
        pageState.url = '/staff/assistants?tab=undangan&invites_page=2';
        renderTwoPages();

        fireEvent.change(document.querySelector('#assistant-search')!, {
            target: { value: 'Asisten 01' },
        });
        fireEvent.submit(screen.getByRole('search'));

        expect(routerGet).toHaveBeenCalledTimes(1);
        expect(routerGet.mock.calls[0][1]).toEqual({
            tab: 'undangan',
            q: 'Asisten 01',
        });
    });

    it('hasil cari: segmen Undangan tetap terpilih, label memakai total hasil, dan daftar kosong memakai kalimat cari', () => {
        pageState.url = '/staff/assistants?tab=undangan&q=Asisten%2001';
        const assistants = singlePage([]);
        const invites = singlePage([]);

        render(
            <Assistants
                assistants={{
                    ...assistants,
                    meta: { ...assistants.meta, total: 1 },
                }}
                invites={{ ...invites, meta: { ...invites.meta, total: 0 } }}
                filters={{ q: 'Asisten 01' }}
                branches={[{ id: 1, name: 'Cabang Cempaka' }]}
                inviteSettings={{
                    valid_days_default: 7,
                    valid_days_min: 1,
                    valid_days_max: 30,
                }}
            />,
        );

        expect(
            screen
                .getByRole('radio', { name: 'Undangan (0)' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('radio', { name: 'Asisten (1)' })
                .getAttribute('aria-checked'),
        ).toBe('false');
        expect(
            screen.getByText(
                'Tidak ada undangan yang cocok. Periksa kata kunci.',
            ),
        ).not.toBeNull();
    });

    it('Reset: q dan kunci halaman dibuang, tab=undangan tetap', () => {
        pageState.url =
            '/staff/assistants?tab=undangan&q=Asisten%2001&invites_page=2';
        renderTwoPages();

        fireEvent.click(
            document.querySelector('[data-test="data-table-toolbar-reset"]')!,
        );

        expect(routerGet).toHaveBeenCalledTimes(1);
        expect(routerGet.mock.calls[0][1]).toEqual({ tab: 'undangan' });
    });
});

// Harapan: ACCESS-03, domains/02-access-organization/ui.md §2.4 (baris `staff/assistants/index`), teks D-84 (judul, tombol utama, judul dua seksi, alasan
// tombol nonaktif tanpa cabang praktik, design/04-components/01-buttons-forms.md §1). Dipindah dari `AssistantInviteFlowTest` (D-402): isi halaman dibuktikan di
// sini; judul kolom per tabel ada di `assistant-table.test.tsx`, kontrak props di Feature.
describe('staff/assistants — isi halaman (ACCESS-03, D-84)', () => {
    function renderContent(branches: { id: number; name: string }[]) {
        const assistants = singlePage([
            {
                id: 4,
                name: 'Sari Asisten',
                branch_id: 1,
                branch_name: 'Cabang Cempaka',
                branch_timezone: 'Asia/Jakarta',
                status: 'active' as const,
                status_label: 'Aktif',
                created_at: '2036-11-10T01:30:00.000000Z',
            },
        ]);

        return render(
            <Assistants
                assistants={assistants}
                invites={singlePage([invite({ id: 1 })])}
                filters={{ q: null }}
                branches={branches}
                inviteSettings={{
                    valid_days_default: 7,
                    valid_days_min: 1,
                    valid_days_max: 30,
                }}
            />,
        );
    }

    it('judul dokumen, h1, tombol utama, dan judul seksi Asisten dan Undangan', () => {
        renderContent([{ id: 1, name: 'Cabang Cempaka' }]);

        expect(document.title).toBe('Asisten');
        expect(screen.getByRole('heading', { level: 1 }).textContent).toBe(
            'Asisten',
        );
        expect(
            document.querySelector('[data-test="create-invite-button"]')
                ?.textContent,
        ).toBe('Buat undangan');
        expect(
            screen.getByRole('heading', { level: 2, name: 'Asisten' }),
        ).not.toBeNull();
        expect(
            screen.getByRole('heading', { level: 2, name: 'Undangan' }),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="no-branch-hint"]'),
        ).toBeNull();
    });

    it('tanpa cabang praktik aktif: tombol Buat undangan nonaktif dengan alasan terlihat', () => {
        renderContent([]);

        expect(
            (
                document.querySelector(
                    '[data-test="create-invite-button"]',
                ) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            document.querySelector('[data-test="no-branch-hint"]')?.textContent,
        ).toBe(
            'Belum ada cabang praktik aktif. Hubungi admin untuk menambahkan cabang.',
        );
    });
});
