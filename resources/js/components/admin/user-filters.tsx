import { router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { RoleOption } from '@/components/admin/user-options';
import { DataTableFilterSelect } from '@/components/data-table/data-table-filter-select';
import {
    DEFAULT_QUERY_KEYS,
    filterQuery,
    parseQuery,
} from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import { index } from '@/routes/admin/users';

const ROLE_KEY = 'role';

/** Kunci query filter halaman ini; dikosongkan tombol "Reset" `DataTableToolbar` bersama kata cari. */
const USER_FILTER_KEYS = [ROLE_KEY];

/**
 * Bar atas `admin/users` (domains/02-access-organization/ui.md §2.3, D-214 a, D-255): kolom cari otomatis `q` (jeda lalu kirim, Enter langsung, tanpa
 * tombol "Cari"), filter "Role" berlabel di dalam pemicu ("Role: Semua") yang berlaku langsung, dan "Reset" bila cari atau
 * role aktif. Role membawa kata cari dan jumlah baris yang sedang berlaku dari URL; halaman kembali ke 1.
 */
export function UserFilters({
    role,
    roleOptions,
    children,
}: {
    role: string | null;
    roleOptions: RoleOption[];
    /** Tabel berpaginasi pengguna: kolom cari tampil di baris atasnya (D-331); tanpa children kolom cari di baris sendiri. */
    children?: ReactNode;
}) {
    const { url } = usePage();

    return (
        <DataTableToolbar
            url={index.url()}
            data-test="user-filters"
            search={{
                id: 'user-search',
                label: 'Cari pengguna',
                placeholder: 'Nama atau nomor HP',
            }}
            filterKeys={USER_FILTER_KEYS}
            filters={
                <DataTableFilterSelect
                    id="user-role-filter"
                    data-test="user-filter-role"
                    label="Role"
                    allLabel="Semua role"
                    value={role}
                    options={roleOptions.map((roleOption) => ({
                        value: roleOption.name,
                        label: roleOption.label,
                    }))}
                    onChange={(next) =>
                        router.get(
                            index.url(),
                            filterQuery(
                                parseQuery(url),
                                [DEFAULT_QUERY_KEYS.page],
                                ROLE_KEY,
                                next,
                            ),
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                />
            }
        >
            {children}
        </DataTableToolbar>
    );
}
