import { cleanup, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { changeRequest } from '@/components/change-requests/change-request-fixture';
import { ChangeRequestTable } from '@/components/change-requests/change-request-table';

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
    vi.unstubAllGlobals();
    Reflect.deleteProperty(HTMLElement.prototype, 'scrollHeight');
    Reflect.deleteProperty(HTMLElement.prototype, 'clientHeight');
});

describe('ChangeRequestTable memakai komponen kit (D-255)', () => {
    it('tabel kit dan nama pasien adalah Button kit', () => {
        const item = changeRequest();
        render(<ChangeRequestTable changeRequests={[item]} onOpen={vi.fn()} />);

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
        render(
            <ChangeRequestTable
                changeRequests={[
                    changeRequest({
                        status: 'rejected',
                        status_label: 'Ditolak',
                        review_note: 'Catatan panjang '.repeat(20),
                    }),
                ]}
                onOpen={vi.fn()}
            />,
        );

        expect(
            screen.getByRole('button', { name: 'Tampilkan selengkapnya' }),
        ).toBeTruthy();
    });
});
