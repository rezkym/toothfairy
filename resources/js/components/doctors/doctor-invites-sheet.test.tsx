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

vi.mock('@inertiajs/react', () => ({ router: { delete: del } }));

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

function renderSheet() {
    return render(
        <DoctorInvitesSheet
            doctor={{ id: 9, display_name: 'drg. Lintas' }}
            open
            onOpenChange={onOpenChange}
            onCloseAutoFocus={() => {}}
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
