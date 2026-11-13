import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { usersUrl } from '@/components/admin/user-options';
import type {
    RoleOption,
    UserFilterValues,
} from '@/components/admin/user-options';
import { CONTROL_SIZE } from '@/components/form-sheet';
import {
    SELECT_ITEM,
    SELECT_TRIGGER,
} from '@/components/schedules/practice-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

/** Radix Select tidak menerima nilai kosong: "Semua role" memakai sentinel yang dibuang dari query. */
const ALL = 'all';

/**
 * Bar cari + filter role `admin/users` (design/06 §5, D-214 a). Cari lewat tombol/Enter tanpa debounce (pola
 * `staff/patients/index`, D-129 2b); filter role berlaku langsung dan membawa kata kunci di kolom. Keduanya kembali ke
 * halaman 1 (`usersUrl` tanpa `page`). Select ditaruh di luar `<form>` agar tidak ikut terkirim.
 */
export function UserFilters({
    filters,
    roleOptions,
}: {
    filters: UserFilterValues;
    roleOptions: RoleOption[];
}) {
    const [query, setQuery] = useState(filters.search ?? '');
    const [processing, setProcessing] = useState(false);

    function apply(next: UserFilterValues): void {
        router.get(
            usersUrl(next),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function search(event: FormEvent): void {
        event.preventDefault();
        apply({ search: query, role: filters.role });
    }

    return (
        <div className="flex flex-col gap-4 md:flex-row md:items-end">
            <form
                role="search"
                className="grid gap-2 md:max-w-180 md:flex-1"
                onSubmit={search}
            >
                <Label htmlFor="user-search">Cari pengguna</Label>
                <div className="flex gap-2">
                    <Input
                        id="user-search"
                        type="search"
                        autoComplete="off"
                        placeholder="Nama atau nomor HP"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        className={`${CONTROL_SIZE} min-w-0 flex-1 bg-card`}
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        data-test="user-search-submit"
                        disabled={processing}
                        className={CONTROL_SIZE}
                    >
                        {processing && <Spinner />}
                        Cari
                    </Button>
                </div>
            </form>

            <div className="grid gap-2 md:w-48">
                <Label htmlFor="user-role-filter">Role</Label>
                <Select
                    value={filters.role ?? ALL}
                    onValueChange={(next) =>
                        apply({
                            search: query,
                            role: next === ALL ? null : next,
                        })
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
