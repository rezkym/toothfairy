import { Circle, CircleCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Satu langkah `<ol>` onboarding (domains/02-access-organization/ui.md §2.5, D-94 C2/C3): nomor di lingkaran, judul, status ikon + teks
 * ("Selesai" success / "Belum selesai" muted; warna hanya pelengkap teks, design/06-accessibility.md §Kontras dan penanda status).
 */
export function OnboardingStep({
    number,
    testId,
    title,
    completed,
    children,
}: {
    number: number;
    testId: string;
    title: string;
    completed: boolean;
    children: ReactNode;
}) {
    const StatusIcon = completed ? CircleCheck : Circle;

    return (
        <li
            data-test={testId}
            className="flex gap-3 border-b border-rule py-6 first:pt-0 last:border-b-0 md:gap-4"
        >
            <span
                aria-hidden
                className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft text-sm font-semibold text-foreground tabular-nums"
            >
                {number}
            </span>
            <div className="min-w-0 flex-1 space-y-4">
                <div className="flex flex-col gap-1 md:flex-row md:items-center md:justify-between md:gap-4">
                    <h2 className="text-base font-semibold break-words">
                        {title}
                    </h2>
                    <p
                        data-test={`${testId}-status`}
                        className={cn(
                            'flex items-center gap-1.5 text-sm font-medium',
                            completed
                                ? 'text-success-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        <StatusIcon aria-hidden className="size-4 shrink-0" />
                        {completed ? 'Selesai' : 'Belum selesai'}
                    </p>
                </div>
                {children}
            </div>
        </li>
    );
}
