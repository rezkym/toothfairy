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
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffFollowUp } from '@/test-support/follow-ups/follow-up-fixture';
import { StaffFollowUpList } from '@/components/follow-ups/staff-follow-up-list';

// D-289 (2): panel menjadi Data Table tanpa cari dan tanpa paginasi; `useDataTable` membaca `usePage().url`.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({
        url: '/staff/visits/12?tab=follow-ups',
        props: { clinicTimezone: 'Asia/Jakarta' },
    }),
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

// Harapan: domains/06-clinical-records/ui.md §2.3, §2.8 (tab Kontrol `staff/visits/show` dan `staff/patients/show`), design/04-components/03-tables-lists.md §Tabel dan bingkai gulir (total di atas daftar;
// satu aksi baris terlihat, aksi lain di menu titik tiga; nilai kosong "—"), design/04-components/03-tables-lists.md §Daftar baris dan ringkasan (daftar baris), design/04-components/05-overlays-feedback.md §8 (kosong), kontrak
// D-189 (`can_update` per baris), teks D-190 (d). D-289 (2): `StaffFollowUpList` = Data Table bergaris tanpa cari dan tanpa
// paginasi; tanpa prop `variant`/`timeZone`; kasus varian pasien (baris kunjungan + "Lihat kunjungan") pindah ke
// `StaffPatientFollowUpTable` (tab Kontrol `staff/patients/show`). D-288: tanpa judul/total "{n} jadwal kontrol".
beforeEach(() => {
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

function row(id: number): HTMLElement {
    return document.querySelector<HTMLElement>(
        `[data-test="staff-follow-up-${id}"]`,
    )!;
}

const handlers = () => ({
    onEdit: vi.fn(),
    onComplete: vi.fn(),
    onCancel: vi.fn(),
});

describe('StaffFollowUpList (domains/06-clinical-records/ui.md §2.3, D-189, D-190)', () => {
    it('D-289, D-288: judul tanpa total, tabel bergaris (kolom Tanggal kontrol, Status, Saran kontrol), baris tanggal lengkap / "Tanpa tanggal kontrol", saran / "—", badge', () => {
        render(
            <StaffFollowUpList
                emptyText="Belum ada jadwal kontrol untuk kunjungan ini."
                followUps={[
                    staffFollowUp(),
                    staffFollowUp({
                        id: 2,
                        due_on: null,
                        note: null,
                        status: 'completed',
                        status_label: 'Selesai',
                        can_update: false,
                    }),
                ]}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 2, name: 'Jadwal kontrol' }),
        ).not.toBeNull();
        // D-288: "{n} jadwal kontrol" dihapus; wadah `<section>` berisi `<table>` (D-289 (3)); tanpa baris bawah paginasi.
        expect(screen.queryByText(/^\d+ jadwal kontrol$/)).toBeNull();
        expect(
            document.querySelector('[data-test="staff-follow-up-list"]')
                ?.tagName,
        ).toBe('SECTION');
        const table = screen.getByRole('table');
        expect(table.getAttribute('data-test')).toBe('staff-follow-up-table');
        expect(
            within(table)
                .getAllByRole('columnheader')
                .map((head) => head.textContent),
        ).toEqual(['Tanggal kontrol', 'Status', 'Saran kontrol']);
        expect(screen.queryByRole('navigation')).toBeNull();
        expect(
            document.querySelector('[data-slot="pagination-range"]'),
        ).toBeNull();

        const first = within(row(4));
        expect(first.getByText('Selasa, 18 November 2036')).not.toBeNull();
        expect(
            first.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).not.toBeNull();
        expect(first.getByText('Terjadwal').getAttribute('data-tone')).toBe(
            'info',
        );

        const second = within(row(2));
        expect(second.getByText('Tanpa tanggal kontrol')).not.toBeNull();
        expect(second.getByText('—')).not.toBeNull();
        expect(second.getByText('Selesai').getAttribute('data-tone')).toBe(
            'success',
        );
    });

    it('aksi hanya pada baris can_update bila handler diberi: "Ubah" terlihat + menu "Menu jadwal kontrol {tanggal}"', () => {
        const actions = handlers();
        render(
            <StaffFollowUpList
                emptyText="-"
                followUps={[
                    staffFollowUp(),
                    staffFollowUp({ id: 2, can_update: false }),
                    staffFollowUp({ id: 5, due_on: null }),
                ]}
                actions={actions}
            />,
        );

        const edit = within(row(4)).getByRole('button', {
            name: 'Ubah jadwal kontrol Selasa, 18 November 2036',
        });
        expect(edit.textContent).toBe('Ubah');
        expect(
            within(row(4)).getByRole('button', {
                name: 'Menu jadwal kontrol Selasa, 18 November 2036',
            }),
        ).not.toBeNull();
        expect(within(row(2)).queryAllByRole('button')).toHaveLength(0);
        expect(
            within(row(5)).getByRole('button', {
                name: 'Menu jadwal kontrol tanpa tanggal',
            }),
        ).not.toBeNull();

        fireEvent.click(edit);
        expect(actions.onEdit).toHaveBeenCalledWith(
            expect.objectContaining({ id: 4 }),
        );
    });

    it('tanpa handler (hanya-baca) tidak ada tombol walau can_update', () => {
        render(
            <StaffFollowUpList emptyText="-" followUps={[staffFollowUp()]} />,
        );

        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('D-273, D-289: kosong: judul tetap, tabel dan judul kolom tetap tampil, satu kalimat di dalam sel, tanpa total dan paginasi', () => {
        render(
            <StaffFollowUpList
                emptyText="Belum ada jadwal kontrol untuk kunjungan ini."
                followUps={[]}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 2, name: 'Jadwal kontrol' }),
        ).not.toBeNull();
        expect(
            screen
                .getByText('Belum ada jadwal kontrol untuk kunjungan ini.')
                .closest('tbody td'),
        ).not.toBeNull();
        expect(
            within(screen.getByRole('table')).getAllByRole('columnheader'),
        ).toHaveLength(3);
        expect(screen.queryByText(/^\d+ jadwal kontrol$/)).toBeNull();
        expect(screen.queryByRole('navigation')).toBeNull();
        expect(document.querySelector('ul')).toBeNull();
    });
});
