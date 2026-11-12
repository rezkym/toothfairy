import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type {
    Delegation,
    DelegationAssistantOption,
    DelegationFieldOption,
} from '@/components/delegations/delegation-options';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { GrantDelegationSheet } from '@/components/delegations/grant-delegation-sheet';
import { RevokeDelegationDialog } from '@/components/delegations/revoke-delegation-dialog';
import { focusTrigger } from '@/components/form-sheet';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/staff/delegations';

/** Props `staff/delegations/index` untuk dokter (03-system-design §2.2, D-170, D-171). */
type Props = {
    delegations: Delegation[];
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
};

/**
 * `staff/delegations/index` tampilan dokter (design/06 §4, ACCESS-10; teks D-171): tabel delegasi, tombol "Beri delegasi"
 * (form di sheet), "Cabut" per baris → dialog konfirmasi. Tampilan asisten dan seksi "Permintaan" = MT-T6.3a-02.
 */
export default function Delegations({
    delegations,
    assistants,
    fields,
}: Props) {
    const [isGrantOpen, setGrantOpen] = useState(false);
    const [isRevokeOpen, setRevokeOpen] = useState(false);
    // Disimpan sebagai ID: isi dialog diambil dari props terbaru (pola D-87).
    const [revokeId, setRevokeId] = useState<number | null>(null);
    const revokeTarget =
        delegations.find((item) => item.id === revokeId) ?? null;
    const hasAssistant = assistants.length > 0;

    return (
        <>
            <Head title="Delegasi" />

            <div className="space-y-8">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Delegasi
                    </h1>
                    <div className="flex flex-col gap-2 md:ml-auto md:items-end">
                        <Button
                            type="button"
                            data-test="grant-delegation-button"
                            disabled={!hasAssistant}
                            className="h-11 w-full md:h-10 md:w-auto"
                            onClick={() => setGrantOpen(true)}
                        >
                            <Plus aria-hidden />
                            Beri delegasi
                        </Button>
                        {!hasAssistant && (
                            <p
                                data-test="no-assistant-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Belum ada asisten aktif. Undang asisten di
                                halaman Asisten.
                            </p>
                        )}
                    </div>
                </header>

                <section className="space-y-3" aria-labelledby="delegations-h">
                    <h2
                        id="delegations-h"
                        tabIndex={-1}
                        data-test="delegations-heading"
                        className="text-lg font-semibold outline-none"
                    >
                        Delegasi
                    </h2>
                    <DelegationTable
                        delegations={delegations}
                        onRevoke={(id) => {
                            setRevokeId(id);
                            setRevokeOpen(true);
                        }}
                    />
                </section>
            </div>

            <GrantDelegationSheet
                assistants={assistants}
                fields={fields}
                open={isGrantOpen}
                onOpenChange={setGrantOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'grant-delegation-button')
                }
            />

            <RevokeDelegationDialog
                target={revokeTarget}
                open={isRevokeOpen}
                onOpenChange={setRevokeOpen}
                onCloseAutoFocus={(event) => {
                    // Pemicu hilang bila baris berubah ke Dicabut: fokus ke judul seksi (pola D-87).
                    event.preventDefault();
                    (
                        document.querySelector<HTMLElement>(
                            `[data-test="revoke-delegation-${revokeId}"]`,
                        ) ??
                        document.querySelector<HTMLElement>(
                            '[data-test="delegations-heading"]',
                        )
                    )?.focus();
                }}
            />
        </>
    );
}

Delegations.layout = {
    breadcrumbs: [
        {
            title: 'Delegasi',
            href: index(),
        },
    ],
};
