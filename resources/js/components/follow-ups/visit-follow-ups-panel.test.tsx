import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { VisitFollowUpsPanel } from '@/components/follow-ups/visit-follow-ups-panel';

// D-289 (2): daftar di dalam panel = Data Table (`StaffFollowUpList`) yang membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { post: vi.fn(), patch: vi.fn(), get: vi.fn() },
    usePage: () => ({
        url: '/staff/visits/12?tab=follow-ups',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
}));

// Harapan: domains/06-clinical-records/ui.md §2.3 tab Kontrol `staff/visits/show`, kontrak D-188/D-189 (hanya dokter pemilik membuat/mengubah:
// `can_update_follow_ups`, `can_update` per baris; asisten hanya-baca), design/04-components/01-buttons-forms.md §1 (satu tombol utama; alasan tidak ada
// aksi terlihat di dekatnya), keputusan D-190 (b)(d): "Tambah jadwal kontrol" membuka sheet, alert info bagi yang tidak berhak.
const READONLY =
    'Hanya dokter kunjungan yang dapat menambah atau mengubah jadwal kontrol.';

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

function renderPanel(canUpdate: boolean) {
    return render(
        <VisitFollowUpsPanel
            visitId={12}
            patientName="Siti Aminah"
            branchTimezone="Asia/Jakarta"
            canUpdate={canUpdate}
            followUps={[staffFollowUp({ can_update: canUpdate })]}
        />,
    );
}

describe('VisitFollowUpsPanel (domains/06-clinical-records/ui.md §2.3, D-189, D-190)', () => {
    it('dokter pemilik: tombol utama "Tambah jadwal kontrol" membuka sheet tambah; aksi baris tersedia; tanpa alert hanya-baca', () => {
        renderPanel(true);

        expect(screen.queryByText(READONLY)).toBeNull();
        expect(
            screen.getByRole('button', {
                name: 'Ubah jadwal kontrol Selasa, 18 November 2036',
            }),
        ).not.toBeNull();

        const add = screen.getByRole('button', {
            name: 'Tambah jadwal kontrol',
        });
        expect(add.getAttribute('data-variant')).toBe('default');
        fireEvent.click(add);
        expect(
            screen.getByText('Tambah jadwal kontrol Siti Aminah'),
        ).not.toBeNull();
    });

    it('"Ubah" membuka sheet ubah berisi nilai baris', () => {
        renderPanel(true);

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Ubah jadwal kontrol Selasa, 18 November 2036',
            }),
        );
        expect(
            screen.getByText('Ubah jadwal kontrol Siti Aminah'),
        ).not.toBeNull();
        expect(document.getElementById('due_on')?.textContent).toBe(
            '18 Nov 2036',
        );
    });

    // design/06-accessibility.md §Fokus keyboard, ui.md §2.3 (D-985): "Muat ulang" memasang ulang halaman; fokusnya milik tab aktif.
    it('panel yang dibuang selagi sheet terbuka tidak merebut fokus ke pemicu di panel baru', async () => {
        const panel = (key: number) => (
            <VisitFollowUpsPanel
                key={key}
                visitId={12}
                patientName="Siti Aminah"
                branchTimezone="Asia/Jakarta"
                canUpdate
                followUps={[staffFollowUp()]}
            />
        );
        const view = render(panel(1));
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Ubah jadwal kontrol Selasa, 18 November 2036',
            }),
        );

        view.rerender(panel(2));
        await act(
            () => new Promise<void>((resolve) => setTimeout(resolve, 20)),
        );

        expect(document.activeElement).toBe(document.body);
    });

    it('tanpa hak (asisten): alert info, tanpa tombol tambah dan tanpa aksi baris, daftar tetap tampil', () => {
        renderPanel(false);

        expect(screen.getByText(READONLY)).not.toBeNull();
        expect(screen.queryAllByRole('button')).toHaveLength(0);
        expect(
            screen.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).not.toBeNull();
    });
});
