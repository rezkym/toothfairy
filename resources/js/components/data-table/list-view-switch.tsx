import { router, usePage } from '@inertiajs/react';
import { parseQuery } from '@/components/data-table/data-table-query';
import type { Query } from '@/components/data-table/data-table-query';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

/** Dua daftar yang bergantian di ponsel: `first` = bawaan (tanpa kunci di URL), `second` = nilai kunci `key` (D-330, D-332). */
export type ListViewConfig<View extends string> = {
    key: string;
    first: View;
    second: View;
};

export type ListViewOption<View extends string> = {
    value: View;
    label: string;
    testId: string;
};

const ITEM_CLASS =
    'flex-1 tabular-nums data-[state=on]:bg-tab-active data-[state=on]:font-semibold data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground';

/** Daftar yang berlaku menurut URL; nilai kunci yang tidak dikenal = daftar pertama. */
export function readListView<View extends string>(
    query: Query,
    config: ListViewConfig<View>,
): View {
    return query[config.key] === config.second ? config.second : config.first;
}

/** Query setelah segmen berpindah: kunci hanya untuk daftar kedua, semua kunci lain (cari, urut, halaman) terbawa. */
export function listViewQuery<View extends string>(
    query: Query,
    config: ListViewConfig<View>,
    view: View,
): Query {
    const rest = Object.fromEntries(
        Object.entries(query).filter(([key]) => key !== config.key),
    );

    return view === config.second ? { ...rest, [config.key]: view } : rest;
}

/**
 * Segmen dua pilihan di bawah bar cari, hanya di ponsel (<768px): memilih satu daftar yang tampil. Pilihan dibaca dari URL
 * dan dikirim lewat `router.get` dengan semua kunci query lain terbawa, sehingga bertahan saat pindah halaman tabel, mencari,
 * dan Reset. Tanpa pengetahuan tentang halaman: komponen ini dipakai `staff/assistants` (D-330); `staff/delegations` (D-333) hanya memakai `readListView` dan `listViewQuery`.
 */
export function ListViewSwitch<View extends string>({
    url,
    config,
    options,
    testId,
}: {
    url: string;
    config: ListViewConfig<View>;
    options: [ListViewOption<View>, ListViewOption<View>];
    testId: string;
}) {
    const page = usePage();
    const query = parseQuery(page.url);
    const view = readListView(query, config);

    function select(next: string): void {
        // Radix "single" mengirim '' saat item aktif ditekan lagi: pilihan tidak boleh kosong.
        if (next === '' || next === view) {
            return;
        }

        router.get(url, listViewQuery(query, config, next as View), {
            preserveState: true,
            preserveScroll: true,
        });
    }

    return (
        <ToggleGroup
            type="single"
            variant="outline"
            aria-label="Tampilkan daftar"
            data-test={testId}
            className="w-full md:hidden"
            value={view}
            onValueChange={select}
        >
            {options.map((option) => (
                <ToggleGroupItem
                    key={option.value}
                    value={option.value}
                    data-test={option.testId}
                    className={ITEM_CLASS}
                >
                    {option.label}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}
