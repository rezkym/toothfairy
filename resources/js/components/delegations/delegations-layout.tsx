import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { parseQuery } from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import {
    DelegationsViewSwitch,
    readDelegationsView,
} from '@/components/delegations/delegations-view-switch';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/delegations';

/**
 * Kerangka `staff/delegations/index` untuk dokter dan asisten (D-332, pola D-330): header (h1 + tombol utama) dan satu bar cari
 * di atas, selebar halaman; mulai 768px Delegasi (kiri) dan Permintaan (kanan) berdampingan sama lebar, tiap kolom dengan
 * judul, tabel, dan paginasinya sendiri (bentuk tabel mengikuti lebar kolom, layout container). Di ponsel satu daftar sekali
 * waktu lewat segmen di bawah bar cari (`?tab=permintaan`); judul seksi hanya untuk pembaca layar dan target fokus (D-87).
 */
export function DelegationsLayout({
    action,
    searchPlaceholder,
    pageKeys,
    delegationsTotal,
    requestsTotal,
    delegations,
    requests,
}: {
    action: ReactNode;
    searchPlaceholder: string;
    pageKeys: string[];
    delegationsTotal: number;
    requestsTotal: number;
    delegations: ReactNode;
    requests: ReactNode;
}) {
    const { url, props } = usePage();
    const view = readDelegationsView(parseQuery(url));

    return (
        <div className="space-y-8">
            <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                <h1 className="hidden text-2xl font-semibold lg:block">
                    Delegasi
                </h1>
                <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                    {action}
                </div>
            </header>

            <DataTableToolbar
                url={index().url}
                pageKeys={pageKeys}
                search={{
                    id: 'delegation-search',
                    label: 'Cari',
                    placeholder: searchPlaceholder,
                    error: props.errors.q,
                }}
            />

            <DelegationsViewSwitch
                delegationsTotal={delegationsTotal}
                requestsTotal={requestsTotal}
            />

            <div className="grid gap-y-8 md:grid-cols-2 md:items-start md:gap-x-4">
                <section
                    className={cn(
                        'min-w-0 space-y-3',
                        view !== 'delegasi' && 'hidden md:block',
                    )}
                    aria-labelledby="delegations-h"
                >
                    <h2
                        id="delegations-h"
                        tabIndex={-1}
                        data-test="delegations-heading"
                        className="text-lg font-semibold outline-none max-md:sr-only"
                    >
                        Delegasi
                    </h2>
                    {delegations}
                </section>

                <section
                    className={cn(
                        'min-w-0 space-y-3',
                        view !== 'permintaan' && 'hidden md:block',
                    )}
                    aria-labelledby="delegation-requests-h"
                >
                    <h2
                        id="delegation-requests-h"
                        tabIndex={-1}
                        data-test="delegation-requests-heading"
                        className="text-lg font-semibold outline-none max-md:sr-only"
                    >
                        Permintaan
                    </h2>
                    {requests}
                </section>
            </div>
        </div>
    );
}
