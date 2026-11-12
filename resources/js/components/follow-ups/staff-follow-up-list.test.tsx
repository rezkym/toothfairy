import {
    cleanup,
    fireEvent,
    render,
    screen,
    within,
} from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import {
    staffFollowUp,
    staffPatientFollowUp,
} from '@/components/follow-ups/follow-up-fixture';
import { StaffFollowUpList } from '@/components/follow-ups/staff-follow-up-list';

vi.mock('@inertiajs/react', () => ({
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

// Harapan: design/06 §4 (tab Kontrol `staff/visits/show` dan `staff/patients/show`), design/04 §7.1 (total di atas daftar;
// satu aksi baris terlihat, aksi lain di menu titik tiga; nilai kosong "—"), §7.2 (daftar baris), §10 (kosong), kontrak
// D-189 (`can_update` per baris; patients/show + visit_id/visit_started_at/doctor_name), teks D-190 (d).
afterEach(() => cleanup());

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

describe('StaffFollowUpList (design/06 §4, D-189, D-190)', () => {
    it('kunjungan: judul + total, baris tanggal lengkap / "Tanpa tanggal kontrol", saran / "—", badge', () => {
        render(
            <StaffFollowUpList
                variant="visit"
                emptyText="Belum ada jadwal kontrol untuk kunjungan ini."
                timeZone="Asia/Jakarta"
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
        expect(screen.getByText('2 jadwal kontrol')).not.toBeNull();

        const first = within(row(4));
        expect(first.getByText('Selasa, 18 November 2036')).not.toBeNull();
        expect(
            first.getByText('Kontrol tambalan gigi geraham kiri.'),
        ).not.toBeNull();
        expect(first.getByText('Terjadwal').className).toContain(
            'bg-info-soft',
        );

        const second = within(row(2));
        expect(second.getByText('Tanpa tanggal kontrol')).not.toBeNull();
        expect(second.getByText('—')).not.toBeNull();
        expect(second.getByText('Selesai').className).toContain(
            'bg-success-soft',
        );
    });

    it('aksi hanya pada baris can_update bila handler diberi: "Ubah" terlihat + menu "Menu jadwal kontrol {tanggal}"', () => {
        const actions = handlers();
        render(
            <StaffFollowUpList
                variant="visit"
                emptyText="-"
                timeZone="Asia/Jakarta"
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
            <StaffFollowUpList
                variant="visit"
                emptyText="-"
                timeZone="Asia/Jakarta"
                followUps={[staffFollowUp()]}
            />,
        );

        expect(screen.queryAllByRole('button')).toHaveLength(0);
    });

    it('pasien: baris kunjungan "Kunjungan {tanggal lengkap} · {dokter}" + "Lihat kunjungan" ke tab Kontrol kunjungan', () => {
        render(
            <StaffFollowUpList
                variant="patient"
                emptyText="-"
                timeZone="Asia/Jakarta"
                followUps={[staffPatientFollowUp()]}
            />,
        );

        const scope = within(row(4));
        expect(
            scope.getByText('Kunjungan Senin, 10 November 2036 · drg. Rina'),
        ).not.toBeNull();
        const link = scope.getByRole('link', {
            name: 'Lihat kunjungan Senin, 10 November 2036',
        });
        expect(link.textContent).toBe('Lihat kunjungan');
        expect(link.getAttribute('href')).toBe(
            '/staff/visits/12?tab=follow-ups',
        );
        expect(scope.queryAllByRole('button')).toHaveLength(0);
    });

    it('kosong: judul tetap, satu kalimat, tanpa total dan daftar', () => {
        render(
            <StaffFollowUpList
                variant="visit"
                emptyText="Belum ada jadwal kontrol untuk kunjungan ini."
                timeZone="Asia/Jakarta"
                followUps={[]}
            />,
        );

        expect(
            screen.getByText('Belum ada jadwal kontrol untuk kunjungan ini.'),
        ).not.toBeNull();
        expect(screen.queryByText(/^\d+ jadwal kontrol$/)).toBeNull();
        expect(document.querySelector('ul')).toBeNull();
    });
});
