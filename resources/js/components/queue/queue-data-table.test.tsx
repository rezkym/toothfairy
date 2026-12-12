import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { QueueAppointment } from '@/components/queue/queue-options';
import { QueueTable } from '@/components/queue/queue-table';

// Sumber harapan: D-265 (antrean = Data Table tanpa urut kolom, paginasi, dan cari; pilih baris dengan getRowId = id
// janji; polling tidak menghilangkan pilihan), m13-fase-4.md MT-T13.3-01, design/04-components/04-data-table.md §Pemakaian dan fitur dan domains/05-queue/ui.md §2.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/queue' }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={typeof href === 'string' ? href : ''}>{children}</a>
    ),
}));

afterEach(() => cleanup());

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
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: { ...NO_ACTIONS, check_in: true },
        ...overrides,
    };
}

const ROWS = [
    row({ id: 1, patient_name: 'Ani' }),
    row({ id: 2, patient_name: 'Budi', queue_number: 4 }),
];

function renderTable(
    appointments: QueueAppointment[],
    onAction = vi.fn(),
): ReturnType<typeof render> {
    return render(
        <QueueTable
            appointments={appointments}
            timeZone="Asia/Jakarta"
            processing={false}
            onAction={onAction}
        />,
    );
}

describe('antrean tanpa urut kolom, paginasi, dan cari (D-265)', () => {
    it('tidak ada tombol urut, aria-sort, atau pilihan "Urutkan menurut"', () => {
        renderTable(ROWS);

        expect(document.querySelectorAll('th[aria-sort]')).toHaveLength(0);
        expect(screen.queryByRole('button', { name: /^Urutkan / })).toBeNull();
        expect(screen.queryByText('Urutkan menurut')).toBeNull();
    });

    it('tidak ada kotak cari dan tidak ada paginasi', () => {
        renderTable(ROWS);

        expect(document.querySelector('form[role="search"]')).toBeNull();
        expect(document.querySelector('nav[aria-label]')).toBeNull();
    });

    it('tanpa baris: tabel antrean tetap ada dan kalimat kosong di dalam sel (D-273)', () => {
        renderTable([]);

        expect(
            document.querySelector('[data-test="queue-empty"]')?.textContent,
        ).toBe('Belum ada pasien terdaftar di sesi ini.');
        expect(
            document
                .querySelector('[data-test="queue-empty"]')
                ?.closest('tbody td'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="queue-table"]'),
        ).not.toBeNull();
    });
});

describe('pilih baris antrean (D-265)', () => {
    it('kotak "Pilih semua baris di halaman ini" dan "Pilih {nama}" per baris', () => {
        renderTable(ROWS);

        expect(
            screen.getByRole('checkbox', {
                name: 'Pilih semua baris di halaman ini',
            }),
        ).toBeTruthy();
        expect(
            screen.getByRole('checkbox', { name: 'Pilih Ani' }),
        ).toBeTruthy();
        expect(
            screen.getByRole('checkbox', { name: 'Pilih Budi' }),
        ).toBeTruthy();
    });

    it('ringkasan "n dari m baris dipilih" mengikuti pilihan', () => {
        renderTable(ROWS);

        const summary = () =>
            document.querySelector('[data-test="queue-table-selection"]')
                ?.textContent;

        expect(summary()).toBe('0 dari 2 baris dipilih');

        fireEvent.click(screen.getByRole('checkbox', { name: 'Pilih Ani' }));

        expect(summary()).toBe('1 dari 2 baris dipilih');
    });

    it('pilihan bertahan saat polling mengganti data dengan objek baru berisi id sama, walau urutan berubah', () => {
        const { rerender } = renderTable(ROWS);

        fireEvent.click(screen.getByRole('checkbox', { name: 'Pilih Budi' }));

        rerender(
            <QueueTable
                appointments={[
                    row({ id: 2, patient_name: 'Budi', queue_number: 4 }),
                    row({ id: 1, patient_name: 'Ani' }),
                    row({ id: 3, patient_name: 'Cici', queue_number: 5 }),
                ]}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
            />,
        );

        expect(
            screen
                .getByRole('checkbox', { name: 'Pilih Budi' })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('checkbox', { name: 'Pilih Ani' })
                .getAttribute('aria-checked'),
        ).toBe('false');
        expect(
            document.querySelector('[data-test="queue-table-selection"]')
                ?.textContent,
        ).toBe('1 dari 3 baris dipilih');
    });

    it('klik kotak pilih tidak memicu aksi baris', () => {
        const onAction = vi.fn();

        renderTable(ROWS, onAction);
        fireEvent.click(screen.getByRole('checkbox', { name: 'Pilih Ani' }));

        expect(onAction).not.toHaveBeenCalled();
    });

    it('ponsel: grid baris punya kolom auto tambahan di kanan untuk kotak pilih', () => {
        renderTable(ROWS);

        expect(
            document.querySelector('[data-test="queue-row-1"]')?.className,
        ).toContain('grid-cols-[3rem_minmax(0,1fr)_auto_auto]');
    });
});
