import { Link } from '@inertiajs/react';
import { auditLogUrl } from '@/components/admin/audit-log-options';
import type {
    AuditLogFilterValues,
    AuditLogPaginationMeta,
} from '@/components/admin/audit-log-options';
import { Button } from '@/components/ui/button';

/** Tombol paginasi outline; tanpa tautan = nonaktif (pola `UserPagination`, D-214). */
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
 * Paginasi di bawah daftar audit log (design/04 §7.1, D-219 a): rentang "1–20 dari 32 catatan" + "Sebelumnya"/"Berikutnya";
 * hanya bila lebih dari satu halaman. Tautan membawa filter yang berlaku.
 */
export function AuditLogPagination({
    pagination,
    filters,
}: {
    pagination: AuditLogPaginationMeta;
    filters: AuditLogFilterValues;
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
            data-test="audit-log-pagination"
            aria-label="Halaman daftar audit log"
            className="flex flex-col gap-3 pt-2 md:flex-row md:items-center md:justify-between"
        >
            <p
                data-test="audit-log-range"
                className="text-sm text-muted-foreground tabular-nums"
            >
                {from}–{to} dari {total} catatan
            </p>
            <div className="flex gap-2">
                <PageLink
                    href={page > 1 ? auditLogUrl(filters, page - 1) : null}
                    testId="audit-log-prev"
                >
                    Sebelumnya
                </PageLink>
                <PageLink
                    href={
                        page < lastPage ? auditLogUrl(filters, page + 1) : null
                    }
                    testId="audit-log-next"
                >
                    Berikutnya
                </PageLink>
            </div>
        </nav>
    );
}
