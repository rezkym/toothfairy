import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    CONTROL_SIZE,
    errorProps,
    FocusFirstError,
} from '@/components/form-sheet';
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
import { store } from '@/routes/staff/assistant-invites';

/** Bentuk BranchOptionResource dan `inviteSettings` (03-system-design §2.2, D-83). */
export type BranchOption = { id: number; name: string };
export type InviteSettings = {
    valid_days_default: number;
    valid_days_min: number;
    valid_days_max: number;
};

const FIELDS = ['branch_id', 'valid_days'];
const SESSION_EXPIRED =
    'Sesi Anda berakhir. Halaman dimuat ulang, silakan coba lagi.';
const CREATE_FAILED = 'Gagal membuat undangan. Periksa koneksi lalu coba lagi.';
// Durasi toast klien sama dengan hook flash (design/04 §9.1): success 4 dtk, error tetap tampil.
const SUCCESS_MS = 4000;

/** Nilai cookie `XSRF-TOKEN` yang di-decode (kontrak 03-system-design §2.2); null bila tidak ada. */
function xsrfToken(): string | null {
    const entry = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return entry ? decodeURIComponent(entry.slice('XSRF-TOKEN='.length)) : null;
}

function firstErrors(
    payload: { errors?: Record<string, string[]> } | null,
): Errors {
    const errors: Errors = {};

    for (const [field, messages] of Object.entries(payload?.errors ?? {})) {
        errors[field] = messages[0];
    }

    return errors;
}

function sessionExpired() {
    toast.error(SESSION_EXPIRED, { duration: Infinity });
    router.reload();
}

/**
 * Isi dialog. Seluruh state (termasuk kode polos) hidup di sini; Radix membuang isi saat dialog tertutup,
 * jadi menutup dialog membuang kode dari memori (DL-37, D-83). Kode tidak masuk props Inertia, URL, history,
 * storage, maupun console.
 */
function InviteDialogBody({
    branches,
    settings,
}: {
    branches: BranchOption[];
    settings: InviteSettings;
}) {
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
            const response = await fetch(store.url(), {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    branch_id: branchId === '' ? null : Number(branchId),
                    valid_days: /^\d+$/.test(days) ? Number(days) : days,
                }),
            });

            if (response.status === 201) {
                const payload = (await response.json()) as {
                    code: string;
                    toast: { type: 'success'; message: string };
                };

                setCode(payload.code);
                toast.success(payload.toast.message, { duration: SUCCESS_MS });
                router.reload({ only: ['invites'] });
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
                        className={CONTROL_SIZE}
                        onClick={copy}
                    >
                        Salin
                    </Button>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            data-test="close-invite-button"
                            className={CONTROL_SIZE}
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
                <InputError id="branch_id-error" message={errors.branch_id} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="valid_days">Masa berlaku (hari)</Label>
                <Input
                    id="valid_days"
                    name="valid_days"
                    inputMode="numeric"
                    autoComplete="off"
                    value={validDays}
                    onChange={(event) => setValidDays(event.target.value)}
                    className={`${CONTROL_SIZE} bg-card tabular-nums`}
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
                    className={CONTROL_SIZE}
                >
                    {processing && <Spinner />}
                    Buat undangan
                </Button>
                <DialogClose asChild>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="cancel-invite-button"
                        className={CONTROL_SIZE}
                    >
                        Kembali
                    </Button>
                </DialogClose>
            </DialogFooter>
        </form>
    );
}

/**
 * Dialog "Buat undangan asisten" (design/04 §8.1, teks D-84). Fokus kembali ke tombol pemicu lewat
 * `onCloseAutoFocus` milik halaman. Tahap 1 form (cabang wajib eksplisit + masa berlaku, D-23), tahap 2 kode sekali.
 */
export function InviteDialog({
    open,
    onOpenChange,
    onCloseAutoFocus,
    branches,
    settings,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    branches: BranchOption[];
    settings: InviteSettings;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                aria-describedby={undefined}
            >
                <InviteDialogBody branches={branches} settings={settings} />
            </DialogContent>
        </Dialog>
    );
}
