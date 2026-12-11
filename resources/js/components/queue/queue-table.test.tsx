import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { QueueAppointment } from '@/components/queue/queue-options';
import { QueueTable } from '@/components/queue/queue-table';

// Harapan dari domains/05-queue/ui.md §2 (kolom nomor 24px/700 `tabular-nums`, nama + No. RM, badge, waktu check-in/approve, aksi
// utama per status; baris `in_service` berlatar `--primary-soft`), design/04-components/02-cards-alerts-badges.md §8.1 (tone badge, label dari server),
// design/04-components/03-tables-lists.md §Aksi baris (aksi `outline` sm, menu titik tiga), design/03-layout-navigation.md §6 (ponsel: daftar dua baris), domains/05-queue/backend.md §5
// D-148 (`actions.*` dari server) dan D-149 butir 6–8 (judul kolom, teks waktu, label aksi, menu "Menu {nama}").
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/queue' }),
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

afterEach(() => cleanup());

// D-152 menambah `mark_no_show`/`restore` ke `actions` (fixture saja; harapan lama tidak berubah).
const NO_ACTIONS = {
    check_in: false,
    call: false,
    complete: false,
    mark_no_show: false,
    restore: false,
};

function row(overrides: Partial<QueueAppointment> = {}): QueueAppointment {
    return {
        id: 11,
        queue_number: 3,
        sort_order: 3,
        patient_name: 'Siti Aminah',
        medical_record_number: 'RM-2026-00012',
        status: 'registered',
        status_label: 'Terdaftar',
        approved_at: '2026-11-10T00:30:00.000000Z',
        checked_in_at: null,
        visit_url: null,
        actions: { ...NO_ACTIONS, check_in: true },
        ...overrides,
    };
}

function renderTable(
    appointments: QueueAppointment[],
    { processing = false, onAction = vi.fn() } = {},
) {
    render(
        <QueueTable
            appointments={appointments}
            timeZone="Asia/Jakarta"
            processing={processing}
            onAction={onAction}
        />,
    );

    return onAction;
}

describe('QueueTable kolom dan isi (domains/05-queue/ui.md §2, D-149)', () => {
    it('judul kolom No., Pasien, Status, Waktu, dan Aksi (hanya pembaca layar)', () => {
        renderTable([row()]);

        const headers = [...document.querySelectorAll('thead th')].map(
            (th) => th.textContent,
        );

        // D-265: kolom pilih baris (kotak "Pilih semua", tanpa teks) menjadi kolom pertama.
        expect(headers).toEqual([
            '',
            'No.',
            'Pasien',
            'Status',
            'Waktu',
            'Aksi',
        ]);
        expect(
            document.querySelector('thead th:last-child span')?.className,
        ).toContain('sr-only');
    });

    it('baris memuat nomor antrean 24px/700 tabular-nums, nama, No. RM, dan badge status_label', () => {
        renderTable([row()]);

        const tr = document.querySelector('[data-test="queue-row-11"]');
        const number = tr?.querySelector('[data-test="queue-number-11"]');

        expect(number?.textContent).toBe('3');
        expect(number?.className).toContain('text-2xl');
        expect(number?.className).toContain('font-bold');
        expect(number?.className).toContain('tabular-nums');
        expect(tr?.textContent).toContain('Siti Aminah');
        expect(tr?.textContent).toContain('No. RM RM-2026-00012');
        expect(tr?.querySelector('[data-slot="badge"]')?.textContent).toBe(
            'Terdaftar',
        );
    });

    it('waktu: check-in bila ada, selain itu disetujui, keduanya kosong "—" (zona cabang)', () => {
        renderTable([
            row({
                id: 1,
                status: 'waiting',
                status_label: 'Menunggu',
                checked_in_at: '2026-11-10T01:10:00.000000Z',
                actions: NO_ACTIONS,
            }),
            row({ id: 2 }),
            row({ id: 3, approved_at: null, checked_in_at: null }),
        ]);

        expect(
            document.querySelector('[data-test="queue-time-1"]')?.textContent,
        ).toBe('Check-in 08.10 WIB');
        expect(
            document.querySelector('[data-test="queue-time-2"]')?.textContent,
        ).toBe('Disetujui 07.30 WIB');
        expect(
            document.querySelector('[data-test="queue-time-3"]')?.textContent,
        ).toBe('—');
    });

    it('tone badge mengikuti design/04-components/02-cards-alerts-badges.md §8.1 dan baris in_service berlatar --primary-soft', () => {
        renderTable([
            row({
                id: 1,
                status: 'in_service',
                status_label: 'Sedang Diperiksa',
                actions: { ...NO_ACTIONS, complete: true },
            }),
            row({ id: 2, status: 'late', status_label: 'Terlambat' }),
        ]);

        const inService = document.querySelector('[data-test="queue-row-1"]');
        const late = document.querySelector('[data-test="queue-row-2"]');

        expect(inService?.className).toContain('bg-primary-soft');
        expect(late?.className).not.toContain('bg-primary-soft');
        // Tone badge (ui/badge, design/04-components/02-cards-alerts-badges.md §8.1): sedang diperiksa = brand-solid, terlambat = warning.
        expect(
            inService
                ?.querySelector('[data-slot="badge"]')
                ?.getAttribute('data-tone'),
        ).toBe('brand-solid');
        expect(
            late
                ?.querySelector('[data-slot="badge"]')
                ?.getAttribute('data-tone'),
        ).toBe('warning');
    });

    it('ponsel: tabel menjadi daftar (thead hanya pembaca layar di bawah 768px)', () => {
        renderTable([row()]);

        const table = document.querySelector('[data-test="queue-table"]');

        expect(table?.className).toContain('block');
        expect(table?.className).toContain('md:table');
        expect(document.querySelector('thead')?.className).toContain('sr-only');
        expect(document.querySelector('thead')?.className).toContain(
            'md:not-sr-only',
        );
    });
});

describe('QueueTable aksi baris (domains/05-queue/ui.md §2, D-148, D-149 butir 7–8)', () => {
    it('tombol aksi outline sm hanya untuk actions yang true, dengan aria-label bernama pasien', () => {
        const onAction = renderTable([
            row({ id: 1, patient_name: 'Ani' }),
            row({
                id: 2,
                patient_name: 'Budi',
                status: 'waiting',
                status_label: 'Menunggu',
                actions: { ...NO_ACTIONS, call: true },
            }),
            row({
                id: 3,
                patient_name: 'Cici',
                status: 'in_service',
                status_label: 'Sedang Diperiksa',
                actions: { ...NO_ACTIONS, complete: true },
            }),
        ]);

        const checkIn = screen.getByRole('button', { name: 'Check-in Ani' });
        const call = screen.getByRole('button', { name: 'Panggil Budi' });
        const complete = screen.getByRole('button', {
            name: 'Selesaikan pemeriksaan Cici',
        });

        expect(checkIn.textContent).toBe('Check-in');
        expect(call.textContent).toBe('Panggil');
        expect(complete.textContent).toBe('Selesai');
        // outline (border --input, latar putih) ukuran sm 32px di desktop (design/04-components/01-buttons-forms.md §1, design/04-components/03-tables-lists.md §Aksi baris).
        expect(checkIn.getAttribute('data-variant')).toBe('outline');
        expect(checkIn.className).toContain('md:h-8');

        fireEvent.click(checkIn);
        fireEvent.click(call);
        fireEvent.click(complete);

        expect(
            onAction.mock.calls.map(([a, action]) => [a.id, action]),
        ).toEqual([
            [1, 'check_in'],
            [2, 'call'],
            [3, 'complete'],
        ]);
    });

    it('baris tanpa aksi (waiting tanpa izin panggil, selesai, tidak hadir) tidak menampilkan tombol aksi nonaktif', () => {
        renderTable([
            row({
                id: 1,
                status: 'waiting',
                status_label: 'Menunggu',
                actions: NO_ACTIONS,
            }),
            row({
                id: 2,
                status: 'completed',
                status_label: 'Selesai',
                actions: NO_ACTIONS,
            }),
            row({
                id: 3,
                status: 'no_show',
                status_label: 'Tidak Hadir',
                actions: NO_ACTIONS,
            }),
        ]);

        for (const id of [1, 2, 3]) {
            expect(
                document.querySelector(`[data-test="queue-action-${id}"]`),
            ).toBeNull();
        }
    });

    it('selama satu aksi berjalan semua tombol aksi nonaktif', () => {
        renderTable(
            [
                row({ id: 1, patient_name: 'Ani' }),
                row({
                    id: 2,
                    patient_name: 'Budi',
                    status: 'waiting',
                    status_label: 'Menunggu',
                    actions: { ...NO_ACTIONS, call: true },
                }),
            ],
            { processing: true },
        );

        expect(
            (
                screen.getByRole('button', {
                    name: 'Check-in Ani',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
        expect(
            (
                screen.getByRole('button', {
                    name: 'Panggil Budi',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(true);
    });

    it('setiap baris punya tombol menu titik tiga "Menu {nama}"', () => {
        renderTable([
            row({ id: 1, patient_name: 'Ani' }),
            row({
                id: 2,
                patient_name: 'Budi',
                status: 'completed',
                status_label: 'Selesai',
                actions: NO_ACTIONS,
            }),
        ]);

        const menu = screen.getByRole('button', { name: 'Menu Ani' });

        expect(menu.getAttribute('data-test')).toBe('queue-menu-1');
        expect(menu.querySelector('svg')?.getAttribute('class')).toContain(
            'lucide-ellipsis-vertical',
        );
        expect(screen.getByRole('button', { name: 'Menu Budi' })).toBeTruthy();
    });
});

describe('QueueTable rekomendasi Tidak Hadir (domains/05-queue/ui.md §3, D-151)', () => {
    it('hanya baris late memuat alert rekomendasi (di bawah No. RM, dalam barisnya sendiri); baris lain tidak', () => {
        renderTable([
            row({ id: 1, status: 'registered' }),
            row({ id: 2, status: 'late', status_label: 'Terlambat' }),
            row({
                id: 3,
                status: 'no_show',
                status_label: 'Tidak Hadir',
                actions: NO_ACTIONS,
            }),
        ]);

        expect(
            document.querySelector('[data-test="late-recommendation-1"]'),
        ).toBeNull();
        expect(
            document.querySelector('[data-test="late-recommendation-3"]'),
        ).toBeNull();

        const alert = document.querySelector(
            '[data-test="late-recommendation-2"]',
        );

        expect(alert).not.toBeNull();
        expect(
            document
                .querySelector('[data-test="queue-row-2"] td:nth-child(3)')
                ?.contains(alert),
        ).toBe(true);
    });

    it('tombol Tandai Tidak Hadir hanya bila onMarkNoShow diberikan, dan membawa baris yang dipilih', () => {
        const late = row({ id: 2, status: 'late', status_label: 'Terlambat' });

        renderTable([late]);
        expect(screen.queryByText('Tandai Tidak Hadir')).toBeNull();
        cleanup();

        const onMarkNoShow = vi.fn();

        render(
            <QueueTable
                appointments={[late]}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
                onMarkNoShow={onMarkNoShow}
            />,
        );
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Tandai Tidak Hadir Siti Aminah',
            }),
        );

        expect(onMarkNoShow).toHaveBeenCalledWith(late);
    });
});

describe('QueueTable item menu Tidak Hadir dan Pulihkan (D-152, D-154 butir 1)', () => {
    function openMenu(name: string) {
        fireEvent.keyDown(
            screen.getByRole('button', { name: `Menu ${name}` }),
            {
                key: 'Enter',
            },
        );
    }

    function menuItems(): string[] {
        return screen
            .getAllByRole('menuitem')
            .map((item) => item.textContent ?? '');
    }

    it('item "Tandai Tidak Hadir" bila actions.mark_no_show dan "Pulihkan ke antrean" bila actions.restore, setelah "Lihat detail"', () => {
        const onMarkNoShow = vi.fn();
        const onRestore = vi.fn();
        const waiting = row({
            id: 1,
            patient_name: 'Ani',
            status: 'waiting',
            actions: { ...NO_ACTIONS, call: true, mark_no_show: true },
        });
        const late = row({
            id: 2,
            patient_name: 'Budi',
            status: 'late',
            actions: {
                ...NO_ACTIONS,
                check_in: true,
                mark_no_show: true,
                restore: true,
            },
        });
        const noShow = row({
            id: 3,
            patient_name: 'Cici',
            status: 'no_show',
            actions: { ...NO_ACTIONS, restore: true },
        });

        render(
            <QueueTable
                appointments={[waiting, late, noShow]}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
                onMarkNoShow={onMarkNoShow}
                onRestore={onRestore}
            />,
        );

        openMenu('Ani');
        expect(menuItems()).toEqual(['Lihat detail', 'Tandai Tidak Hadir']);
        fireEvent.click(
            screen.getByRole('menuitem', { name: 'Tandai Tidak Hadir' }),
        );
        expect(onMarkNoShow).toHaveBeenCalledWith(waiting);

        openMenu('Budi');
        expect(menuItems()).toEqual([
            'Lihat detail',
            'Tandai Tidak Hadir',
            'Pulihkan ke antrean',
        ]);
        fireEvent.click(
            screen.getByRole('menuitem', { name: 'Pulihkan ke antrean' }),
        );
        expect(onRestore).toHaveBeenCalledWith(late);

        openMenu('Cici');
        expect(menuItems()).toEqual(['Lihat detail', 'Pulihkan ke antrean']);
    });

    it('tanpa handler, menu hanya "Lihat detail" (aksi dipasang halaman)', () => {
        renderTable([
            row({
                id: 1,
                patient_name: 'Ani',
                status: 'late',
                actions: {
                    ...NO_ACTIONS,
                    mark_no_show: true,
                    restore: true,
                },
            }),
        ]);

        openMenu('Ani');
        expect(menuItems()).toEqual(['Lihat detail']);
    });
});

describe('QueueTable item menu "Buka pemeriksaan" (OQ-25, D-241 butir 2)', () => {
    function openRowMenu(name: string) {
        const trigger = screen.getByRole('button', { name: `Menu ${name}` });
        fireEvent.keyDown(trigger, { key: 'Enter' });
    }

    function renderOne(overrides: Partial<QueueAppointment>) {
        render(
            <QueueTable
                appointments={[row({ patient_name: 'Ani', ...overrides })]}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
            />,
        );
        openRowMenu('Ani');
    }

    it('visit_url ada → "Buka pemeriksaan" setelah "Lihat detail", tautan ke URL dari server', () => {
        renderOne({ visit_url: '/staff/visits/9' });

        expect(
            screen.getAllByRole('menuitem').map((item) => item.textContent),
        ).toEqual(['Lihat detail', 'Buka pemeriksaan']);
        expect(
            screen
                .getByRole('menuitem', { name: 'Buka pemeriksaan' })
                .getAttribute('href'),
        ).toBe('/staff/visits/9');
    });

    it('visit_url null → tanpa "Buka pemeriksaan"', () => {
        renderOne({ visit_url: null });

        expect(
            screen.queryByRole('menuitem', { name: 'Buka pemeriksaan' }),
        ).toBeNull();
        expect(
            screen.getByRole('menuitem', { name: 'Lihat detail' }),
        ).not.toBeNull();
    });
});
