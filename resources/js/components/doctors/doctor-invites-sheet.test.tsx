import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { DoctorInvitesSheet } from '@/components/doctors/doctor-invites-sheet';

const del = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/react', () => ({
    router: { delete: del, reload: vi.fn() },
}));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

// MT-T10.5-02 bagian 2 (jalur M11, D-249; D-241 butir 1, D-242 butir 5, design/04-components/05-overlays-feedback.md §8): sheet "Undangan asisten {dokter}" di
// admin/doctors — daftar undangan tertunda dimuat dari GET admin/doctors/{doctor}/assistant-invites (JSON); state memuat/kosong/galat;
// "Batalkan" hanya bila can_revoke dengan dialog konfirmasi; sesudah batal daftar dimuat ulang.
const INVITE = {
    id: 5,
    branch_id: 1,
    branch_name: 'Cabang Cempaka',
    branch_timezone: 'Asia/Jakarta',
    status: 'pending',
    status_label: 'Menunggu',
    expires_at: '2036-11-15T05:00:00.000Z',
    can_revoke: true,
};
const fetchMock = vi.fn();
const onOpenChange = vi.fn();

function json(body: unknown, status = 200) {
    return Promise.resolve(
        new Response(JSON.stringify(body), {
            status,
            headers: { 'Content-Type': 'application/json' },
        }),
    );
}

beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock);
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
    fetchMock.mockReset();
    del.mockReset();
    onOpenChange.mockReset();
    vi.unstubAllGlobals();
});

const SETTINGS = {
    valid_days_default: 7,
    valid_days_min: 1,
    valid_days_max: 30,
};

function renderSheet(
    canCreate = false,
    branches = [{ id: 1, name: 'Cabang Cempaka' }],
) {
    return render(
        <DoctorInvitesSheet
            doctor={{ id: 9, display_name: 'drg. Lintas' }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
            canCreate={canCreate}
            branches={branches}
            settings={SETTINGS}
        />,
    );
}

describe('DoctorInvitesSheet (D-241 butir 1, D-242 butir 5)', () => {
    it('judul memuat nama dokter; memuat dari endpoint JSON dengan state "Memuat undangan"', async () => {
        fetchMock.mockReturnValue(json({ invites: [] }));
        renderSheet();

        expect(screen.getByText('Undangan asisten drg. Lintas')).not.toBeNull();
        expect(screen.getByText('Memuat undangan')).not.toBeNull();
        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
        expect(fetchMock.mock.calls[0][0]).toBe(
            '/admin/doctors/9/assistant-invites',
        );
        expect(fetchMock.mock.calls[0][1].headers.Accept).toBe(
            'application/json',
        );
    });

    it('daftar menampilkan cabang, status server, dan kedaluwarsa di zona cabang; tanpa kode', async () => {
        fetchMock.mockReturnValue(json({ invites: [INVITE] }));
        renderSheet();

        expect(await screen.findByText('Cabang Cempaka')).not.toBeNull();
        expect(screen.getByText('Menunggu')).not.toBeNull();
        expect(screen.getByText(/15 Nov 2036, 12\.00 WIB/)).not.toBeNull();
        expect(document.body.textContent).not.toContain('********');
    });

    it('kosong: "Tidak ada undangan tertunda."', async () => {
        fetchMock.mockReturnValue(json({ invites: [] }));
        renderSheet();

        expect(
            await screen.findByText('Tidak ada undangan tertunda.'),
        ).not.toBeNull();
    });

    it('galat memuat: pesan di dalam blok + "Coba lagi" yang memuat ulang', async () => {
        fetchMock
            .mockReturnValueOnce(json({ message: 'x' }, 500))
            .mockReturnValueOnce(json({ invites: [] }));
        renderSheet();

        expect(
            await screen.findByText('Gagal memuat undangan.'),
        ).not.toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }));

        expect(
            await screen.findByText('Tidak ada undangan tertunda.'),
        ).not.toBeNull();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('"Batalkan" hanya untuk can_revoke true', async () => {
        fetchMock.mockReturnValue(
            json({
                invites: [INVITE, { ...INVITE, id: 6, can_revoke: false }],
            }),
        );
        renderSheet();

        await screen.findAllByText('Cabang Cempaka');

        expect(
            document.querySelector('[data-test="revoke-invite-5"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="revoke-invite-6"]'),
        ).toBeNull();
    });

    it('Batalkan membuka dialog; konfirmasi DELETE undangan; sukses memuat ulang daftar', async () => {
        fetchMock
            .mockReturnValueOnce(json({ invites: [INVITE] }))
            .mockReturnValueOnce(json({ invites: [] }));
        renderSheet();
        await screen.findByText('Cabang Cempaka');

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Batalkan undangan Cabang Cempaka',
            }),
        );
        fireEvent.click(
            await screen.findByRole('button', { name: 'Batalkan undangan' }),
        );

        expect(del.mock.calls[0][0]).toBe('/staff/assistant-invites/5');
        act(() => {
            del.mock.calls[0][1].onSuccess();
        });

        expect(
            await screen.findByText('Tidak ada undangan tertunda.'),
        ).not.toBeNull();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});

// Harapan: 02 ui.md §4 (sheet undangan dokter), design/04-components/01-buttons-forms.md §11 dan 05-ux-writing §4: footer memakai susunan SheetActions
// (utama di atas di ponsel, sebaris rata kanan mulai 768 px) dan menutup tanpa aksi memakai "Kembali", bukan "Tutup".
describe('DoctorInvitesSheet — footer (susunan SheetActions)', () => {
    it('tombol tutup berlabel "Kembali" (outline) dan footer berurutan "Buat undangan" lalu "Kembali" dengan susunan SheetActions', async () => {
        fetchMock.mockReturnValue(json({ invites: [] }));
        renderSheet(true);
        await screen.findByText('Tidak ada undangan tertunda.');

        const close = document.querySelector<HTMLElement>(
            '[data-test="close-doctor-invites-button"]',
        );
        const create = document.querySelector<HTMLElement>(
            '[data-test="create-doctor-invite-button"]',
        );
        const footer = close?.parentElement;

        expect(close?.textContent).toBe('Kembali');
        expect(close?.getAttribute('data-variant')).toBe('outline');
        expect(footer?.getAttribute('data-slot')).toBe('sheet-footer');
        expect(footer?.className).toContain('md:flex-row-reverse');
        expect(footer?.className).toContain('md:justify-start');
        expect(footer?.className).toContain('md:p-6');
        expect(Array.from(footer?.children ?? [])).toEqual([create, close]);
    });
});

// Harapan: D-628 butir 1 dan 5 — tombol "Buat undangan" di sheet undangan dokter hanya bila server mengizinkan (`canCreate`, Admin cabang;
// Superadmin tidak melihatnya) dan dokter punya cabang praktik aktif; membuka dialog yang sama dengan jalur dokter, memuat ulang daftar sesudahnya.
describe('DoctorInvitesSheet — "Buat undangan" Admin cabang (D-628)', () => {
    it('tanpa canCreate: tombol tidak tampil', async () => {
        fetchMock.mockReturnValue(json({ invites: [] }));
        renderSheet(false);
        await screen.findByText('Tidak ada undangan tertunda.');

        expect(
            document.querySelector('[data-test="create-doctor-invite-button"]'),
        ).toBeNull();
    });

    it('canCreate tanpa cabang praktik aktif: tombol tidak tampil', async () => {
        fetchMock.mockReturnValue(json({ invites: [] }));
        renderSheet(true, []);
        await screen.findByText('Tidak ada undangan tertunda.');

        expect(
            document.querySelector('[data-test="create-doctor-invite-button"]'),
        ).toBeNull();
    });

    it('canCreate: tombol varian utama membuka dialog; kirim ke endpoint admin, kode tampil, daftar dimuat ulang', async () => {
        document.cookie = 'XSRF-TOKEN=tok%3D%3D; path=/';
        fetchMock
            .mockReturnValueOnce(json({ invites: [] }))
            .mockReturnValueOnce(
                json(
                    {
                        code: 'ABCD2345',
                        toast: {
                            type: 'success',
                            message: 'Undangan asisten berhasil dibuat.',
                        },
                    },
                    201,
                ),
            )
            .mockReturnValueOnce(json({ invites: [INVITE] }));
        renderSheet(true);
        await screen.findByText('Tidak ada undangan tertunda.');

        const trigger = document.querySelector<HTMLElement>(
            '[data-test="create-doctor-invite-button"]',
        );

        expect(trigger?.textContent).toBe('Buat undangan');
        expect(trigger?.getAttribute('data-variant')).toBe('default');
        fireEvent.click(trigger as HTMLElement);
        await waitFor(() =>
            expect(
                document.querySelector('[data-test="submit-invite-button"]'),
            ).not.toBeNull(),
        );
        fireEvent.click(
            document.querySelector(
                '[data-test="submit-invite-button"]',
            ) as HTMLElement,
        );

        expect(await screen.findByText('Kode undangan')).not.toBeNull();
        expect(fetchMock.mock.calls[1][0]).toBe(
            '/admin/doctors/9/assistant-invites',
        );
        expect(await screen.findByText('Cabang Cempaka')).not.toBeNull();
        document.cookie =
            'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
    });
});
