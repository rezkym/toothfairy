import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { PracticeFields } from '@/components/schedules/practice-fields';

const DOCTORS = [
    {
        id: 1,
        display_name: 'drg. Heidi Mariska',
        branches: [
            { id: 1, name: 'Cabang Cempaka', timezone: 'Asia/Jakarta' },
            { id: 2, name: 'Cabang Dahlia', timezone: 'Asia/Jakarta' },
        ],
    },
];

beforeEach(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    window.HTMLElement.prototype.scrollIntoView = () => {};
    window.HTMLElement.prototype.hasPointerCapture = () => false;
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

// Harapan: D-626 (kuota form petugas mengikuti cabang terpilih) dan persetujuan mandor: prop opsional `onBranchChange` murni tambahan.
describe('PracticeFields onBranchChange (D-626)', () => {
    it('dipanggil dengan null saat cabang belum dipilih, lalu dengan id cabang yang dipilih', () => {
        const onBranchChange = vi.fn();

        render(
            <PracticeFields
                doctors={DOCTORS}
                errors={{}}
                onBranchChange={onBranchChange}
            />,
        );

        expect(onBranchChange).toHaveBeenLastCalledWith(null);

        fireEvent.keyDown(document.getElementById('branch_id') as HTMLElement, {
            key: 'ArrowDown',
        });
        fireEvent.click(screen.getByRole('option', { name: 'Cabang Dahlia' }));

        expect(onBranchChange).toHaveBeenLastCalledWith(2);
    });

    it('cabang tunggal terpilih otomatis dan langsung dilaporkan', () => {
        const onBranchChange = vi.fn();

        render(
            <PracticeFields
                doctors={[
                    { ...DOCTORS[0], branches: [DOCTORS[0].branches[0]] },
                ]}
                errors={{}}
                onBranchChange={onBranchChange}
            />,
        );

        expect(onBranchChange).toHaveBeenLastCalledWith(1);
    });

    it('tanpa prop, field tetap tampil seperti semula', () => {
        render(<PracticeFields doctors={DOCTORS} errors={{}} />);

        expect(document.getElementById('doctor_id')).not.toBeNull();
        expect(document.getElementById('branch_id')).not.toBeNull();
    });
});
