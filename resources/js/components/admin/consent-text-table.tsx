import { Link, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format-date';
import { show } from '@/routes/admin/consent-texts';

/** Bentuk `ConsentTextResource` (03-system-design §2.2, D-216): tanpa `body`. */
export type ConsentTextRow = {
    id: number;
    consent_type: string;
    version: number;
    title: string;
    is_active: boolean;
    published_at: string | null;
    created_at: string;
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';

/**
 * Tujuan "Buat versi baru" (D-216 a): versi aktif; bila tidak ada, versi pertama daftar (terbesar); daftar kosong = tidak
 * ada tujuan.
 */
export function newVersionTarget(
    texts: ConsentTextRow[],
): ConsentTextRow | null {
    return texts.find((text) => text.is_active) ?? texts[0] ?? null;
}

/**
 * Daftar versi teks persetujuan (design/06 §5, teks D-217 a): Versi, Judul, Dibuat, Diterbitkan (tanggal + jam zona klinik,
 * "—" bila belum pernah diterbitkan), Status (badge Aktif/Nonaktif) dan "Buka". Urutan baris = urutan server (versi terbesar
 * dulu). Ponsel menjadi daftar (design/03 §6): baris 1 versi + judul + status + "Buka", baris 2-3 tanggal berlabel.
 */
export function ConsentTextTable({ texts }: { texts: ConsentTextRow[] }) {
    const { clinicTimezone } = usePage().props;

    if (texts.length === 0) {
        return (
            <p className="text-muted-foreground">
                Belum ada versi teks persetujuan.
            </p>
        );
    }

    return (
        <table
            data-test="consent-text-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Versi</th>
                    <th className={HEAD}>Judul</th>
                    <th className={HEAD}>Dibuat</th>
                    <th className={HEAD}>Diterbitkan</th>
                    <th className={HEAD}>Status</th>
                    <th className={HEAD}>
                        <span className="sr-only">Aksi</span>
                    </th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {texts.map((text) => (
                    <tr
                        key={text.id}
                        data-test={`consent-text-${text.id}`}
                        className="grid min-h-16 grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
                    >
                        <td
                            className={`col-start-1 row-start-1 text-base font-semibold whitespace-nowrap tabular-nums md:text-sm md:font-medium ${CELL}`}
                        >
                            Versi {text.version}
                        </td>
                        <td
                            className={`col-start-2 row-start-1 min-w-0 text-base break-words md:text-sm ${CELL}`}
                        >
                            {text.title}
                        </td>
                        <td
                            className={`col-span-2 col-start-1 row-start-2 text-muted-foreground tabular-nums md:whitespace-nowrap ${CELL}`}
                        >
                            <span className="md:hidden">Dibuat: </span>
                            {formatDateTime(text.created_at, clinicTimezone)}
                        </td>
                        <td
                            className={`col-span-2 col-start-1 row-start-3 text-muted-foreground tabular-nums md:whitespace-nowrap ${CELL}`}
                        >
                            <span className="md:hidden">Diterbitkan: </span>
                            {text.published_at ? (
                                formatDateTime(
                                    text.published_at,
                                    clinicTimezone,
                                )
                            ) : (
                                <span className="text-muted-foreground">—</span>
                            )}
                        </td>
                        <td className={`col-start-3 row-start-1 ${CELL}`}>
                            <Badge
                                tone={text.is_active ? 'success' : 'neutral'}
                            >
                                {text.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </td>
                        <td
                            className={`col-start-3 row-span-2 row-start-2 self-center justify-self-end md:text-right ${CELL}`}
                        >
                            <Button
                                asChild
                                variant="ghost"
                                className="h-11 md:h-8"
                            >
                                <Link
                                    href={show.url(text.id)}
                                    aria-label={`Buka versi ${text.version}`}
                                    data-test={`open-consent-text-${text.id}`}
                                >
                                    Buka
                                </Link>
                            </Button>
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
