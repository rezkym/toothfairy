import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { SearchFilter } from '@/components/admin/admin-list-section';
import type { Paginated } from '@/components/paginated';
import { ConsentTextTable } from '@/components/admin/consent-text-table';
import type { ConsentTextRow } from '@/components/admin/consent-text-table';
import { Button } from '@/components/ui/button';
import { index, show } from '@/routes/admin/consent-texts';

/**
 * Props kontrak D-216 (domains/11-admin-settings/backend.md §5, D-255): daftar berpaginasi server dan bisa dicari (`q`); `new_version_target_id`
 * dihitung server (versi aktif, bila tidak ada versi terbesar) karena versi aktif bisa berada di halaman lain; `consentTypes`
 * belum dipakai (kini satu jenis).
 */
type Props = {
    consentTexts: Paginated<ConsentTextRow>;
    filters: SearchFilter;
    new_version_target_id: number | null;
    consentTypes: { value: string; label: string }[];
};

/**
 * `admin/consent-texts/index` (domains/11-admin-settings/ui.md §2, OPS-09; teks D-217): daftar versi teks persetujuan, urut versi terbesar dulu,
 * dengan tombol utama "Buat versi baru" menuju versi aktif (editor di halaman detail, tanpa halaman create terpisah).
 */
export default function ConsentTextsIndex({
    consentTexts,
    filters,
    new_version_target_id: newVersionTargetId,
}: Props) {
    return (
        <>
            <Head title="Teks persetujuan" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Teks persetujuan
                    </h1>
                    {newVersionTargetId !== null && (
                        <Button
                            asChild
                            className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                        >
                            <Link
                                href={show.url(newVersionTargetId)}
                                data-test="new-consent-text-button"
                            >
                                <Plus aria-hidden />
                                Buat versi baru
                            </Link>
                        </Button>
                    )}
                </header>

                <p className="max-w-prose text-muted-foreground">
                    Hanya satu versi yang aktif. Versi yang sudah tersimpan
                    tidak dapat diubah; perubahan disimpan sebagai versi baru.
                </p>

                <ConsentTextTable texts={consentTexts} q={filters.q} />
            </div>
        </>
    );
}

ConsentTextsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Teks persetujuan',
            href: index(),
        },
    ],
};
