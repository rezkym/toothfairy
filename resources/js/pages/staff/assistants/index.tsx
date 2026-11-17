import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { InviteDialog } from '@/components/assistants/invite-dialog';
import type {
    BranchOption,
    InviteSettings,
} from '@/components/assistants/invite-dialog';
import { RevokeDialog } from '@/components/assistants/revoke-dialog';
import { RevokeInviteDialog } from '@/components/assistants/revoke-invite-dialog';
import { focusTrigger } from '@/components/form-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDateTimeWithZone } from '@/lib/format-date';
import { index } from '@/routes/staff/assistants';

type Tone = 'success' | 'warning' | 'neutral';

/** Bentuk StaffAssistantResource (03-system-design §2.2, D-83). */
type Assistant = {
    id: number;
    name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    status: 'pending_configuration' | 'active' | 'revoked';
    status_label: string;
    created_at: string | null;
};

/** Bentuk AssistantInviteResource (03-system-design §2.2, D-83). */
type Invite = {
    id: number;
    masked_code: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    status: 'pending' | 'accepted' | 'expired' | 'revoked';
    status_label: string;
    expires_at: string;
    can_revoke: boolean;
};

type Props = {
    assistants: Assistant[];
    invites: Invite[];
    branches: BranchOption[];
    inviteSettings: InviteSettings;
};

// Nada badge design/04 §5.2; teks label selalu dari server.
const ASSIGNMENT_TONE: Record<Assistant['status'], Tone> = {
    pending_configuration: 'warning',
    active: 'success',
    revoked: 'neutral',
};
const INVITE_TONE: Record<Invite['status'], Tone> = {
    pending: 'warning',
    accepted: 'success',
    expired: 'neutral',
    revoked: 'neutral',
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const ROW =
    'grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';
const EMPTY = 'text-sm text-muted-foreground';

/**
 * `staff/assistants/index` (design/06 §4, ACCESS-03; teks D-84): tabel asisten (nama, cabang, badge
 * `AssignmentStatus`, sejak) dan seksi "Undangan" (kode tersamar, cabang, badge `InviteStatus`, kedaluwarsa);
 * di ponsel tabel menjadi daftar (design/03 §6). Tombol "Buat undangan" membuka dialog yang menampilkan kode
 * sekali (DL-37, D-23). Tombol "Cabut" per baris Aktif/Perlu Konfigurasi membuka dialog konfirmasi yang
 * menyebut nama asisten (D-86, D-87). Tombol "Batalkan" per undangan `can_revoke` (aturan dari server) membuka dialog
 * konfirmasi tanpa kode undangan (D-237 butir 4, D-249).
 */
export default function Assistants({
    assistants,
    invites,
    branches,
    inviteSettings,
}: Props) {
    const [isInviteOpen, setInviteOpen] = useState(false);
    const [isRevokeOpen, setRevokeOpen] = useState(false);
    // Disimpan sebagai ID: nama/cabang diambil dari props terbaru, sehingga tetap benar setelah props disegarkan.
    const [revokeId, setRevokeId] = useState<number | null>(null);
    const revokeTarget =
        assistants.find((item) => item.id === revokeId) ?? null;
    const [isRevokeInviteOpen, setRevokeInviteOpen] = useState(false);
    const [revokeInviteId, setRevokeInviteId] = useState<number | null>(null);
    const revokeInviteTarget =
        invites.find((item) => item.id === revokeInviteId) ?? null;
    const hasBranch = branches.length > 0;

    return (
        <>
            <Head title="Asisten" />

            <div className="space-y-8">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Asisten
                    </h1>
                    <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                        <Button
                            type="button"
                            data-test="create-invite-button"
                            disabled={!hasBranch}
                            className="h-11 w-full md:h-10 md:w-auto"
                            onClick={() => setInviteOpen(true)}
                        >
                            <Plus aria-hidden />
                            Buat undangan
                        </Button>
                        {!hasBranch && (
                            <p
                                data-test="no-branch-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Belum ada cabang praktik aktif. Hubungi admin
                                untuk menambahkan cabang.
                            </p>
                        )}
                    </div>
                </header>

                <section className="space-y-3" aria-labelledby="assistants-h">
                    <h2
                        id="assistants-h"
                        tabIndex={-1}
                        data-test="assistants-heading"
                        className="text-lg font-semibold outline-none"
                    >
                        Asisten
                    </h2>
                    <table
                        data-test="assistant-table"
                        className="block w-full text-sm md:table"
                    >
                        <thead className="sr-only md:not-sr-only md:table-header-group">
                            <tr className="md:table-row">
                                <th className={HEAD}>Nama</th>
                                <th className={HEAD}>Cabang</th>
                                <th className={HEAD}>Status</th>
                                <th className={HEAD}>Sejak</th>
                                <th className={HEAD}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {assistants.map((assistant) => (
                                <tr
                                    key={assistant.id}
                                    data-test={`assistant-${assistant.id}`}
                                    className={ROW}
                                >
                                    <td
                                        className={`col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium ${CELL}`}
                                    >
                                        {assistant.name}
                                    </td>
                                    <td
                                        data-test={`assistant-${assistant.id}-branch`}
                                        className={`col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground ${CELL}`}
                                    >
                                        {assistant.branch_name}
                                    </td>
                                    <td
                                        data-test={`assistant-${assistant.id}-status`}
                                        className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                                    >
                                        <Badge
                                            tone={
                                                ASSIGNMENT_TONE[
                                                    assistant.status
                                                ]
                                            }
                                        >
                                            {assistant.status_label}
                                        </Badge>
                                    </td>
                                    <td
                                        data-test={`assistant-${assistant.id}-since`}
                                        className={`col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums ${CELL}`}
                                    >
                                        <span className="md:hidden">
                                            Sejak:{' '}
                                        </span>
                                        {assistant.created_at === null
                                            ? '—'
                                            : formatDateTime(
                                                  assistant.created_at,
                                                  assistant.branch_timezone,
                                              )}
                                    </td>
                                    <td
                                        className={`col-start-2 row-start-2 self-center text-right ${CELL}`}
                                    >
                                        {assistant.status !== 'revoked' && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Cabut ${assistant.name}`}
                                                data-test={`revoke-assignment-${assistant.id}`}
                                                className="h-11 text-danger-foreground md:h-8"
                                                onClick={() => {
                                                    setRevokeId(assistant.id);
                                                    setRevokeOpen(true);
                                                }}
                                            >
                                                Cabut
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {assistants.length === 0 && (
                        <p data-test="assistant-empty" className={EMPTY}>
                            Belum ada asisten. Buat undangan agar asisten dapat
                            bergabung.
                        </p>
                    )}
                </section>

                <section className="space-y-3" aria-labelledby="invites-h">
                    <h2
                        id="invites-h"
                        tabIndex={-1}
                        data-test="invites-heading"
                        className="text-lg font-semibold outline-none"
                    >
                        Undangan
                    </h2>
                    <table
                        data-test="invite-table"
                        className="block w-full text-sm md:table"
                    >
                        <thead className="sr-only md:not-sr-only md:table-header-group">
                            <tr className="md:table-row">
                                <th className={HEAD}>Kode</th>
                                <th className={HEAD}>Cabang</th>
                                <th className={HEAD}>Status</th>
                                <th className={HEAD}>Kedaluwarsa</th>
                                <th className={HEAD}>
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="block md:table-row-group">
                            {invites.map((invite) => (
                                <tr
                                    key={invite.id}
                                    data-test={`invite-${invite.id}`}
                                    className={ROW}
                                >
                                    <td
                                        data-test={`invite-${invite.id}-code`}
                                        className={`col-start-1 row-start-1 min-w-0 text-base font-semibold tracking-widest tabular-nums md:text-sm md:font-medium ${CELL}`}
                                    >
                                        {invite.masked_code}
                                    </td>
                                    <td
                                        data-test={`invite-${invite.id}-branch`}
                                        className={`col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground ${CELL}`}
                                    >
                                        {invite.branch_name}
                                    </td>
                                    <td
                                        data-test={`invite-${invite.id}-status`}
                                        className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                                    >
                                        <Badge
                                            tone={INVITE_TONE[invite.status]}
                                        >
                                            {invite.status_label}
                                        </Badge>
                                    </td>
                                    <td
                                        data-test={`invite-${invite.id}-expires`}
                                        className={`col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums ${CELL}`}
                                    >
                                        <span className="md:hidden">
                                            Kedaluwarsa:{' '}
                                        </span>
                                        {formatDateTimeWithZone(
                                            invite.expires_at,
                                            invite.branch_timezone,
                                        )}
                                    </td>
                                    <td
                                        className={`col-start-2 row-start-2 self-center text-right ${CELL}`}
                                    >
                                        {invite.can_revoke && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                aria-label={`Batalkan undangan ${invite.branch_name}`}
                                                data-test={`revoke-invite-${invite.id}`}
                                                className="h-11 text-danger-foreground md:h-8"
                                                onClick={() => {
                                                    setRevokeInviteId(
                                                        invite.id,
                                                    );
                                                    setRevokeInviteOpen(true);
                                                }}
                                            >
                                                Batalkan
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {invites.length === 0 && (
                        <p data-test="invite-empty" className={EMPTY}>
                            Belum ada undangan.
                        </p>
                    )}
                </section>
            </div>

            <InviteDialog
                open={isInviteOpen}
                onOpenChange={setInviteOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'create-invite-button')
                }
                branches={branches}
                settings={inviteSettings}
            />

            <RevokeDialog
                target={revokeTarget}
                open={isRevokeOpen}
                onOpenChange={setRevokeOpen}
                onCloseAutoFocus={(event) => {
                    // Pemicu hilang bila baris berubah ke Dicabut: fokus ke judul seksi agar tidak jatuh ke body (D-87).
                    event.preventDefault();
                    (
                        document.querySelector<HTMLElement>(
                            `[data-test="revoke-assignment-${revokeId}"]`,
                        ) ??
                        document.querySelector<HTMLElement>(
                            '[data-test="assistants-heading"]',
                        )
                    )?.focus();
                }}
            />

            <RevokeInviteDialog
                target={revokeInviteTarget}
                open={isRevokeInviteOpen}
                onOpenChange={setRevokeInviteOpen}
                onCloseAutoFocus={(event) => {
                    // Pemicu hilang bila undangan menjadi Dicabut: fokus ke judul seksi Undangan agar tidak jatuh ke body (D-87).
                    event.preventDefault();
                    (
                        document.querySelector<HTMLElement>(
                            `[data-test="revoke-invite-${revokeInviteId}"]`,
                        ) ??
                        document.querySelector<HTMLElement>(
                            '[data-test="invites-heading"]',
                        )
                    )?.focus();
                }}
            />
        </>
    );
}

Assistants.layout = {
    breadcrumbs: [
        {
            title: 'Asisten',
            href: index(),
        },
    ],
};
