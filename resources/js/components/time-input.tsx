import { Clock } from 'lucide-react';
import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * Isian jam formulir (design/04-components/01-buttons-forms.md §9): `Input` kit berjenis `time` dengan ikon jam di kiri dan
 * tanpa ikon bawaan peramban. Selalu per menit (`step` 60): pemanggil tidak dapat mengaktifkan detik. Semua prop input
 * lain diteruskan.
 */
export function TimeInput({
    className,
    ...props
}: Omit<ComponentProps<'input'>, 'type' | 'step'>) {
    return (
        <div className="relative">
            <Clock
                aria-hidden
                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                {...props}
                type="time"
                step={60}
                className={cn(
                    'appearance-none pl-10 tabular-nums [&::-webkit-calendar-picker-indicator]:hidden',
                    className,
                )}
            />
        </div>
    );
}
