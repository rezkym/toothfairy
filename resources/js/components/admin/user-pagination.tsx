import { Link } from '@inertiajs/react';
import { usersUrl } from '@/components/admin/user-options';
import type {
    UserFilterValues,
    UserPaginationMeta,
} from '@/components/admin/user-options';
import { Button } from '@/components/ui/button';

/** Tombol paginasi outline; tanpa tautan = nonaktif (pola `ChangeRequestPagination`, D-177). */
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

/**
 * Paginasi di bawah daftar (design/04 §7.1, D-214 a): rentang "1–20 dari 32 pengguna" + "Sebelumnya"/"Berikutnya";
 * hanya bila lebih dari satu halaman. Tautan membawa `search` dan `role` yang berlaku.
 */
export function UserPagination({
    pagination,
    filters,
}: {
    pagination: UserPaginationMeta;
    filters: UserFilterValues;
}) {
    const {
        current_page: page,
        last_page: lastPage,
        from,
        to,
        total,
    } = pagination;

    if (lastPage <= 1 || from === null || to === null) {
        return null;
    }

    return (
        <nav
            data-test="user-pagination"
            aria-label="Halaman daftar pengguna"
            className="flex flex-col gap-3 pt-2 md:flex-row md:items-center md:justify-between"
        >
            <p
                data-test="user-range"
                className="text-sm text-muted-foreground tabular-nums"
            >
                {from}–{to} dari {total} pengguna
            </p>
            <div className="flex gap-2">
                <PageLink
                    href={page > 1 ? usersUrl(filters, page - 1) : null}
                    testId="user-prev"
                >
                    Sebelumnya
                </PageLink>
                <PageLink
                    href={page < lastPage ? usersUrl(filters, page + 1) : null}
                    testId="user-next"
                >
                    Berikutnya
                </PageLink>
            </div>
        </nav>
    );
}
