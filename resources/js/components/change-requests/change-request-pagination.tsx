import { Link } from '@inertiajs/react';

import { changeRequestRangeText } from '@/components/change-requests/change-request-options';
import type { ChangeRequestPaginator } from '@/components/change-requests/change-request-options';
import { Button } from '@/components/ui/button';

/**
 * Tombol paginasi outline; tanpa tautan = nonaktif. Salinan lokal `PageLink` halaman persetujuan (D-122 butir 4) agar
 * halaman itu tidak disentuh; kandidat ekstrak bersama nanti (D-177 f).
 */
function PageLink({
    href,
    testId,
    children,
}: {
    href: string | null;
    testId: string;
    children: string;
}) {
    if (href === null) {
        return (
            <Button
                type="button"
                variant="outline"
                disabled
                aria-disabled="true"
                data-test={testId}
                className="h-11 flex-1 md:h-10 md:flex-none"
            >
                {children}
            </Button>
        );
    }

    return (
        <Button
            asChild
            variant="outline"
            className="h-11 flex-1 md:h-10 md:flex-none"
        >
            <Link href={href} preserveScroll data-test={testId}>
                {children}
            </Link>
        </Button>
    );
}

/** Paginasi di bawah tabel (design/04 §7.1): rentang "1–20 dari 21" + "Sebelumnya"/"Berikutnya"; hanya bila >1 halaman. */
export function ChangeRequestPagination({
    meta,
    links,
}: Pick<ChangeRequestPaginator, 'meta' | 'links'>) {
    if (meta.last_page <= 1 || meta.from === null || meta.to === null) {
        return null;
    }

    return (
        <nav
            data-test="change-request-pagination"
            aria-label="Halaman daftar permintaan perubahan"
            className="flex flex-col gap-3 pt-2 md:flex-row md:items-center md:justify-between"
        >
            <p
                data-test="change-request-range"
                className="text-sm text-muted-foreground tabular-nums"
            >
                {changeRequestRangeText(meta.from, meta.to, meta.total)}
            </p>
            <div className="flex gap-2">
                <PageLink href={links.prev} testId="change-request-prev">
                    Sebelumnya
                </PageLink>
                <PageLink href={links.next} testId="change-request-next">
                    Berikutnya
                </PageLink>
            </div>
        </nav>
    );
}
