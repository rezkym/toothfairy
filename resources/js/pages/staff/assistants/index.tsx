import { Head, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    ASSISTANT_KEYS,
    INVITE_KEYS,
} from '@/components/assistants/assistant-options';
import type {
    Assistant,
    Invite,
} from '@/components/assistants/assistant-options';
import { AssistantTable } from '@/components/assistants/assistant-table';
import {
    AssistantsViewSwitch,
    readView,
    viewQuery,
} from '@/components/assistants/assistants-view-switch';
import { InviteDialog } from '@/components/assistants/invite-dialog';
import type {
    BranchOption,
    InviteSettings,
} from '@/components/assistants/invite-dialog';
import { InviteTable } from '@/components/assistants/invite-table';
import { RevokeDialog } from '@/components/assistants/revoke-dialog';
import { RevokeInviteDialog } from '@/components/assistants/revoke-invite-dialog';
import { parseQuery } from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { index } from '@/routes/staff/assistants';

type Props = {
    assistants: Paginated<Assistant>;
    invites: Paginated<Invite>;
    filters: { q: string | null };
    branches: BranchOption[];
    inviteSettings: InviteSettings;
};

/**
 * `staff/assistants/index` (design/06 §4, ACCESS-03; teks D-84): tabel asisten (nama, cabang, badge
 * `AssignmentStatus`, sejak) dan seksi "Undangan" (kode tersamar, cabang, badge `InviteStatus`, kedaluwarsa).
 * Mulai 768px keduanya berdampingan di bawah satu bar cari, tiap kolom dengan judul, tabel, dan paginasinya sendiri; bentuk
 * tabel mengikuti lebar kolom (layout container, D-330). Di ponsel satu daftar sekali waktu lewat segmen (`?tab=undangan`). Tombol "Buat undangan" membuka dialog yang menampilkan kode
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
    const { url, props } = usePage();
    const { errors } = props;
    const view = readView(parseQuery(url));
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
    // Pemulihan segmen setelah batal undangan (lihat `keepView`); fokus dialog menunggunya.
    const viewRestored = useRef<Promise<void> | null>(null);

    /**
     * Server mengarahkan ulang ke `staff.assistants.index` tanpa query setelah batal undangan, sehingga `?tab=undangan` hilang dan
     * di ponsel tampilan loncat ke daftar Asisten (judul Undangan jadi `display:none`, fokus jatuh ke body). Kunci `tab` dipulihkan
     * dengan satu kunjungan `replace`; kunci lain (halaman, cari, urut) sengaja tidak dipulihkan seperti sebelumnya (D-330).
     */
    function keepView(): void {
        const query = parseQuery(
            window.location.pathname + window.location.search,
        );

        if (readView(query) === view) {
            return;
        }

        viewRestored.current = new Promise((resolve) => {
            router.get(index().url, viewQuery(query, view), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onFinish: () => resolve(),
            });
        });
    }

    /** Fokus setelah dialog menutup, menunggu pemulihan segmen bila ada (D-87, D-249). */
    function focusAfterClose(...selectors: string[]): void {
        void (viewRestored.current ?? Promise.resolve()).then(() => {
            viewRestored.current = null;
            selectors
                .map((selector) =>
                    document.querySelector<HTMLElement>(selector),
                )
                .find((element) => element !== null)
                ?.focus();
        });
    }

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

                <DataTableToolbar
                    url={index().url}
                    pageKeys={[ASSISTANT_KEYS.page, INVITE_KEYS.page]}
                    search={{
                        id: 'assistant-search',
                        label: 'Cari',
                        placeholder: 'Cari nama asisten atau cabang',
                        error: errors.q,
                    }}
                />

                <AssistantsViewSwitch
                    assistantsTotal={assistants.meta.total}
                    invitesTotal={invites.meta.total}
                />

                <div className="grid gap-y-8 md:grid-cols-2 md:items-start md:gap-x-4">
                    <section
                        className={cn(
                            'min-w-0 space-y-3',
                            view !== 'asisten' && 'hidden md:block',
                        )}
                        aria-labelledby="assistants-h"
                    >
                        <h2
                            id="assistants-h"
                            tabIndex={-1}
                            data-test="assistants-heading"
                            className="text-lg font-semibold outline-none max-md:sr-only"
                        >
                            Asisten
                        </h2>
                        <AssistantTable
                            assistants={assistants}
                            isFiltered={filters.q !== null}
                            onRevoke={(id) => {
                                setRevokeId(id);
                                setRevokeOpen(true);
                            }}
                        />
                    </section>

                    <section
                        className={cn(
                            'min-w-0 space-y-3',
                            view !== 'undangan' && 'hidden md:block',
                        )}
                        aria-labelledby="invites-h"
                    >
                        <h2
                            id="invites-h"
                            tabIndex={-1}
                            data-test="invites-heading"
                            className="text-lg font-semibold outline-none max-md:sr-only"
                        >
                            Undangan
                        </h2>
                        <InviteTable
                            invites={invites}
                            isFiltered={filters.q !== null}
                            onRevoke={(id) => {
                                setRevokeInviteId(id);
                                setRevokeInviteOpen(true);
                            }}
                        />
                    </section>
                </div>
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
                    focusAfterClose(
                        `[data-test="revoke-assignment-${revokeId}"]`,
                        '[data-test="assistants-heading"]',
                    );
                }}
            />

            <RevokeInviteDialog
                target={revokeInviteTarget}
                open={isRevokeInviteOpen}
                onOpenChange={setRevokeInviteOpen}
                onSuccess={keepView}
                onCloseAutoFocus={(event) => {
                    // Pemicu hilang bila undangan menjadi Dicabut: fokus ke judul seksi Undangan agar tidak jatuh ke body (D-87).
                    event.preventDefault();
                    focusAfterClose(
                        `[data-test="revoke-invite-${revokeInviteId}"]`,
                        '[data-test="invites-heading"]',
                    );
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
