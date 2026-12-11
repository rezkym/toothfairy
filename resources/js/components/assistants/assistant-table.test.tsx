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

import type {
    Assistant,
    Invite,
} from '@/components/assistants/assistant-options';
import { AssistantTable } from '@/components/assistants/assistant-table';
import { InviteTable } from '@/components/assistants/invite-table';
import { singlePage } from '@/components/paginated';

const { get, pageState } = vi.hoisted(() => ({
    get: vi.fn(),
    pageState: { url: '/staff/assistants' },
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

// Harapan: domains/02-access-organization/ui.md §2.4 baris `staff/assistants/index` (kolom, badge AssignmentStatus/InviteStatus, "Cabut"/"Batalkan"
// per aturan), D-84, D-86, D-87, D-249 (can_revoke dari server), D-265 + spec jalur E MT-T13.5-02 (dua tabel dengan dua
// kumpulan kunci query `assistants_*` dan `invites_*`; asisten: Nama, Cabang, Sejak dapat diurutkan; undangan: Cabang,
// Kedaluwarsa; pilih baris; satu `q` bersama), jawaban orchestrator (label baris: nama asisten, `undangan {cabang}`).
const ASSISTANT: Assistant = {
    id: 4,
    name: 'Sari Asisten',
    branch_id: 2,
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Jakarta',
    status: 'active',
    status_label: 'Aktif',
    created_at: '2036-11-10T01:30:00.000000Z',
};

const REVOKED: Assistant = {
    ...ASSISTANT,
    id: 5,
    name: 'Budi Lama',
    status: 'revoked',
    status_label: 'Dicabut',
    created_at: null,
};

const INVITE: Invite = {
    id: 9,
    masked_code: '********',
    branch_id: 2,
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Makassar',
    status: 'pending',
    status_label: 'Menunggu',
    expires_at: '2036-11-15T05:00:00.000000Z',
    can_revoke: true,
};

const CLOSED: Invite = {
    ...INVITE,
    id: 10,
    status: 'revoked',
    status_label: 'Dicabut',
    can_revoke: false,
};

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function headerTitles(table: string): string[] {
    return [...byTest(table).querySelectorAll('thead th')].flatMap((header) =>
        header.textContent === '' ? [] : [header.textContent ?? ''],
    );
}

function renderAssistants(
    rows: Assistant[] = [ASSISTANT, REVOKED],
    props: { onRevoke?: (id: number) => void; isFiltered?: boolean } = {},
) {
    const element = (data: Assistant[]) => (
        <AssistantTable
            assistants={singlePage(data)}
            onRevoke={props.onRevoke ?? vi.fn()}
            isFiltered={props.isFiltered ?? false}
        />
    );
    const view = render(element(rows));

    return {
        ...view,
        rerenderRows: (data: Assistant[]) => view.rerender(element(data)),
    };
}

function renderInvites(
    rows: Invite[] = [INVITE, CLOSED],
    props: { onRevoke?: (id: number) => void; isFiltered?: boolean } = {},
) {
    return render(
        <InviteTable
            invites={singlePage(rows)}
            onRevoke={props.onRevoke ?? vi.fn()}
            isFiltered={props.isFiltered ?? false}
        />,
    );
}

beforeEach(() => {
    get.mockReset();
    pageState.url = '/staff/assistants';
});

afterEach(cleanup);

describe('AssistantTable (D-84, D-86, D-87, D-265)', () => {
    it('judul kolom Nama, Cabang, Status, Sejak, Aksi; hanya Nama, Cabang, Sejak yang dapat diurutkan', () => {
        renderAssistants();

        expect(headerTitles('assistant-table')).toEqual(
            ['Nama', 'Cabang', 'Status', 'Sejak', 'Aksi'].map((title) =>
                expect.stringMatching(`^${title}`),
            ),
        );
        for (const title of ['Nama', 'Cabang', 'Sejak']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        for (const title of ['Status', 'Aksi']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
    });

    it('baris: nama, cabang, badge status berlabel server, sejak di zona cabang; tanpa tanggal = "—"', () => {
        renderAssistants();

        expect(byTest('assistant-4').textContent).toContain('Sari Asisten');
        expect(byTest('assistant-4-branch').textContent).toBe('Cabang Cempaka');
        const badge = byTest('assistant-4-status').querySelector(
            '[data-slot="badge"]',
        );
        expect(badge?.textContent).toBe('Aktif');
        expect(badge?.getAttribute('data-tone')).toBe('success');
        expect(byTest('assistant-4-since').textContent).toContain(
            '10 Nov 2036, 08.30',
        );
        expect(byTest('assistant-5-since').textContent).toContain('—');
    });

    it('ACCESS-06, D-87: "Cabut" ada pada Aktif dan Perlu Konfigurasi (bernama "Cabut {nama}"), tidak pada Dicabut; tepat dua tombol di tbody', () => {
        const pending: Assistant = {
            ...ASSISTANT,
            id: 6,
            name: 'Budi Baru',
            status: 'pending_configuration',
            status_label: 'Perlu Konfigurasi',
        };
        renderAssistants([ASSISTANT, pending, REVOKED]);

        expect(byTest('revoke-assignment-4').textContent).toBe('Cabut');
        expect(byTest('revoke-assignment-6').textContent).toBe('Cabut');
        expect(byTest('revoke-assignment-4').getAttribute('aria-label')).toBe(
            'Cabut Sari Asisten',
        );
        expect(byTest('revoke-assignment-6').getAttribute('aria-label')).toBe(
            'Cabut Budi Baru',
        );
        expect(
            document.querySelector('[data-test="revoke-assignment-5"]'),
        ).toBeNull();
        expect(byTest('assistant-5').querySelector('button')).toBeNull();
        expect(
            byTest('assistant-table').querySelectorAll('tbody button'),
        ).toHaveLength(2);
    });

    it('"Cabut" bernama "Cabut {nama}" hanya pada status selain Dicabut dan memanggil onRevoke dengan id', () => {
        const onRevoke = vi.fn();
        renderAssistants([ASSISTANT, REVOKED], { onRevoke });

        expect(
            document.querySelector('[data-test="revoke-assignment-5"]'),
        ).toBeNull();
        fireEvent.click(
            screen.getByRole('button', { name: 'Cabut Sari Asisten' }),
        );

        expect(byTest('revoke-assignment-4')).toBeTruthy();
        expect(onRevoke).toHaveBeenCalledWith(4);
    });

    it('klik judul: kunci assistants_*; q dan kunci daftar undangan terbawa, assistants_page dibuang', () => {
        pageState.url =
            '/staff/assistants?q=Sari&assistants_page=2&invites_page=3&invites_sort=expires&invites_direction=desc';
        renderAssistants();

        fireEvent.click(screen.getByRole('button', { name: 'Urutkan Nama' }));

        expect(get).toHaveBeenCalledWith(
            '/staff/assistants',
            {
                q: 'Sari',
                invites_page: '3',
                invites_sort: 'expires',
                invites_direction: 'desc',
                assistants_sort: 'name',
                assistants_direction: 'asc',
            },
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('aria-sort hanya mengikuti assistants_sort, bukan invites_sort', () => {
        pageState.url =
            '/staff/assistants?assistants_sort=since&assistants_direction=desc&invites_sort=branch&invites_direction=asc';
        renderAssistants();

        expect(
            screen
                .getByRole('columnheader', { name: /Sejak/ })
                .getAttribute('aria-sort'),
        ).toBe('descending');
        expect(
            screen
                .getByRole('columnheader', { name: /Cabang/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });

    it('D-271 (4): tanpa kotak pilih dan tanpa ringkasan pilihan; klik baris tidak memanggil onRevoke', () => {
        const onRevoke = vi.fn();
        renderAssistants([ASSISTANT, REVOKED], { onRevoke });

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();
        expect(onRevoke).not.toHaveBeenCalled();
    });

    it('kosong: tabel tetap ada, kalimat di dalam sel; teks berbeda bila ada kata cari (D-273)', () => {
        renderAssistants([]);

        expect(byTest('assistant-empty').textContent).toBe(
            'Belum ada asisten. Buat undangan agar asisten dapat bergabung.',
        );
        expect(byTest('assistant-empty').closest('tbody td')).not.toBeNull();
        expect(document.querySelector('table')).not.toBeNull();
        cleanup();

        renderAssistants([], { isFiltered: true });
        expect(byTest('assistant-empty').textContent).toBe(
            'Tidak ada asisten yang cocok. Periksa kata kunci.',
        );
    });

    it('paginasi berlabel "Halaman daftar asisten" memakai kunci assistants_page', () => {
        render(
            <AssistantTable
                assistants={{
                    ...singlePage([ASSISTANT]),
                    meta: { total: 21, last_page: 2, from: 1, to: 20 },
                    links: {
                        prev: null,
                        next: '/staff/assistants?assistants_page=2',
                    },
                }}
                onRevoke={vi.fn()}
                isFiltered={false}
            />,
        );

        expect(
            screen.getByRole('navigation', { name: 'Halaman daftar asisten' }),
        ).toBeTruthy();
    });
});

describe('InviteTable (D-84, D-237 butir 4, D-249, D-265)', () => {
    it('judul kolom Kode, Cabang, Status, Kedaluwarsa, Aksi; hanya Cabang dan Kedaluwarsa dapat diurutkan', () => {
        renderInvites();

        expect(headerTitles('invite-table')).toEqual(
            ['Kode', 'Cabang', 'Status', 'Kedaluwarsa', 'Aksi'].map((title) =>
                expect.stringMatching(`^${title}`),
            ),
        );
        for (const title of ['Cabang', 'Kedaluwarsa']) {
            expect(
                screen.getByRole('button', { name: `Urutkan ${title}` }),
            ).toBeTruthy();
        }
        for (const title of ['Kode', 'Status', 'Aksi']) {
            expect(
                screen.queryByRole('button', { name: `Urutkan ${title}` }),
            ).toBeNull();
        }
    });

    it('baris: kode tersamar, cabang, badge, kedaluwarsa + singkatan zona cabang', () => {
        renderInvites();

        expect(byTest('invite-9-code').textContent).toBe('********');
        expect(byTest('invite-9-branch').textContent).toBe('Cabang Cempaka');
        expect(
            byTest('invite-9-status')
                .querySelector('[data-slot="badge"]')
                ?.getAttribute('data-tone'),
        ).toBe('warning');
        expect(byTest('invite-9-expires').textContent).toContain(
            '15 Nov 2036, 13.00 WITA',
        );
    });

    it('"Batalkan" hanya pada can_revoke, bernama "Batalkan undangan {cabang}", memanggil onRevoke dengan id', () => {
        const onRevoke = vi.fn();
        renderInvites([INVITE, CLOSED], { onRevoke });

        expect(
            document.querySelector('[data-test="revoke-invite-10"]'),
        ).toBeNull();
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Batalkan undangan Cabang Cempaka',
            }),
        );

        expect(onRevoke).toHaveBeenCalledWith(9);
    });

    it('klik judul: kunci invites_*; kunci daftar asisten terbawa', () => {
        pageState.url =
            '/staff/assistants?q=Cempaka&assistants_page=2&assistants_sort=name&assistants_direction=desc&invites_page=4';
        renderInvites();

        fireEvent.click(
            screen.getByRole('button', { name: 'Urutkan Kedaluwarsa' }),
        );

        expect(get).toHaveBeenCalledWith(
            '/staff/assistants',
            {
                q: 'Cempaka',
                assistants_page: '2',
                assistants_sort: 'name',
                assistants_direction: 'desc',
                invites_sort: 'expires',
                invites_direction: 'asc',
            },
            expect.anything(),
        );
    });

    it('D-271 (4): tanpa kotak pilih dan tanpa ringkasan pilihan', () => {
        renderInvites([INVITE]);

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();
    });

    it('kosong: teks menurut ada tidaknya kata cari', () => {
        renderInvites([]);
        expect(byTest('invite-empty').textContent).toBe('Belum ada undangan.');
        cleanup();

        renderInvites([], { isFiltered: true });
        expect(byTest('invite-empty').textContent).toBe(
            'Tidak ada undangan yang cocok. Periksa kata kunci.',
        );
    });
});

describe('dua tabel pada satu halaman (D-265)', () => {
    it('urutan tiap tabel berdiri sendiri dan tanpa kotak pilih (D-271 (4))', () => {
        pageState.url =
            '/staff/assistants?assistants_sort=name&assistants_direction=asc';
        render(
            <>
                <AssistantTable
                    assistants={singlePage([ASSISTANT])}
                    onRevoke={vi.fn()}
                    isFiltered={false}
                />
                <InviteTable
                    invites={singlePage([INVITE])}
                    onRevoke={vi.fn()}
                    isFiltered={false}
                />
            </>,
        );

        expect(screen.queryByRole('checkbox')).toBeNull();
        expect(document.querySelector('[data-test$="-selection"]')).toBeNull();

        expect(
            within(byTest('assistant-table'))
                .getByRole('columnheader', { name: /Nama/ })
                .getAttribute('aria-sort'),
        ).toBe('ascending');
        expect(
            within(byTest('invite-table'))
                .getByRole('columnheader', { name: /Cabang/ })
                .getAttribute('aria-sort'),
        ).toBe('none');
    });
});
