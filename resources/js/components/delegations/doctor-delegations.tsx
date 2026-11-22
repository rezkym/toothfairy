import { router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type {
    Delegation,
    DelegationAssistantOption,
    DelegationFieldOption,
    DelegationRequest,
} from '@/components/delegations/delegation-options';
import { DelegationRequestSheet } from '@/components/delegations/delegation-request-sheet';
import { DelegationRequestTable } from '@/components/delegations/delegation-request-table';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { GrantDelegationSheet } from '@/components/delegations/grant-delegation-sheet';
import { RejectDelegationRequestDialog } from '@/components/delegations/reject-delegation-request-dialog';
import { RevokeDelegationDialog } from '@/components/delegations/revoke-delegation-dialog';
import { focusTrigger } from '@/components/form-sheet';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { SearchField } from '@/components/search-field';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { approve } from '@/routes/staff/delegation-requests';
import { index } from '@/routes/staff/delegations';

/**
 * Fokus ke elemen `data-test` pertama yang masih ada (pola D-87/D-122): pemicu bisa hilang setelah baris berubah atau
 * permintaan diputuskan, jadi jatuh ke judul seksi berikutnya.
 */
function focusFirst(event: Event, testIds: string[]): void {
    event.preventDefault();
    testIds
        .map((id) => document.querySelector<HTMLElement>(`[data-test="${id}"]`))
        .find((element) => element !== null)
        ?.focus();
}

/**
 * Tampilan dokter `staff/delegations/index` (design/06 §4): seksi "Permintaan" (hanya bila ada yang menunggu, D-173) di atas
 * tabel delegasi; detail permintaan di sheet → "Setujui" apa adanya / "Tolak" → dialog catatan (D-172, D-174); "Beri
 * delegasi" (form di sheet) dan "Cabut" per baris → dialog (D-171).
 */
export function DoctorDelegations({
    delegations,
    assistants,
    fields,
    requests,
    query,
}: {
    delegations: Paginated<Delegation>;
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    requests: Paginated<DelegationRequest>;
    query: string | null;
}) {
    const { errors } = usePage().props;
    const [isGrantOpen, setGrantOpen] = useState(false);
    const [isRevokeOpen, setRevokeOpen] = useState(false);
    // Disimpan sebagai ID: isi dialog/sheet diambil dari props terbaru (pola D-87).
    const [revokeId, setRevokeId] = useState<number | null>(null);
    // Salinan permintaan saat sheet dibuka (pola D-158): bila permintaan sudah diputuskan di tempat lain, baris hilang dari
    // props tetapi sheet tetap menampilkan isinya beserta alert 422 (D-172).
    const [sheet, setSheet] = useState<{
        open: boolean;
        request: DelegationRequest | null;
    }>({ open: false, request: null });
    const [rejectOpen, setRejectOpen] = useState(false);
    const [approveError, setApproveError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const revokeTarget =
        delegations.data.find((item) => item.id === revokeId) ?? null;
    const selected = sheet.request;
    const hasAssistant = assistants.length > 0;
    // Setelah diputuskan baris hilang: fokus ke judul seksi yang tersisa.
    const fallbackFocus = [
        'delegation-requests-heading',
        'delegations-heading',
    ];

    function openRequest(id: number) {
        const request = requests.data.find((item) => item.id === id) ?? null;
        setApproveError((current) =>
            sheet.request?.id === id ? current : null,
        );
        setSheet({ open: true, request });
    }

    function approveRequest(request: DelegationRequest) {
        router.post(
            approve.url(request.id),
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setApproveError(null);
                },
                // Toast sukses datang dari flash server (`page.flash.toast`, D-172).
                onSuccess: () =>
                    setSheet((state) => ({ ...state, open: false })),
                // 422 `delegation_request`/`requested_valid_until` (D-172) → alert danger di sheet (design/04 §9.4).
                onError: (received) =>
                    setApproveError(Object.values(received)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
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

                <SearchField
                    id="delegation-search"
                    label="Cari"
                    placeholder="Cari nama asisten atau cabang"
                    url={index().url}
                    value={query}
                    maxLength={LIST_SEARCH_MAX_LENGTH}
                    error={errors.q}
                />

                {(requests.meta.total > 0 || query !== null) && (
                    <section
                        className="space-y-3"
                        aria-labelledby="delegation-requests-h"
                    >
                        <h2
                            id="delegation-requests-h"
                            tabIndex={-1}
                            data-test="delegation-requests-heading"
                            className="text-lg font-semibold outline-none"
                        >
                            Permintaan
                        </h2>
                        {requests.data.length === 0 ? (
                            <p
                                data-test="delegation-request-empty"
                                className="text-sm text-muted-foreground"
                            >
                                Tidak ada permintaan yang cocok. Periksa kata
                                kunci.
                            </p>
                        ) : (
                            <DelegationRequestTable
                                requests={requests.data}
                                onOpen={openRequest}
                            />
                        )}
                        <Pagination
                            meta={requests.meta}
                            links={requests.links}
                            label="Halaman daftar permintaan delegasi"
                        />
                    </section>
                )}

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
                        delegations={delegations.data}
                        isFiltered={query !== null}
                        onRevoke={(id) => {
                            setRevokeId(id);
                            setRevokeOpen(true);
                        }}
                    />
                    <Pagination
                        meta={delegations.meta}
                        links={delegations.links}
                        label="Halaman daftar delegasi"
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
                onCloseAutoFocus={(event) =>
                    // Pemicu hilang bila baris berubah ke Dicabut: fokus ke judul seksi (pola D-87).
                    focusFirst(event, [
                        `revoke-delegation-${revokeId}`,
                        'delegations-heading',
                    ])
                }
            />

            <DelegationRequestSheet
                request={selected}
                open={sheet.open && selected !== null}
                error={approveError}
                processing={processing}
                onOpenChange={(open) =>
                    setSheet((state) => ({ ...state, open }))
                }
                onCloseAutoFocus={(event) =>
                    focusFirst(event, [
                        `view-delegation-request-${selected?.id}`,
                        ...fallbackFocus,
                    ])
                }
                onApprove={() => selected && approveRequest(selected)}
                onReject={() => setRejectOpen(true)}
            />

            <RejectDelegationRequestDialog
                target={selected}
                open={rejectOpen}
                onOpenChange={setRejectOpen}
                onRejected={() =>
                    setSheet((state) => ({ ...state, open: false }))
                }
                onCloseAutoFocus={(event) =>
                    focusFirst(event, [
                        'reject-delegation-request-button',
                        `view-delegation-request-${selected?.id}`,
                        ...fallbackFocus,
                    ])
                }
            />
        </>
    );
}
