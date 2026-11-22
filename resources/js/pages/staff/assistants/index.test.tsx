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
import Assistants from '@/pages/staff/assistants/index';

vi.mock('@inertiajs/react', () => ({
    router: { delete: vi.fn(), post: vi.fn(), get: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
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

// D-255: daftar berpaginasi `{data, links, meta}`; satu halaman penuh tanpa tombol paginasi.
function onePage<T>(data: T[]) {
    return {
        data,
        links: { prev: null, next: null },
        meta: { last_page: 1, from: null, to: null, total: data.length },
    };
}

function renderPage(invites: Invite[]) {
    return render(
        <Assistants
            assistants={onePage([])}
            invites={onePage(invites)}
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
