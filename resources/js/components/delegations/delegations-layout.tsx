import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { parseQuery } from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import {
    listViewQuery,
    readListView,
} from '@/components/data-table/list-view-switch';
import type { ListViewConfig } from '@/components/data-table/list-view-switch';
import {
    DELEGATION_VIEW_KEY,
    type DelegationsView,
} from '@/components/delegations/delegation-options';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { index } from '@/routes/staff/delegations';

/** Satu tab: tabel + paginasinya, kunci halaman dan cari daftar itu, dan angka pil perhatiannya (D-333). */
export type DelegationsTabSpec = {
    /** Isi tab: `DataTable` dengan prop `pagination` (baris atas, tabel, baris bawah). */
    table: ReactNode;
    /** Kunci halaman daftar ini: cari dan Reset hanya mengembalikan daftar ini ke halaman 1. */
    pageKey: string;
    /** Kunci URL kata cari daftar ini (`delegations_q`, `requests_q`, `my_delegations_q`, `my_requests_q`). */
    searchKey: string;
    searchPlaceholder: string;
    /** Angka pil (tidak ikut hasil cari); 0 = pil tidak dirender. */
    attention: number;
};

const VIEW_CONFIG: ListViewConfig<DelegationsView> = {
    key: DELEGATION_VIEW_KEY,
    first: 'delegasi',
    second: 'permintaan',
};

/** Tetap per tab: label, keterangan pil untuk nama aksesibel (pola `ariaLabelOf` menu), id kolom cari. */
const TABS = [
    {
        value: 'delegasi',
        label: 'Delegasi',
        attentionText: 'segera berakhir',
        searchId: 'delegation-search',
    },
    {
        value: 'permintaan',
        label: 'Permintaan',
        attentionText: 'menunggu',
        searchId: 'delegation-request-search',
    },
] as const;

/**
 * Pil perhatian di dalam pemicu tab (D-333, R6): merah (`destructive`), `aria-hidden` (angkanya ada di nama tab), statis di
 * kanan label dan naik ke sudut kanan atas (`self-start`). Di dalam pemicu, jadi area klik dan cincin fokus ikut mencakup pil;
 * label boleh bergeser saat pil muncul atau hilang (angka hanya berubah sesudah kunjungan server).
 */
function TabCountPill({ testId, count }: { testId: string; count: number }) {
    return (
        <span
            aria-hidden
            data-test={testId}
            className="inline-flex h-5 min-w-5 items-center justify-center self-start rounded-full bg-destructive px-1.5 text-xs font-medium text-primary-foreground tabular-nums"
        >
            {count}
        </span>
    );
}

/**
 * Kerangka `staff/delegations/index` untuk dokter dan asisten (D-333, mengganti dua kolom dan segmen ponsel D-332): header
 * (h1 ≥1024px + tombol utama) lalu dua tab bergaris Delegasi dan Permintaan di semua lebar layar. Tab dikendalikan URL
 * (`?tab=permintaan`; Delegasi tanpa kunci), sehingga tautan notifikasi dan menu tetap bekerja, dan pindah tab membawa cari,
 * halaman, per-page, dan urutan tiap tab. Tiap tab punya bar atas sendiri (`DataTableToolbar` membungkus tabelnya: "Baris per
 * halaman" dan Cari di baris atas tabel, D-331), kata cari sendiri, dan paginasinya sendiri. Tab menjadi judul seksi
 * (panel bernama oleh tabnya); target fokus cadangan = pemicu tab (D-87).
 */
export function DelegationsLayout({
    action,
    delegations,
    requests,
}: {
    action: ReactNode;
    delegations: DelegationsTabSpec;
    requests: DelegationsTabSpec;
}) {
    const { url, props } = usePage();
    const query = parseQuery(url);
    const view = readListView(query, VIEW_CONFIG);
    const specs = { delegasi: delegations, permintaan: requests };

    // Tab tujuan yang kunjungannya masih berjalan (state optimistis, R6): tab terpilih berpindah seketika dan dilepas saat
    // kunjungan itu selesai (hanya bila belum diganti pilihan yang lebih baru, sebab kunjungan yang dibatalkan juga memanggil
    // `onFinish`). `chosen` mencerminkan `pending` secara sinkron: Radix memanggil `onValueChange` dua kali dalam satu event
    // (mouseDown memanggil `focus()`, lalu `onFocus` memilih lagi sebelum render ulang), dan state saja belum terbaca saat itu.
    const [pending, setPending] = useState<DelegationsView | null>(null);
    const chosen = useRef<DelegationsView | null>(null);

    function select(value: string): void {
        const next = value as DelegationsView;

        if (next === (chosen.current ?? view)) {
            return;
        }

        chosen.current = next;
        setPending(next);
        router.get(index().url, listViewQuery(query, VIEW_CONFIG, next), {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                if (chosen.current === next) {
                    chosen.current = null;
                    setPending(null);
                }
            },
        });
    }

    return (
        <div className="space-y-6">
            <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                <h1 className="hidden text-2xl font-semibold lg:block">
                    Delegasi
                </h1>
                <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                    {action}
                </div>
            </header>

            <Tabs value={pending ?? view} onValueChange={select}>
                <TabsList aria-label="Daftar delegasi">
                    {TABS.map((tab) => {
                        const { attention } = specs[tab.value];
                        const testId = `delegations-tab-${tab.value}`;

                        return (
                            <TabsTrigger
                                key={tab.value}
                                value={tab.value}
                                data-test={testId}
                                aria-label={
                                    attention > 0
                                        ? `${tab.label}, ${attention} ${tab.attentionText}`
                                        : undefined
                                }
                            >
                                <span>{tab.label}</span>
                                {attention > 0 && (
                                    <TabCountPill
                                        testId={`${testId}-pill`}
                                        count={attention}
                                    />
                                )}
                            </TabsTrigger>
                        );
                    })}
                </TabsList>

                {TABS.map((tab) => {
                    const spec = specs[tab.value];

                    return (
                        <TabsContent key={tab.value} value={tab.value}>
                            <DataTableToolbar
                                url={index().url}
                                pageKeys={[spec.pageKey]}
                                search={{
                                    id: tab.searchId,
                                    name: spec.searchKey,
                                    label: 'Cari',
                                    placeholder: spec.searchPlaceholder,
                                    error: props.errors[spec.searchKey],
                                }}
                            >
                                {spec.table}
                            </DataTableToolbar>
                        </TabsContent>
                    );
                })}
            </Tabs>
        </div>
    );
}
