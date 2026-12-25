import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { changeRequest } from '@/test-support/change-requests/change-request-fixture';
import { ChangeRequestTable } from '@/components/change-requests/change-request-table';
import { singlePage } from '@/components/paginated';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn() },
    usePage: () => ({ url: '/staff/change-requests' }),
    Link: ({ href, children, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

const onOpen = vi.fn();

function renderTable(items: ChangeRequest[]) {
    render(
        <ChangeRequestTable
            changeRequests={singlePage(items)}
            onOpen={onOpen}
            emptyState={null}
        />,
    );
}

// D-255: tabel permintaan perubahan memakai ui/table, nama pasien = Button kit, catatan penolakan panjang = "Tampilkan selengkapnya".
beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

afterEach(() => {
    cleanup();
    onOpen.mockReset();
    vi.unstubAllGlobals();
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollHeight');
    Reflect.deleteProperty(HTMLElement.prototype, 'clientHeight');
});

describe('ChangeRequestTable memakai komponen kit (D-255)', () => {
    it('tabel kit dan nama pasien adalah Button kit', () => {
        const item = changeRequest();
        renderTable([item]);

        expect(screen.getByRole('table').getAttribute('data-slot')).toBe(
            'table',
        );
        expect(
            screen
                .getByRole('button', {
                    name: `Lihat permintaan ${item.patient_name}`,
                })
                .getAttribute('data-slot'),
        ).toBe('button');
    });

    it('catatan penolakan panjang terpotong dengan tombol "Tampilkan selengkapnya"', () => {
        Object.defineProperty(HTMLElement.prototype, 'scrollHeight', {
            configurable: true,
            get: () => 100,
        });
        Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
            configurable: true,
            get: () => 40,
        });
        renderTable([
            changeRequest({
                status: 'rejected',
                status_label: 'Ditolak',
                review_note: 'Catatan panjang '.repeat(20),
            }),
        ]);

        expect(
            screen.getByRole('button', { name: 'Tampilkan selengkapnya' }),
        ).toBeTruthy();
    });

    it('D-265: klik "Tampilkan selengkapnya" tidak membuka detail lewat klik baris', () => {
        Object.defineProperty(HTMLElement.prototype, 'scrollHeight', {
            configurable: true,
            get: () => 100,
        });
        Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
            configurable: true,
            get: () => 40,
        });
        renderTable([
            changeRequest({
                status: 'rejected',
                status_label: 'Ditolak',
                review_note: 'Catatan panjang '.repeat(20),
            }),
        ]);

        fireEvent.click(
            screen.getByRole('button', { name: 'Tampilkan selengkapnya' }),
        );

        expect(onOpen).not.toHaveBeenCalled();
        expect(
            screen.getByRole('button', { name: 'Tampilkan lebih sedikit' }),
        ).toBeTruthy();
    });
});
