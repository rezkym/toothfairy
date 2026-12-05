import type { ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Nama di baris tabel yang membuka detail (D-255): `Button` kit varian link berwarna teks utama, target sentuh 44px di
 * ponsel. `md:h-auto` wajib: ukuran bawaan kit memberi `md:h-10`, yang tidak ditimpa `h-auto` tanpa awalan sehingga nama yang
 * patah baris keluar dari kotak tombol dan menimpa baris di bawahnya. Keyboard membuka detail lewat tombol ini; klik baris hanya pelengkap mouse.
 */
export function RowOpenButton({
    className,
    ...props
}: Omit<ComponentProps<typeof Button>, 'variant' | 'type'>) {
    return (
        <Button
            type="button"
            variant="link"
            className={cn(
                'h-auto min-h-11 justify-start px-0 py-0 text-left text-base font-semibold break-words whitespace-normal text-foreground md:h-auto md:min-h-6 md:text-sm md:font-medium',
                className,
            )}
            {...props}
        />
    );
}
