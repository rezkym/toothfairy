import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type {
    AdminUser,
    PermissionOption,
    RoleOption,
} from '@/components/admin/user-options';
import {
    errorProps,
    FocusFirstError,
    FormSheet,
    SheetActions,
} from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { update } from '@/routes/admin/users/access';

/** `id` elemen sekaligus kunci galat, urut seperti tampilan (design/04 §2.1: fokus ke galat pertama). */
const FIELDS = ['roles', 'permissions'];

/** Galat kunci itu sendiri atau item arraynya (`roles.0`, `permissions.3`) dari server (D-213 g). */
function firstError(errors: Errors, name: string): string | undefined {
    return (
        errors[name] ??
        Object.entries(errors).find(([key]) => key.startsWith(`${name}.`))?.[1]
    );
}

function toggle(current: string[], value: string, checked: boolean): string[] {
    return checked
        ? [...current, value]
        : current.filter((item) => item !== value);
}

/** Satu baris kotak centang + label; label tetap terbaca saat kotak terkunci (design/04 §1 "nonaktif"). */
function OptionRow({
    id,
    testId,
    label,
    checked,
    disabled = false,
    errors,
    group,
    onChange,
}: {
    id: string;
    testId: string;
    label: string;
    checked: boolean;
    disabled?: boolean;
    errors: Errors;
    group: string;
    onChange: (checked: boolean) => void;
}) {
    return (
        <div className="flex min-h-11 items-center gap-3">
            <Checkbox
                id={id}
                checked={checked}
                disabled={disabled}
                onCheckedChange={(state) => onChange(state === true)}
                data-test={testId}
                // Terkunci tetap terbaca (design/04 §1 "nonaktif"): isi abu token penuh, bukan opacity 50%.
                className={cn(
                    'size-5',
                    disabled &&
                        'disabled:opacity-100 data-[state=checked]:border-muted-foreground data-[state=checked]:bg-muted-foreground',
                )}
                {...errorProps(errors, group)}
            />
            <Label
                htmlFor={id}
                className="flex min-h-11 flex-1 items-center text-base break-words peer-disabled:opacity-100"
            >
                {label}
            </Label>
        </div>
    );
}

function AccessForm({
    user,
    roleOptions,
    permissionOptions,
    onOpenChange,
}: {
    user: AdminUser;
    roleOptions: RoleOption[];
    permissionOptions: PermissionOption[];
    onOpenChange: (open: boolean) => void;
}) {
    const ownedRoles = user.roles.map((role) => role.name);
    // Dokter/pasien yang dimiliki tampil terkunci; yang tidak dimiliki disembunyikan (D-214 c).
    const shownRoles = roleOptions.filter(
        (role) => role.assignable || ownedRoles.includes(role.name),
    );
    const hasLockedRole = shownRoles.some((role) => !role.assignable);
    const firstAssignable = shownRoles.find((role) => role.assignable)?.name;
    const [roles, setRoles] = useState(() =>
        roleOptions
            .filter((role) => role.assignable && ownedRoles.includes(role.name))
            .map((role) => role.name),
    );
    // Izin langsung di luar 13 opsi tidak disentuh server, jadi tidak dikirim.
    const [permissions, setPermissions] = useState(() =>
        permissionOptions
            .filter((permission) => user.permissions.includes(permission.name))
            .map((permission) => permission.name),
    );
    const [processing, setProcessing] = useState(false);
    // Disimpan sudah dipetakan agar objeknya stabil antar-render (FocusFirstError hanya bereaksi pada galat baru).
    const [errors, setErrors] = useState<Errors>({});

    function submit(event: FormEvent) {
        event.preventDefault();
        router.put(
            update.url(user.id),
            {
                // Kedua key selalu hadir walau kosong (D-213); urut seperti opsi server.
                roles: roleOptions
                    .map((role) => role.name)
                    .filter((name) => roles.includes(name)),
                permissions: permissionOptions
                    .map((permission) => permission.name)
                    .filter((name) => permissions.includes(name)),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-213).
                onSuccess: () => onOpenChange(false),
                onError: (received) =>
                    setErrors({
                        roles: firstError(received, 'roles'),
                        permissions: firstError(received, 'permissions'),
                    }),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <form
            onSubmit={submit}
            noValidate
            className="flex min-h-0 flex-1 flex-col"
        >
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <div className="flex flex-1 flex-col gap-6 overflow-y-auto px-4 pb-6 md:px-6">
                <fieldset className="grid gap-1">
                    <legend className="mb-2 text-sm leading-none font-medium">
                        Role
                    </legend>
                    {shownRoles.map((role) => (
                        <OptionRow
                            key={role.name}
                            // Kotak assignable pertama ber-id `roles` agar fokus galat mendarat di sana (pola doctor-sheet).
                            id={
                                role.name === firstAssignable
                                    ? 'roles'
                                    : `role-${role.name}`
                            }
                            testId={`role-option-${role.name}`}
                            label={role.label}
                            checked={
                                role.assignable
                                    ? roles.includes(role.name)
                                    : true
                            }
                            disabled={!role.assignable}
                            errors={errors}
                            group="roles"
                            onChange={(checked) =>
                                setRoles((current) =>
                                    toggle(current, role.name, checked),
                                )
                            }
                        />
                    ))}
                    {hasLockedRole && (
                        <p
                            id="roles-help"
                            className="text-sm text-muted-foreground"
                        >
                            Role Dokter dan Pasien tidak dapat diubah dari
                            halaman ini.
                        </p>
                    )}
                    <InputError id="roles-error" message={errors.roles} />
                </fieldset>

                <fieldset className="grid gap-1">
                    <legend className="mb-1 text-sm leading-none font-medium">
                        Izin tambahan
                    </legend>
                    <p
                        id="permissions-help"
                        className="mb-1 text-sm text-muted-foreground"
                    >
                        Izin di luar izin bawaan role. Izin klinis tidak dapat
                        diberikan dari halaman ini.
                    </p>
                    {permissionOptions.map((permission, index) => (
                        <OptionRow
                            key={permission.name}
                            id={
                                index === 0
                                    ? 'permissions'
                                    : `permission-${permission.name}`
                            }
                            testId={`permission-option-${permission.name}`}
                            label={permission.label}
                            checked={permissions.includes(permission.name)}
                            errors={errors}
                            group="permissions"
                            onChange={(checked) =>
                                setPermissions((current) =>
                                    toggle(current, permission.name, checked),
                                )
                            }
                        />
                    ))}
                    <InputError
                        id="permissions-error"
                        message={errors.permissions}
                    />
                </fieldset>
            </div>
            <SheetActions
                processing={processing}
                saveTestId="save-access-button"
                cancelTestId="cancel-access-button"
            />
        </form>
    );
}

/**
 * Sheet "Ubah role dan izin {nama}" (design/06 §5, D-213, teks D-214 c): role assignable dapat dicentang, Dokter dan
 * Pasien terkunci bila dimiliki; 13 izin langsung dari server. `PUT admin.users.access.update` dengan set pengganti;
 * 422 per key di bawah fieldset-nya. Isi form di-remount per pembukaan dan per akun, jadi tidak membawa state lama.
 */
export function UserAccessSheet({
    user,
    roleOptions,
    permissionOptions,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    user: AdminUser;
    roleOptions: RoleOption[];
    permissionOptions: PermissionOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            onCloseAutoFocus={onCloseAutoFocus}
            title={`Ubah role dan izin ${user.name}`}
        >
            <AccessForm
                key={user.id}
                user={user}
                roleOptions={roleOptions}
                permissionOptions={permissionOptions}
                onOpenChange={onOpenChange}
            />
        </FormSheet>
    );
}
