import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SearchField } from '@/components/search-field';
import { Pagination } from '@/components/ui/pagination';
import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';

/** Paginator Resource Laravel yang dikirim controller (`{data, links, meta}`) untuk daftar admin berpaginasi [D-255]. */
export type PaginatedRows<Row> = {
    data: Row[];
    links: PaginationLinks;
    meta: PaginationMeta;
};

/** `filters` daftar yang bisa dicari: `q` yang sedang berlaku, `null` bila belum mencari [D-255]. */
export type SearchFilter = { q: string | null };

/** Panjang kata kunci mengikuti `SearchListRequest` (max 100). */
const SEARCH_MAX_LENGTH = 100;

type AdminListSectionProps = {
    /** Awalan `data-test` total dan kalimat kosong, mis. `branch` → `branch-count`, `branch-empty`. */
    id: string;
    /** Kata benda pada total dan kalimat tidak cocok, mis. "cabang". */
    noun: string;
    search: { label: string; placeholder: string };
    /** Alamat halaman daftar; pencarian dikirim ke sini sebagai `?q=`. */
    url: string;
    q: string | null;
    meta: PaginationMeta;
    links: PaginationLinks;
    isEmpty: boolean;
    /** Kalimat saat daftar kosong dan belum mencari. */
    emptyText: string;
    paginationLabel: string;
    children: ReactNode;
};

/**
 * Kerangka daftar admin berpaginasi dan bisa dicari (D-255, design/04 §7.1, §10): kolom cari `q`, total di atas daftar,
 * isi (tabel) atau satu kalimat kosong, lalu paginasi server. Tabelnya diberikan pemanggil sebagai `children`.
 */
export function AdminListSection({
    id,
    noun,
    search,
    url,
    q,
    meta,
    links,
    isEmpty,
    emptyText,
    paginationLabel,
    children,
}: AdminListSectionProps) {
    const { errors } = usePage().props;

    return (
        <>
            <SearchField
                id={`${id}-search`}
                label={search.label}
                placeholder={search.placeholder}
                url={url}
                value={q}
                maxLength={SEARCH_MAX_LENGTH}
                error={errors.q}
            />

            <section className="space-y-3">
                <p
                    data-test={`${id}-count`}
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    {meta.total} {noun}
                </p>

                {isEmpty ? (
                    <p
                        data-test={`${id}-empty`}
                        className="text-muted-foreground"
                    >
                        {q === null
                            ? emptyText
                            : `Tidak ada ${noun} yang cocok. Periksa kata kunci.`}
                    </p>
                ) : (
                    children
                )}

                <Pagination label={paginationLabel} meta={meta} links={links} />
            </section>
        </>
    );
}
