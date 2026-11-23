import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SearchField } from '@/components/search-field';
import { Pagination } from '@/components/ui/pagination';
import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';

/** `filters` daftar yang bisa dicari: `q` yang sedang berlaku, `null` bila belum mencari [D-255]. */
export type SearchFilter = { q: string | null };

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
    /** Kalimat saat daftar kosong dan belum mencari. */
    emptyText: string;
    paginationLabel: string;
    /** Menerima kalimat kosong halaman untuk dipasang tabel di `TableEmpty` (D-273). */
    children: (emptyState: ReactNode) => ReactNode;
};

/**
 * Kerangka daftar admin berpaginasi dan bisa dicari (D-255, design/04 §7.1, §10): kolom cari `q`, total di atas daftar,
 * tabel, lalu paginasi server. Tabel tidak hilang saat kosong (D-273): pemanggil menerima kalimat kosong halaman
 * ("Belum ada …" atau "Tidak ada … yang cocok") lewat `children` dan memberikannya ke tabelnya.
 */
export function AdminListSection({
    id,
    noun,
    search,
    url,
    q,
    meta,
    links,
    emptyText,
    paginationLabel,
    children,
}: AdminListSectionProps) {
    const { errors } = usePage().props;
    const emptyState = (
        <p data-test={`${id}-empty`}>
            {q === null
                ? emptyText
                : `Tidak ada ${noun} yang cocok. Periksa kata kunci.`}
        </p>
    );

    return (
        <>
            <SearchField
                id={`${id}-search`}
                label={search.label}
                placeholder={search.placeholder}
                url={url}
                value={q}
                error={errors.q}
            />

            <section className="space-y-3">
                <p
                    data-test={`${id}-count`}
                    className="text-sm text-muted-foreground tabular-nums"
                >
                    {meta.total} {noun}
                </p>

                {children(emptyState)}

                <Pagination label={paginationLabel} meta={meta} links={links} />
            </section>
        </>
    );
}
