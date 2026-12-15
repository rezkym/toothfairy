import { CircleAlert } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { InviteDialog } from '@/components/assistants/invite-dialog';
import type {
    BranchOption,
    InviteSettings,
} from '@/components/assistants/invite-dialog';
import { RevokeInviteDialog } from '@/components/assistants/revoke-invite-dialog';
import type { RevokeInviteTarget } from '@/components/assistants/revoke-invite-dialog';
import { FormSheet } from '@/components/form-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SheetFooter } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { index, store } from '@/routes/admin/doctors/assistant-invites';

/** Bentuk AssistantInviteListResource (kontrak MT-T10.5-01): tanpa kode, hash, atau pembuat. */
type Invite = RevokeInviteTarget & {
    branch_id: number;
    status: string;
    status_label: string;
    can_revoke: boolean;
};

type State =
    | { kind: 'loading' }
    | { kind: 'error' }
    | { kind: 'ready'; invites: Invite[] };

/**
 * Sheet "Undangan asisten {dokter}" di `admin/doctors` (D-241 butir 1, D-242 butir 5, D-249; design/04-components/05-overlays-feedback.md §2, design/04-components/05-overlays-feedback.md §8):
 * daftar undangan tertunda dimuat dari `GET admin/doctors/{doctor}/assistant-invites` (JSON; Admin hanya cabangnya).
 * "Batalkan" hanya bila `can_revoke` (aturan dari server), lewat dialog konfirmasi; sesudah batal daftar dimuat ulang. "Buat undangan"
 * (Admin cabang, `canCreate` dari server) membuka dialog undangan yang sama dengan jalur dokter dan memuat ulang daftar [D-628 butir 1].
 */
export function DoctorInvitesSheet({
    doctor,
    open,
    onOpenChange,
    onCloseAutoFocus,
    canCreate,
    branches,
    settings,
}: {
    doctor: { id: number; display_name: string };
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus?: (event: Event) => void;
    /** Server mengizinkan "Buat undangan" (Admin cabang; Superadmin tidak) [D-628 butir 1 dan 5]. */
    canCreate: boolean;
    /** Cabang kandidat undangan: cabang yang dipegang Admin dengan praktik dokter aktif. */
    branches: BranchOption[];
    settings: InviteSettings;
}) {
    const [state, setState] = useState<State>({ kind: 'loading' });
    const [revokeId, setRevokeId] = useState<number | null>(null);
    const [isRevokeOpen, setRevokeOpen] = useState(false);
    const [isCreateOpen, setCreateOpen] = useState(false);

    const load = useCallback(() => {
        setState({ kind: 'loading' });

        fetch(index.url(doctor.id), {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        })
            .then((response) =>
                response.ok
                    ? (response.json() as Promise<{ invites: Invite[] }>)
                    : Promise.reject(new Error('gagal')),
            )
            .then((payload) =>
                setState({ kind: 'ready', invites: payload.invites }),
            )
            .catch(() => setState({ kind: 'error' }));
    }, [doctor.id]);

    useEffect(() => {
        if (open) {
            load();
        }
    }, [open, load]);

    const revokeTarget =
        state.kind === 'ready'
            ? (state.invites.find((item) => item.id === revokeId) ?? null)
            : null;

    return (
        <>
            <FormSheet
                open={open}
                onOpenChange={onOpenChange}
                onCloseAutoFocus={onCloseAutoFocus}
                title={`Undangan asisten ${doctor.display_name}`}
                description="Undangan yang masih menunggu diterima."
            >
                <div
                    className="flex-1 overflow-y-auto px-4 pb-4 md:px-6"
                    aria-busy={state.kind === 'loading'}
                >
                    {state.kind === 'loading' && (
                        <div
                            data-test="doctor-invites-loading"
                            className="space-y-3"
                        >
                            <span className="sr-only">Memuat undangan</span>
                            <Skeleton className="h-16 bg-muted" />
                            <Skeleton className="h-16 bg-muted" />
                            <Skeleton className="h-16 bg-muted" />
                        </div>
                    )}

                    {state.kind === 'error' && (
                        <div
                            data-test="doctor-invites-error"
                            className="flex flex-wrap items-center gap-2 text-sm"
                        >
                            <CircleAlert
                                aria-hidden
                                className="size-4 text-danger-solid"
                            />
                            <span>Gagal memuat undangan.</span>
                            <Button
                                type="button"
                                variant="ghost"
                                className="h-11 md:h-8"
                                onClick={load}
                            >
                                Coba lagi
                            </Button>
                        </div>
                    )}

                    {state.kind === 'ready' && state.invites.length === 0 && (
                        <p
                            data-test="doctor-invites-empty"
                            className="text-sm text-muted-foreground"
                        >
                            Tidak ada undangan tertunda.
                        </p>
                    )}

                    {state.kind === 'ready' && state.invites.length > 0 && (
                        <ul className="divide-y divide-rule">
                            {state.invites.map((invite) => (
                                <li
                                    key={invite.id}
                                    data-test={`doctor-invite-${invite.id}`}
                                    className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 py-3"
                                >
                                    <p className="min-w-0 font-semibold break-words">
                                        {invite.branch_name}
                                    </p>
                                    <Badge tone="warning">
                                        {invite.status_label}
                                    </Badge>
                                    <p className="text-sm text-muted-foreground tabular-nums">
                                        Berlaku sampai{' '}
                                        {formatDateTimeWithZone(
                                            invite.expires_at,
                                            invite.branch_timezone,
                                        )}
                                    </p>
                                    {invite.can_revoke && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            aria-label={`Batalkan undangan ${invite.branch_name}`}
                                            data-test={`revoke-invite-${invite.id}`}
                                            className="h-11 text-danger-foreground md:h-8"
                                            onClick={() => {
                                                setRevokeId(invite.id);
                                                setRevokeOpen(true);
                                            }}
                                        >
                                            Batalkan
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                {/* Susunan footer sama dengan `SheetActions` (`form-sheet.tsx`); tombol utamanya membuka dialog, bukan mengirim formulir. */}
                <SheetFooter className="mt-0 border-t border-border p-4 md:flex-row-reverse md:justify-start md:p-6">
                    {canCreate && branches.length > 0 && (
                        <Button
                            type="button"
                            data-test="create-doctor-invite-button"
                            className="h-11 md:h-10"
                            onClick={() => setCreateOpen(true)}
                        >
                            Buat undangan
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        data-test="close-doctor-invites-button"
                        className="h-11 md:h-10"
                        onClick={() => onOpenChange(false)}
                    >
                        Kembali
                    </Button>
                </SheetFooter>
            </FormSheet>

            <InviteDialog
                open={isCreateOpen}
                onOpenChange={setCreateOpen}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    document
                        .querySelector<HTMLElement>(
                            '[data-test="create-doctor-invite-button"]',
                        )
                        ?.focus();
                }}
                branches={branches}
                settings={settings}
                url={store.url(doctor.id)}
                onCreated={load}
                autoSelectSingleBranch
            />

            <RevokeInviteDialog
                target={revokeTarget}
                open={isRevokeOpen}
                onOpenChange={setRevokeOpen}
                onSuccess={load}
                onCloseAutoFocus={(event) => {
                    // Pemicu hilang bila undangan menjadi Dicabut: fokus ke judul sheet agar tidak jatuh ke body (D-87).
                    event.preventDefault();
                    (
                        document.querySelector<HTMLElement>(
                            `[data-test="revoke-invite-${revokeId}"]`,
                        ) ??
                        document.querySelector<HTMLElement>(
                            '[role="dialog"] h2',
                        )
                    )?.focus();
                }}
            />
        </>
    );
}
