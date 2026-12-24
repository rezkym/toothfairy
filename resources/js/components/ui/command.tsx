import { Command as CommandPrimitive } from 'cmdk';
import { Search } from 'lucide-react';
import type { ComponentProps } from 'react';

import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

function Command({
    className,
    ...props
}: ComponentProps<typeof CommandPrimitive>) {
    return (
        <CommandPrimitive
            data-slot="command"
            className={cn('flex min-h-0 w-full flex-col', className)}
            {...props}
        />
    );
}

/** Kotak cari: Input kit dengan ikon di kiri seperti SearchField; `p-2` memberi ruang untuk cincin fokusnya. */
function CommandInput({
    className,
    ...props
}: ComponentProps<typeof CommandPrimitive.Input>) {
    return (
        <div className="relative p-2">
            <span className="text-muted-foreground pointer-events-none absolute inset-y-0 left-5 flex items-center">
                <Search aria-hidden className="size-4" />
            </span>
            <CommandPrimitive.Input asChild data-slot="command-input" {...props}>
                <Input
                    className={cn('pl-9 text-base md:text-base', className)}
                />
            </CommandPrimitive.Input>
        </div>
    );
}

function CommandList({
    className,
    ...props
}: ComponentProps<typeof CommandPrimitive.List>) {
    return (
        <CommandPrimitive.List
            data-slot="command-list"
            className={cn(
                'min-h-0 overflow-y-auto overscroll-contain px-2 pb-2',
                className,
            )}
            {...props}
        />
    );
}

/** Gayanya sama dengan `SelectItem`. `cmdk` menulis `data-disabled="false"` dan `data-selected="false"`, jadi varian harus `=true`. */
function CommandItem({
    className,
    ...props
}: ComponentProps<typeof CommandPrimitive.Item>) {
    return (
        <CommandPrimitive.Item
            data-slot="command-item"
            className={cn(
                "data-[selected=true]:bg-accent data-[selected=true]:text-accent-foreground [&_svg:not([class*='text-'])]:text-muted-foreground relative flex min-h-11 w-full min-w-0 cursor-default items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-base outline-hidden select-none data-[disabled=true]:pointer-events-none data-[disabled=true]:opacity-50 md:min-h-10 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
                className,
            )}
            {...props}
        />
    );
}

export { Command, CommandInput, CommandItem, CommandList };
