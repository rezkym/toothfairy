import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

/** Kelas TextLink; dipakai juga tautan bukan-Inertia (mis. `tel:`) yang tidak boleh memakai `Link` (design/04-components/01-buttons-forms.md §10). */
export const TEXT_LINK_CLASS =
    'text-foreground underline decoration-foreground/20 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid';

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link className={cn(TEXT_LINK_CLASS, className)} {...props}>
            {children}
        </Link>
    );
}
