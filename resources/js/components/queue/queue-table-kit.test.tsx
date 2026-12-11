import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { QueueAppointment } from '@/components/queue/queue-options';
import { QueueTable } from '@/components/queue/queue-table';

// D-255 + domains/05-queue/ui.md §2: tabel antrean memakai ui/table; baris `in_service` berlatar --primary-soft dan kolom grid ponsel
// (nomor | pasien | status) tetap lewat className.
vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/queue' }),
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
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

function row(overrides: Partial<QueueAppointment>): QueueAppointment {
    return {
        id: 1,
        queue_number: 1,
        sort_order: 1,
        patient_name: 'Siti Aminah',
        medical_record_number: 'RM-2026-00012',
        status: 'registered',
        status_label: 'Terdaftar',
        approved_at: null,
        checked_in_at: null,
        visit_url: null,
        actions: NO_ACTIONS,
        ...overrides,
    };
}

describe('QueueTable memakai ui/table (D-255)', () => {
    it('tabel kit, baris kepala bervarian head, baris tubuh punya kolom grid tiga + satu kolom auto untuk kotak pilih', () => {
        render(
            <QueueTable
                appointments={[row({ id: 1 }), row({ id: 2, queue_number: 2 })]}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
            />,
        );

        const table = document.querySelector('[data-test="queue-table"]');

        expect(table?.getAttribute('data-slot')).toBe('table');
        expect(
            table?.querySelectorAll('[data-slot="table-row"]').item(1)
                .className,
        ).toContain('grid-cols-[3rem_minmax(0,1fr)_auto_auto]');
    });

    it('hanya baris in_service berlatar primary-soft', () => {
        render(
            <QueueTable
                appointments={[
                    row({ id: 1 }),
                    row({
                        id: 2,
                        status: 'in_service',
                        status_label: 'Sedang dilayani',
                    }),
                ]}
                timeZone="Asia/Jakarta"
                processing={false}
                onAction={vi.fn()}
            />,
        );

        expect(
            document.querySelector('[data-test="queue-row-1"]')?.className,
        ).not.toContain('bg-primary-soft');
        expect(
            document.querySelector('[data-test="queue-row-2"]')?.className,
        ).toContain('bg-primary-soft');
        expect(
            document.querySelector('[data-test="queue-row-2"]')?.className,
        ).toContain('hover:bg-primary-soft');
    });
});
