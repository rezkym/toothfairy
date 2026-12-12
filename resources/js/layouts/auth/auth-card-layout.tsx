import { Link, usePage } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';
import { Card } from '@/components/ui/card';

/**
 * Kerangka auth (design/03-layout-navigation.md §Kerangka auth, D-47 butir 4, D-278 butir 3): merek teks satu nama klinik di atas kartu putih maks 440px
 * di tengah layar berlatar `bg-app`. Kartu tanpa bayangan; padding 20px (ponsel 16px), gutter layar 16px.
 */
export default function AuthCardLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div
            data-test="auth-shell"
            className="flex min-h-svh flex-col items-center justify-center bg-app p-4"
        >
            <div className="flex w-full max-w-110 flex-col gap-6">
                <Link
                    href={home()}
                    data-test="auth-brand"
                    className="flex min-h-11 items-center self-center rounded-lg text-center outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:min-h-10"
                >
                    <span className="text-base font-semibold text-foreground">
                        {name}
                    </span>
                </Link>

                <Card data-test="auth-card" className="gap-6">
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
                </Card>
            </div>
        </div>
    );
}
