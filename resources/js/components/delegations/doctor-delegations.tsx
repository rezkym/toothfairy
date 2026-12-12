import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import {
    DELEGATION_KEYS,
    REQUEST_KEYS,
} from '@/components/delegations/delegation-options';
import type {
    Delegation,
    DelegationAssistantOption,
    DelegationAttention,
    DelegationFieldOption,
    DelegationFilters,
    DelegationRequest,
} from '@/components/delegations/delegation-options';
import { DelegationRequestSheet } from '@/components/delegations/delegation-request-sheet';
import { DelegationRequestTable } from '@/components/delegations/delegation-request-table';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { GrantDelegationSheet } from '@/components/delegations/grant-delegation-sheet';
import { RejectDelegationRequestDialog } from '@/components/delegations/reject-delegation-request-dialog';
import { RevokeDelegationDialog } from '@/components/delegations/revoke-delegation-dialog';
import { DelegationsLayout } from '@/components/delegations/delegations-layout';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { approve } from '@/routes/staff/delegation-requests';

/**
 * Fokus ke elemen `data-test` pertama yang masih ada (pola D-87/D-122): pemicu bisa hilang setelah baris berubah atau
 * permintaan diputuskan, jadi jatuh ke pemicu tab berikutnya (tab menjadi judul seksi, D-333).
 */
function focusFirst(event: Event, testIds: string[]): void {
    event.preventDefault();
    testIds
        .map((id) => document.querySelector<HTMLElement>(`[data-test="${id}"]`))
        .find((element) => element !== null)
        ?.focus();
}

/**
 * Tampilan dokter `staff/delegations/index` (domains/06-clinical-records/ui.md §2.6, D-333): tab Delegasi dan Permintaan (selalu ada) lewat
 * `DelegationsLayout`, masing-masing dengan kata cari dan paginasi sendiri.
 * - Detail permintaan: sheet dari nama/baris; "Setujui" apa adanya atau "Tolak" → dialog catatan (D-172, D-174).
 * - "Beri delegasi" (form di sheet) dan "Cabut" per baris → dialog (D-171).
 */
export function DoctorDelegations({
    delegations,
    assistants,
    fields,
    requests,
    filters,
    attention,
}: {
    delegations: Paginated<Delegation>;
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    requests: Paginated<DelegationRequest>;
    filters: DelegationFilters;
    attention: DelegationAttention;
}) {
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
    // Setelah diputuskan baris hilang: fokus ke pemicu tab Permintaan, yang selalu ada untuk dokter (D-333).
    const requestsTab = 'delegations-tab-permintaan';
    const requestTrigger = `view-delegation-request-${selected?.id}`;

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
                // 422 `delegation_request`/`requested_valid_until` (D-172) → alert danger di sheet (design/04-components/05-overlays-feedback.md §7).
                onError: (received) =>
                    setApproveError(Object.values(received)[0] ?? null),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <DelegationsLayout
                action={
                    <>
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
                    </>
                }
                delegations={{
                    pageKey: DELEGATION_KEYS.page,
                    searchKey: DELEGATION_KEYS.search,
                    searchPlaceholder: 'Cari nama asisten atau cabang',
                    attention: attention.delegations,
                    table: (
                        <DelegationTable
                            delegations={delegations}
                            isFiltered={filters.delegations_q !== null}
                            onRevoke={(id) => {
                                setRevokeId(id);
                                setRevokeOpen(true);
                            }}
                        />
                    ),
                }}
                requests={{
                    pageKey: REQUEST_KEYS.page,
                    searchKey: REQUEST_KEYS.search,
                    searchPlaceholder: 'Cari nama asisten atau cabang',
                    attention: attention.requests,
                    table: (
                        <DelegationRequestTable
                            requests={requests}
                            isFiltered={filters.requests_q !== null}
                            onOpen={openRequest}
                        />
                    ),
                }}
            />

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
                    // Pemicu hilang bila baris berubah ke Dicabut: fokus ke pemicu tab Delegasi (pola D-87).
                    focusFirst(event, [
                        `revoke-delegation-${revokeId}`,
                        'delegations-tab-delegasi',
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
                    focusFirst(event, [requestTrigger, requestsTab])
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
                        requestTrigger,
                        requestsTab,
                    ])
                }
            />
        </>
    );
}
