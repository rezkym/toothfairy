import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { AssistantTable } from '@/components/assistants/assistant-table';
import type {
    Assistant,
    Invite,
} from '@/components/assistants/assistant-options';
import { InviteDialog } from '@/components/assistants/invite-dialog';
import type {
    BranchOption,
    InviteSettings,
} from '@/components/assistants/invite-dialog';
import { InviteTable } from '@/components/assistants/invite-table';
import { RevokeDialog } from '@/components/assistants/revoke-dialog';
import { RevokeInviteDialog } from '@/components/assistants/revoke-invite-dialog';
import { focusTrigger } from '@/components/form-sheet';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { SearchField } from '@/components/search-field';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { index } from '@/routes/staff/assistants';

type Props = {
    assistants: Paginated<Assistant>;
    invites: Paginated<Invite>;
    filters: { q: string | null };
    branches: BranchOption[];
    inviteSettings: InviteSettings;
};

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
    filters,
    branches,
    inviteSettings,
}: Props) {
    const { errors } = usePage().props;
    const [isInviteOpen, setInviteOpen] = useState(false);
    const [isRevokeOpen, setRevokeOpen] = useState(false);
    // Disimpan sebagai ID: nama/cabang diambil dari props terbaru, sehingga tetap benar setelah props disegarkan.
    const [revokeId, setRevokeId] = useState<number | null>(null);
    const revokeTarget =
        assistants.data.find((item) => item.id === revokeId) ?? null;
    const [isRevokeInviteOpen, setRevokeInviteOpen] = useState(false);
    const [revokeInviteId, setRevokeInviteId] = useState<number | null>(null);
    const revokeInviteTarget =
        invites.data.find((item) => item.id === revokeInviteId) ?? null;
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

                <SearchField
                    id="assistant-search"
                    label="Cari"
                    placeholder="Cari nama asisten atau cabang"
                    url={index().url}
                    value={filters.q}
                    maxLength={LIST_SEARCH_MAX_LENGTH}
                    error={errors.q}
                />

                <section className="space-y-3" aria-labelledby="assistants-h">
                    <h2
                        id="assistants-h"
                        tabIndex={-1}
                        data-test="assistants-heading"
                        className="text-lg font-semibold outline-none"
                    >
                        Asisten
                    </h2>
                    <AssistantTable
                        assistants={assistants.data}
                        onRevoke={(id) => {
                            setRevokeId(id);
                            setRevokeOpen(true);
                        }}
                    />
                    {assistants.data.length === 0 && (
                        <p data-test="assistant-empty" className={EMPTY}>
                            {filters.q === null
                                ? 'Belum ada asisten. Buat undangan agar asisten dapat bergabung.'
                                : 'Tidak ada asisten yang cocok. Periksa kata kunci.'}
                        </p>
                    )}
                    <Pagination
                        meta={assistants.meta}
                        links={assistants.links}
                        label="Halaman daftar asisten"
                    />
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
                    <InviteTable
                        invites={invites.data}
                        onRevoke={(id) => {
                            setRevokeInviteId(id);
                            setRevokeInviteOpen(true);
                        }}
                    />
                    {invites.data.length === 0 && (
                        <p data-test="invite-empty" className={EMPTY}>
                            {filters.q === null
                                ? 'Belum ada undangan.'
                                : 'Tidak ada undangan yang cocok. Periksa kata kunci.'}
                        </p>
                    )}
                    <Pagination
                        meta={invites.meta}
                        links={invites.links}
                        label="Halaman daftar undangan"
                    />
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
