import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import type {
    AdminBranch,
    AdminUser,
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

/** `id` elemen sekaligus kunci galat, urut seperti tampilan (design/04-components/01-buttons-forms.md §5: fokus ke galat pertama). */
const FIELDS = ['roles', 'branch_ids'];

/** Teks persis dari server (`lang/id/users.php`, MT-T10.2-01) untuk validasi klien "minimal satu cabang". */
const BRANCH_REQUIRED = 'Pilih minimal satu cabang untuk Admin.';

/** Galat kunci itu sendiri atau item arraynya (`roles.0`, `branch_ids.1`) dari server (D-213 g). */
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

/** Satu baris kotak centang + label; label tetap terbaca saat kotak terkunci (design/04-components/01-buttons-forms.md §6 "Checkbox dan Switch", kotak terkunci). */
function OptionRow({
    id,
    testId,
    label,
    checked,
    disabled = false,
    errors,
    group,
    describedBy,
    onChange,
}: {
    id: string;
    testId: string;
    label: string;
    checked: boolean;
    disabled?: boolean;
    errors: Errors;
    group: string;
    /** Id bantuan kotak ini: alasan terkunci atau petunjuk pilihan (terbaca pembaca layar). */
    describedBy?: string;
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
                // Terkunci tetap terbaca (design/04-components/01-buttons-forms.md §6 "Checkbox dan Switch", kotak terkunci): isi abu token penuh, bukan opacity 50%.
                className={cn(
                    'size-5',
                    disabled &&
                        'disabled:opacity-100 data-[state=checked]:border-muted-foreground data-[state=checked]:bg-muted-foreground',
                )}
                {...errorProps(errors, group, describedBy)}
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
    branchOptions,
    onOpenChange,
}: {
    user: AdminUser;
    roleOptions: RoleOption[];
    branchOptions: AdminBranch[];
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
    const isAdmin = roles.includes('admin');
    const isSuperadmin = roles.includes('superadmin');
    // Cabang aktif yang terkait = irisan `users[].branches` dan `branch_options`; yang nonaktif dipertahankan server.
    const [branchIds, setBranchIds] = useState(() =>
        branchOptions
            .filter((branch) =>
                user.branches.some((own) => own.id === branch.id),
            )
            .map((branch) => branch.id),
    );
    const lockedBranches = user.branches.filter(
        (own) => !branchOptions.some((branch) => branch.id === own.id),
    );
    const [processing, setProcessing] = useState(false);
    // Disimpan sudah dipetakan agar objeknya stabil antar-render (FocusFirstError hanya bereaksi pada galat baru).
    const [errors, setErrors] = useState<Errors>({});

    function changeRole(name: string, checked: boolean) {
        setRoles((current) => toggle(current, name, checked));
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (isAdmin && branchIds.length === 0) {
            setErrors({ branch_ids: BRANCH_REQUIRED });

            return;
        }

        router.put(
            update.url(user.id),
            {
                // Kedua key selalu hadir walau kosong (D-213, D-244); urut seperti opsi server. Tanpa izin langsung (D-439).
                roles: roleOptions
                    .map((role) => role.name)
                    .filter((name) => roles.includes(name)),
                branch_ids: isAdmin
                    ? branchOptions
                          .map((branch) => branch.id)
                          .filter((id) => branchIds.includes(id))
                    : [],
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
                        branch_ids: firstError(received, 'branch_ids'),
                    }),
                onFinish: () => setProcessing(false),
            },
        );
    }

    // Admin tidak digabung dengan Superadmin (server 422): kotak lawan dikunci; data lama yang sudah keduanya tidak dikunci.
    function blockedByConflict(name: string): boolean {
        return (
            (name === 'superadmin' && isAdmin && !isSuperadmin) ||
            (name === 'admin' && isSuperadmin && !isAdmin)
        );
    }

    function roleHelpId(role: RoleOption): string | undefined {
        if (blockedByConflict(role.name)) {
            return 'roles-conflict-help';
        }

        if (!role.assignable) {
            return 'roles-help';
        }

        return undefined;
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
                            disabled={
                                !role.assignable || blockedByConflict(role.name)
                            }
                            describedBy={roleHelpId(role)}
                            errors={errors}
                            group="roles"
                            onChange={(checked) =>
                                changeRole(role.name, checked)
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
                    {(isAdmin || isSuperadmin) && (
                        <p
                            id="roles-conflict-help"
                            className="text-sm text-muted-foreground"
                        >
                            Admin tidak dapat digabung dengan Superadmin.
                        </p>
                    )}
                    <InputError id="roles-error" message={errors.roles} />
                </fieldset>

                {isAdmin && (
                    <fieldset className="grid gap-1">
                        <legend className="mb-1 text-sm leading-none font-medium">
                            Cabang
                        </legend>
                        <p
                            id="branch_ids-help"
                            className="mb-1 text-sm text-muted-foreground"
                        >
                            Admin hanya mengelola cabang yang dipilih. Pilih
                            minimal satu cabang.
                        </p>
                        {branchOptions.length === 0 &&
                            lockedBranches.length === 0 && (
                                <p className="text-muted-foreground">
                                    Belum ada cabang aktif. Tambah cabang dulu.
                                </p>
                            )}
                        {branchOptions.map((branch, index) => (
                            <OptionRow
                                key={branch.id}
                                id={
                                    index === 0
                                        ? 'branch_ids'
                                        : `branch_ids-${branch.id}`
                                }
                                testId={`branch-option-${branch.id}`}
                                label={branch.name}
                                checked={branchIds.includes(branch.id)}
                                errors={errors}
                                group="branch_ids"
                                describedBy="branch_ids-help"
                                onChange={(checked) =>
                                    setBranchIds((current) =>
                                        checked
                                            ? [...current, branch.id]
                                            : current.filter(
                                                  (id) => id !== branch.id,
                                              ),
                                    )
                                }
                            />
                        ))}
                        {lockedBranches.map((branch) => (
                            <OptionRow
                                key={branch.id}
                                id={`branch_ids-locked-${branch.id}`}
                                testId={`branch-option-${branch.id}`}
                                label={`${branch.name} (nonaktif)`}
                                checked
                                disabled
                                errors={errors}
                                group="branch_ids"
                                describedBy="branch_ids-locked-help"
                                onChange={() => {}}
                            />
                        ))}
                        {lockedBranches.length > 0 && (
                            <p
                                id="branch_ids-locked-help"
                                className="text-sm text-muted-foreground"
                            >
                                Cabang nonaktif tetap terkait dan tidak dapat
                                diubah dari sini.
                            </p>
                        )}
                        <InputError
                            id="branch_ids-error"
                            message={errors.branch_ids}
                        />
                    </fieldset>
                )}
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
 * Sheet "Ubah role dan izin {nama}" (domains/02-access-organization/ui.md §2.3, D-213, teks D-214 c): role assignable dapat dicentang, Dokter dan
 * Pasien terkunci bila dimiliki; tanpa izin langsung (D-439), judul tetap (D-580). `PUT admin.users.access.update` dengan set
 * pengganti {roles, branch_ids}; 422 per key di bawah fieldset-nya. Isi form di-remount per pembukaan dan per akun, jadi tidak membawa state lama.
 */
export function UserAccessSheet({
    user,
    roleOptions,
    branchOptions,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    user: AdminUser;
    roleOptions: RoleOption[];
    branchOptions: AdminBranch[];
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
                branchOptions={branchOptions}
                onOpenChange={onOpenChange}
            />
        </FormSheet>
    );
}
