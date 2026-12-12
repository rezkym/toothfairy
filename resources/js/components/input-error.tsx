import { CircleAlert } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/**
 * Pesan error di bawah field (design/04-components/01-buttons-forms.md §5): 14px `--danger-foreground` + ikon 16px.
 * Beri `id` agar field bisa menautkannya lewat `aria-describedby`.
 */
export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            {...props}
            className={cn(
                'flex items-start gap-1.5 text-sm text-danger-foreground',
                className,
            )}
        >
            <CircleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <span>{message}</span>
        </p>
    ) : null;
}
