import { router, usePage } from '@inertiajs/react';
import { VIEW_KEY } from '@/components/assistants/assistant-options';
import type { AssistantsView } from '@/components/assistants/assistant-options';
import { parseQuery } from '@/components/data-table/data-table-query';
import type { Query } from '@/components/data-table/data-table-query';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { index } from '@/routes/staff/assistants';

/** Daftar yang berlaku menurut URL; nilai `tab` yang tidak dikenal = Asisten. */
export function readView(query: Query): AssistantsView {
    return query[VIEW_KEY] === 'undangan' ? 'undangan' : 'asisten';
}

/** Query setelah segmen berpindah: kunci `tab` hanya untuk Undangan, semua kunci lain (cari, urut, halaman) terbawa. */
export function viewQuery(query: Query, view: AssistantsView): Query {
    const rest = Object.fromEntries(
        Object.entries(query).filter(([key]) => key !== VIEW_KEY),
    );

    return view === 'undangan' ? { ...rest, [VIEW_KEY]: view } : rest;
}

const ITEM_CLASS =
    'flex-1 tabular-nums data-[state=on]:bg-tab-active data-[state=on]:font-semibold data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground';

/**
 * Segmen "Asisten (n) | Undangan (n)" di bawah bar cari, hanya di ponsel (<768px, D-330): memilih satu daftar yang tampil.
 * Pilihan dibaca dari URL (`?tab=undangan`) dan dikirim lewat `router.get` dengan semua kunci query lain terbawa, sehingga
 * bertahan saat pindah halaman tabel, mencari, dan Reset. `n` = `meta.total` masing-masing daftar (ikut hasil cari).
 */
export function AssistantsViewSwitch({
    assistantsTotal,
    invitesTotal,
}: {
    assistantsTotal: number;
    invitesTotal: number;
}) {
    const { url } = usePage();
    const query = parseQuery(url);
    const view = readView(query);

    function select(next: string): void {
        // Radix "single" mengirim '' saat item aktif ditekan lagi: pilihan tidak boleh kosong.
        if (next === '' || next === view) {
            return;
        }

        router.get(index().url, viewQuery(query, next as AssistantsView), {
            preserveState: true,
            preserveScroll: true,
        });
    }

    return (
        <ToggleGroup
            type="single"
            variant="outline"
            aria-label="Tampilkan daftar"
            data-test="assistants-view-switch"
            className="w-full md:hidden"
            value={view}
            onValueChange={select}
        >
            <ToggleGroupItem
                value="asisten"
                data-test="assistants-view-asisten"
                className={ITEM_CLASS}
            >
                Asisten ({assistantsTotal})
            </ToggleGroupItem>
            <ToggleGroupItem
                value="undangan"
                data-test="assistants-view-undangan"
                className={ITEM_CLASS}
            >
                Undangan ({invitesTotal})
            </ToggleGroupItem>
        </ToggleGroup>
    );
}
