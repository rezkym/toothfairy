import { router, usePage } from '@inertiajs/react';
import type { RoleOption } from '@/components/admin/user-options';
import {
    DEFAULT_QUERY_KEYS,
    filterQuery,
    parseQuery,
} from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index } from '@/routes/admin/users';

/** Radix Select tidak menerima nilai kosong: "Semua role" memakai sentinel yang dibuang dari query. */
const ALL = 'all';
const ROLE_KEY = 'role';

/**
 * Bar cari + filter role `admin/users` (design/06 §5, D-214 a, D-255). Cari memakai `DataTableToolbar` (cari otomatis setelah
 * jeda, Enter langsung, tanpa tombol "Cari"; `role` dan jumlah baris terbawa dari URL); filter role berlaku langsung dan
 * membawa kata cari dan jumlah baris yang sedang berlaku, halaman kembali ke 1. Select ditaruh di luar `<form>` agar tidak
 * ikut terkirim.
 */
export function UserFilters({
    role,
    roleOptions,
}: {
    role: string | null;
    roleOptions: RoleOption[];
}) {
    const { url } = usePage();

    return (
        <div className="flex flex-col gap-4 md:flex-row md:items-end">
            <div className="md:max-w-180 md:flex-1">
                <DataTableToolbar
                    url={index.url()}
                    search={{
                        id: 'user-search',
                        label: 'Cari pengguna',
                        placeholder: 'Nama atau nomor HP',
                    }}
                />
            </div>

            <div className="grid gap-2 md:w-48">
                <Label htmlFor="user-role-filter">Role</Label>
                <Select
                    value={role ?? ALL}
                    onValueChange={(next) =>
                        router.get(
                            index.url(),
                            filterQuery(
                                parseQuery(url),
                                [DEFAULT_QUERY_KEYS.page],
                                ROLE_KEY,
                                next === ALL ? null : next,
                            ),
                            { preserveScroll: true, preserveState: true },
                        )
                    }
                >
                    <SelectTrigger
                        id="user-role-filter"
                        className={SELECT_TRIGGER}
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ALL} className={SELECT_ITEM}>
                            Semua role
                        </SelectItem>
                        {roleOptions.map((roleOption) => (
                            <SelectItem
                                key={roleOption.name}
                                value={roleOption.name}
                                className={SELECT_ITEM}
                            >
                                {roleOption.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}
