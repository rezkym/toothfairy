import { Link } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/**
 * Kerangka auth (design/06 §1, D-47 butir 4): merek teks D-46 di atas kartu putih maks 440px
 * di tengah layar mint. Kartu tanpa bayangan; padding 20px (ponsel 16px), gutter layar 16px.
 */
export default function AuthCardLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div
            data-test="auth-shell"
            className="flex min-h-svh flex-col items-center justify-center bg-background p-4"
        >
            <div className="flex w-full max-w-110 flex-col gap-6">
                <Link
                    href={home()}
                    data-test="auth-brand"
                    className="flex flex-col items-center self-center rounded-lg text-center outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                >
                    <span className="text-base font-semibold text-foreground">
                        Poli Gigi
                    </span>
                    <span className="text-xs font-medium text-muted-foreground">
                        Klinik Dr. Edrizal Anis
                    </span>
                </Link>

                <div
                    data-test="auth-card"
                    className="flex flex-col gap-6 rounded-2xl border border-border bg-card p-4 md:p-5"
                >
                    <div className="flex flex-col gap-2 text-center">
                        <h1 className="text-xl font-semibold md:text-2xl">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
