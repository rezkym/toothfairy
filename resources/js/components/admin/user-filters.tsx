import { router } from '@inertiajs/react';
import { usersUrl } from '@/components/admin/user-options';
import type {
    RoleOption,
    UserFilterValues,
} from '@/components/admin/user-options';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { SearchField } from '@/components/search-field';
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

/** Panjang kata kunci mengikuti `IndexUserRequest` (max 100). */
const SEARCH_MAX_LENGTH = 100;

/**
 * Bar cari + filter role `admin/users` (design/06 §5, D-214 a, D-255). Cari memakai `SearchField` bersama (parameter `q`,
 * tombol/Enter tanpa debounce, kembali ke halaman 1); filter role berlaku langsung dan membawa kata kunci yang sedang berlaku.
 * Select ditaruh di luar `<form>` agar tidak ikut terkirim.
 */
export function UserFilters({
    filters,
    roleOptions,
}: {
    filters: UserFilterValues;
    roleOptions: RoleOption[];
}) {
    return (
        <div className="flex flex-col gap-4 md:flex-row md:items-end">
            <div className="md:max-w-180 md:flex-1">
                <SearchField
                    id="user-search"
                    label="Cari pengguna"
                    placeholder="Nama atau nomor HP"
                    url={index.url()}
                    value={filters.q}
                    params={filters.role ? { role: filters.role } : {}}
                    maxLength={SEARCH_MAX_LENGTH}
                />
            </div>

            <div className="grid gap-2 md:w-48">
                <Label htmlFor="user-role-filter">Role</Label>
                <Select
                    value={filters.role ?? ALL}
                    onValueChange={(next) =>
                        router.get(
                            usersUrl({
                                q: filters.q,
                                role: next === ALL ? null : next,
                            }),
                            {},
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
                        {roleOptions.map((role) => (
                            <SelectItem
                                key={role.name}
                                value={role.name}
                                className={SELECT_ITEM}
                            >
                                {role.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}
