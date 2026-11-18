import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { CONTROL_SIZE } from '@/components/form-sheet';
import { buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectTrigger } from '@/components/ui/select';
import { cn } from '@/lib/utils';

afterEach(() => cleanup());

const classSet = (value: string) =>
    [...new Set(value.split(/\s+/).filter(Boolean))].sort().join(' ');

// MT-T11.10-05, D-251 butir 7, D-238 butir 3, D-245: `CONTROL_SIZE` ('h-11 md:h-10') pada `Button` dan `Input` ukuran bawaan
// berlebihan karena ukuran bawaan keduanya sudah sama; hasil `cn` (tailwind-merge) memuat himpunan kelas yang sama dengan/tanpanya.
// `SelectTrigger` TIDAK berlebihan (bawaannya memakai varian atribut `data-[size=default]:h-11`), jadi pemakaian di
// `booking/date-strip` dipertahankan.
describe('CONTROL_SIZE vs ukuran bawaan komponen ui', () => {
    it('nilai konstanta tetap h-11 md:h-10 (44px ponsel, 40px mulai 768px)', () => {
        expect(CONTROL_SIZE).toBe('h-11 md:h-10');
    });

    it('Button ukuran bawaan: kelas sama dengan atau tanpa CONTROL_SIZE (semua varian)', () => {
        for (const variant of [
            'default',
            'outline',
            'secondary',
            'ghost',
            'destructive',
            'link',
        ] as const) {
            const base = buttonVariants({ variant });

            expect(classSet(cn(base, CONTROL_SIZE))).toBe(classSet(base));
        }
    });

    it('Input: kelas sama dengan atau tanpa CONTROL_SIZE', () => {
        const without = render(<Input className="bg-card" />);
        const a = (without.container.firstChild as HTMLElement).className;
        without.unmount();
        const withSize = render(
            <Input className={cn(CONTROL_SIZE, 'bg-card')} />,
        );
        const b = (withSize.container.firstChild as HTMLElement).className;

        expect(classSet(b)).toBe(classSet(a));
    });

    it('SelectTrigger bukan redundan: CONTROL_SIZE menambah kelas (dipertahankan di date-strip)', () => {
        const without = render(
            <Select>
                <SelectTrigger className="w-48 bg-card" />
            </Select>,
        );
        const a = (without.container.querySelector('button') as HTMLElement)
            .className;
        without.unmount();
        const withSize = render(
            <Select>
                <SelectTrigger className={cn(CONTROL_SIZE, 'w-48 bg-card')} />
            </Select>,
        );
        const b = (withSize.container.querySelector('button') as HTMLElement)
            .className;

        expect(classSet(b)).not.toBe(classSet(a));
    });
});
