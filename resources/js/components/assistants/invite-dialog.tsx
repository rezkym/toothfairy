import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { errorProps, FocusFirstError } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import {
    firstErrors,
    postJson,
    sessionExpired,
    SUCCESS_TOAST_MS,
    xsrfToken,
} from '@/lib/json-post';
import { store } from '@/routes/staff/assistant-invites';

/** Bentuk BranchOptionResource dan `inviteSettings` (domains/02-access-organization/backend.md §5, D-83). */
export type BranchOption = { id: number; name: string };
export type InviteSettings = {
    valid_days_default: number;
    valid_days_min: number;
    valid_days_max: number;
};

const FIELDS = ['branch_id', 'valid_days'];
const STAFF_URL = store.url();

/** Setelah undangan dokter dibuat lewat halaman asisten dokter: daftar undangan dimuat ulang. */
function reloadInvites() {
    router.reload({ only: ['invites'] });
}
const CREATE_FAILED = 'Gagal membuat undangan. Periksa koneksi lalu coba lagi.';

/**
 * Isi dialog. Seluruh state (termasuk kode polos) hidup di sini; Radix membuang isi saat dialog tertutup,
 * jadi menutup dialog membuang kode dari memori (DL-37, D-83). Kode tidak masuk props Inertia, URL, history,
 * storage, maupun console.
 */
function InviteDialogBody({
    branches,
    settings,
    url,
    onCreated,
    autoSelectSingleBranch,
}: {
    branches: BranchOption[];
    settings: InviteSettings;
    url: string;
    onCreated: () => void;
    autoSelectSingleBranch: boolean;
}) {
    // Satu cabang kandidat dan server memilihnya sendiri: isian tidak ditampilkan dan `branch_id` tidak dikirim (D-628 butir 1).
    const hideBranch = autoSelectSingleBranch && branches.length === 1;
    const [branchId, setBranchId] = useState('');
    const [validDays, setValidDays] = useState(
        String(settings.valid_days_default),
    );
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [code, setCode] = useState<string | null>(null);
    const [copied, setCopied] = useState(false);
    const copyButton = useRef<HTMLButtonElement>(null);

    // Setelah kode tampil, tombol submit hilang: fokus dipindah ke "Salin" agar tidak jatuh ke body.
    useEffect(() => {
        if (code !== null) {
            copyButton.current?.focus();
        }
    }, [code]);

    async function submit(event: FormEvent) {
        event.preventDefault();

        const token = xsrfToken();

        if (token === null) {
            sessionExpired();

            return;
        }

        setProcessing(true);
        setErrors({});

        try {
            const days = validDays.trim();
            const response = await postJson(
                url,
                {
                    ...(hideBranch
                        ? {}
                        : {
                              branch_id:
                                  branchId === '' ? null : Number(branchId),
                          }),
                    valid_days: /^\d+$/.test(days) ? Number(days) : days,
                },
                token,
            );

            if (response.status === 201) {
                const payload = (await response.json()) as {
                    code: string;
                    toast: { type: 'success'; message: string };
                };

                setCode(payload.code);
                toast.success(payload.toast.message, {
                    duration: SUCCESS_TOAST_MS,
                });
                onCreated();
            } else if (response.status === 422) {
                setErrors(firstErrors(await response.json()));
            } else if (response.status === 419) {
                sessionExpired();
            } else {
                toast.error(CREATE_FAILED, { duration: Infinity });
            }
        } catch {
            toast.error(CREATE_FAILED, { duration: Infinity });
        } finally {
            setProcessing(false);
        }
    }

    async function copy() {
        try {
            await navigator.clipboard.writeText(code ?? '');
            setCopied(true);
        } catch {
            setCopied(false);
        }
    }

    if (code !== null) {
        return (
            <>
                <DialogHeader>
                    <DialogTitle>Kode undangan</DialogTitle>
                </DialogHeader>
                <p
                    data-test="invite-code"
                    className="rounded-lg bg-muted px-4 py-3 text-center text-2xl font-semibold tracking-widest break-all tabular-nums select-all"
                >
                    {code}
                </p>
                <ul className="space-y-1 text-sm text-muted-foreground">
                    <li>Kode hanya ditampilkan sekali.</li>
                    <li>Kode hanya untuk satu asisten.</li>
                </ul>
                <p
                    role="status"
                    data-test="copy-status"
                    className="min-h-5 text-sm text-success-foreground"
                >
                    {copied ? 'Kode disalin.' : ''}
                </p>
                <DialogFooter className="flex-col sm:flex-row-reverse sm:justify-start">
                    <Button
                        ref={copyButton}
                        type="button"
                        data-test="copy-invite-code-button"
                        onClick={copy}
                    >
                        Salin
                    </Button>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            data-test="close-invite-button"
                        >
                            Tutup
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </>
        );
    }

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <DialogHeader>
                <DialogTitle>Buat undangan asisten</DialogTitle>
            </DialogHeader>

            {!hideBranch && (
                <div className="grid gap-2">
                    <Label htmlFor="branch_id">Cabang praktik</Label>
                    <Select value={branchId} onValueChange={setBranchId}>
                        <SelectTrigger
                            id="branch_id"
                            className="w-full bg-card text-base data-[size=default]:h-11 md:data-[size=default]:h-10"
                            {...errorProps(errors, 'branch_id')}
                        >
                            <SelectValue placeholder="Pilih cabang" />
                        </SelectTrigger>
                        <SelectContent>
                            {branches.map((branch) => (
                                <SelectItem
                                    key={branch.id}
                                    value={String(branch.id)}
                                    className="min-h-11 text-base md:min-h-10"
                                >
                                    {branch.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        id="branch_id-error"
                        message={errors.branch_id}
                    />
                </div>
            )}

            <div className="grid gap-2">
                <Label htmlFor="valid_days">Masa berlaku (hari)</Label>
                <Input
                    id="valid_days"
                    name="valid_days"
                    inputMode="numeric"
                    autoComplete="off"
                    value={validDays}
                    onChange={(event) => setValidDays(event.target.value)}
                    className="bg-card tabular-nums"
                    aria-invalid={errors.valid_days ? true : undefined}
                    aria-describedby={
                        errors.valid_days
                            ? 'valid_days-help valid_days-error'
                            : 'valid_days-help'
                    }
                />
                <p
                    id="valid_days-help"
                    className="text-sm text-muted-foreground"
                >
                    Antara {settings.valid_days_min} dan{' '}
                    {settings.valid_days_max} hari.
                </p>
                <InputError id="valid_days-error" message={errors.valid_days} />
            </div>

            <DialogFooter className="flex-col sm:flex-row-reverse sm:justify-start">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="submit-invite-button"
                >
                    {processing && <Spinner />}
                    Buat undangan
                </Button>
                <DialogClose asChild>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="cancel-invite-button"
                    >
                        Kembali
                    </Button>
                </DialogClose>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog "Buat undangan asisten" (design/04-components/05-overlays-feedback.md §1, teks D-84). Fokus kembali ke tombol pemicu lewat
 * `onCloseAutoFocus` milik halaman. Tahap 1 form (cabang wajib eksplisit + masa berlaku, D-23), tahap 2 kode sekali. Dialog yang sama
 * dipakai Admin cabang dari sheet undangan dokter lewat `url` dan `onCreated` (D-628 butir 1).
 */
export function InviteDialog({
    open,
    onOpenChange,
    onCloseAutoFocus,
    branches,
    settings,
    url = STAFF_URL,
    onCreated = reloadInvites,
    autoSelectSingleBranch = false,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    branches: BranchOption[];
    settings: InviteSettings;
    /** Endpoint pembuat undangan; bawaan: jalur dokter pemilik. Admin cabang memakai endpoint per dokter (D-628 butir 1). */
    url?: string;
    /** Dipanggil setelah kode tampil; bawaan memuat ulang daftar undangan halaman asisten dokter. */
    onCreated?: () => void;
    /** Admin cabang: satu cabang kandidat dipilih server, isian cabang disembunyikan. */
    autoSelectSingleBranch?: boolean;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                aria-describedby={undefined}
            >
                <InviteDialogBody
                    branches={branches}
                    settings={settings}
                    url={url}
                    onCreated={onCreated}
                    autoSelectSingleBranch={autoSelectSingleBranch}
                />
            </DialogContent>
        </Dialog>
    );
}
