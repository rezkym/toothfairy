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
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    firstErrors,
    postJson,
    sessionExpired,
    SUCCESS_TOAST_MS,
    xsrfToken,
} from '@/lib/json-post';

/** Isian wajib D-24 (teks bebas, tanpa contoh agar tidak terbaca sebagai SOP — D-205). */
const FIELDS = ['verification_method', 'reason'];
const NO_ACCESS = 'Anda tidak memiliki akses untuk mereset password akun ini.';
/** Teks bantuan field (design/04 §2.1), pola `tooth-condition-sheet.tsx`. */
const HELP = 'text-sm text-muted-foreground';
const CREATE_FAILED =
    'Gagal membuat kode reset. Periksa koneksi lalu coba lagi.';

/** Respons 201 kontrak 03-system-design §2.2 [D-204]. */
type IssuedCode = {
    code: string;
    valid_minutes: number;
    toast: { type: 'success'; message: string };
};

/** Tahap 2: kode sekali tampil (pola D-84) — 24px `tabular-nums`, "Salin" (fokus) + "Tutup". */
function IssuedCodeView({ issued }: { issued: IssuedCode }) {
    const [copied, setCopied] = useState(false);
    const copyButton = useRef<HTMLButtonElement>(null);

    // Tombol submit hilang saat kode tampil: fokus dipindah ke "Salin" agar tidak jatuh ke body.
    useEffect(() => {
        copyButton.current?.focus();
    }, []);

    async function copy() {
        try {
            await navigator.clipboard.writeText(issued.code);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    }

    return (
        <>
            <DialogHeader>
                <DialogTitle>Kode reset password</DialogTitle>
            </DialogHeader>
            <p
                data-test="manual-reset-code"
                className="rounded-lg bg-muted px-4 py-3 text-center text-2xl font-semibold tracking-widest break-all tabular-nums select-all"
            >
                {issued.code}
            </p>
            <ul className="space-y-1 text-sm text-muted-foreground">
                <li>
                    Berlaku {issued.valid_minutes} menit, sekali pakai. Serahkan
                    langsung ke pemilik akun.
                </li>
                <li>Kode hanya ditampilkan sekali.</li>
            </ul>
            <p
                role="status"
                className="min-h-5 text-sm text-success-foreground"
            >
                {copied ? 'Kode disalin.' : ''}
            </p>
            <DialogFooter className="flex-col sm:flex-row-reverse sm:justify-start">
                <Button
                    ref={copyButton}
                    type="button"
                    data-test="manual-reset-copy"
                    className={CONTROL_SIZE}
                    onClick={copy}
                >
                    Salin
                </Button>
                <DialogClose asChild>
                    <Button
                        type="button"
                        variant="outline"
                        data-test="manual-reset-close"
                        className={CONTROL_SIZE}
                    >
                        Tutup
                    </Button>
                </DialogClose>
            </DialogFooter>
        </>
    );
}

/**
 * Isi dialog. Seluruh state (termasuk kode polos) hidup di sini; Radix membuang isi saat dialog tertutup, jadi menutup
 * dialog membuang kode dari memori. Kode tidak masuk props Inertia, URL, history, storage, maupun console (07 §3a, D-83).
 */
function ManualResetBody({
    url,
    accountName,
}: {
    url: string;
    accountName: string;
}) {
    const [verificationMethod, setVerificationMethod] = useState('');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [blocked, setBlocked] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [issued, setIssued] = useState<IssuedCode | null>(null);

    async function submit(event: FormEvent) {
        event.preventDefault();

        const token = xsrfToken();

        if (token === null) {
            sessionExpired();

            return;
        }

        setProcessing(true);
        setErrors({});
        setBlocked(null);

        try {
            const response = await postJson(
                url,
                { verification_method: verificationMethod, reason },
                token,
            );

            if (response.status === 201) {
                const payload = (await response.json()) as IssuedCode;

                setIssued(payload);
                toast.success(payload.toast.message, {
                    duration: SUCCESS_TOAST_MS,
                });
            } else if (response.status === 422) {
                const fieldErrors = firstErrors(await response.json());

                setErrors(fieldErrors);
                setBlocked(fieldErrors.account ?? null);
            } else if (response.status === 403 || response.status === 404) {
                setBlocked(NO_ACCESS);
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

    if (issued !== null) {
        return <IssuedCodeView issued={issued} />;
    }

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <FocusFirstError
                errors={errors}
                processing={processing}
                fields={FIELDS}
            />
            <DialogHeader>
                <DialogTitle>Reset password akun {accountName}?</DialogTitle>
                <DialogDescription>
                    Kode reset sekali pakai akan dibuat dan pemilik akun
                    mendapat pemberitahuan. Kode lama yang belum dipakai tidak
                    berlaku lagi.
                </DialogDescription>
            </DialogHeader>

            {/* Aturan bisnis 422 `account` dan 403/404: alert danger di tempat, tanpa toast dobel (design/04 §9.4). */}
            {blocked !== null && (
                <Alert variant="danger">
                    <AlertDescription>{blocked}</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-2">
                <Label htmlFor="verification_method">Cara verifikasi</Label>
                <Input
                    id="verification_method"
                    name="verification_method"
                    autoFocus
                    autoComplete="off"
                    maxLength={255}
                    value={verificationMethod}
                    onChange={(event) =>
                        setVerificationMethod(event.target.value)
                    }
                    className={`${CONTROL_SIZE} bg-card`}
                    {...errorProps(errors, 'verification_method')}
                    aria-describedby={
                        errors.verification_method
                            ? 'reason-hint verification_method-error'
                            : 'reason-hint'
                    }
                />
                <InputError
                    id="verification_method-error"
                    message={errors.verification_method}
                />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="reason">Alasan</Label>
                <Input
                    id="reason"
                    name="reason"
                    autoComplete="off"
                    maxLength={255}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                    className={`${CONTROL_SIZE} bg-card`}
                    {...errorProps(errors, 'reason')}
                    aria-describedby={
                        errors.reason
                            ? 'reason-hint reason-error'
                            : 'reason-hint'
                    }
                />
                <InputError id="reason-error" message={errors.reason} />
            </div>

            {/* D-220 (3): satu petunjuk untuk "Cara verifikasi" dan "Alasan"; teksnya tampil di audit log (D-218). */}
            <p id="reason-hint" className={HELP}>
                Jangan menulis NIK, alamat, atau data medis.
            </p>

            <DialogFooter className="flex-col sm:flex-row-reverse sm:justify-start">
                <Button
                    type="submit"
                    disabled={processing}
                    data-test="manual-reset-submit"
                    className={CONTROL_SIZE}
                >
                    {processing && <Spinner />}
                    Buat kode reset
                </Button>
                <DialogClose asChild>
                    <Button
                        type="button"
                        variant="outline"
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
 * Dialog reset password manual [D-24, D-36, D-204, teks D-205], dipakai `staff/patients/show` (menu "Lainnya") dan
 * `admin/users` (menu baris): tahap 1 dua isian wajib "Cara verifikasi" + "Alasan", tahap 2 kode sekali tampil.
 * `url` = URL Wayfinder rute pembuatan kode; fokus kembali ke pemicu lewat `onCloseAutoFocus` milik halaman.
 */
export function ManualResetDialog({
    open,
    onOpenChange,
    onCloseAutoFocus,
    url,
    accountName,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
    url: string;
    accountName: string;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent onCloseAutoFocus={onCloseAutoFocus}>
                <ManualResetBody url={url} accountName={accountName} />
            </DialogContent>
        </Dialog>
    );
}
