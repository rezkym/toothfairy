import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { OpenRequestTrigger } from '@/components/delegations/delegation-actions-context';
import {
    DelegationDetailDialog,
    delegationDetail,
} from '@/components/delegations/delegation-detail-dialog';
import {
    DELEGATION_KEYS,
    REQUEST_KEYS,
} from '@/components/delegations/delegation-options';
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
import { DelegationsLayout } from '@/components/delegations/delegations-layout';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { approve } from '@/routes/staff/delegation-requests';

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
 * Tampilan dokter `staff/delegations/index` (design/06 §4, D-332): Delegasi (kiri) dan Permintaan (kanan, selalu tampil)
 * berdampingan lewat `DelegationsLayout`.
 * - Detail delegasi: dialog, dibuka dari tombol "Detail" di bentuk tabel.
 * - Detail permintaan: sheet; "Setujui" apa adanya atau "Tolak" → dialog catatan (D-172, D-174).
 * - "Beri delegasi" (form di sheet) dan "Cabut" per baris → dialog (D-171).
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
    // Dialog detail delegasi (D-332): ID saja, isi dari props terbaru (pola D-87).
    const [detailId, setDetailId] = useState<number | null>(null);
    const [isDetailOpen, setDetailOpen] = useState(false);
    // Pemicu yang membuka sheet permintaan (nama/baris atau tombol "Detail"): fokus kembali ke pemicu itu (D-87, D-332).
    const [sheetTrigger, setSheetTrigger] = useState<OpenRequestTrigger | null>(
        null,
    );
    const [rejectOpen, setRejectOpen] = useState(false);
    const [approveError, setApproveError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const revokeTarget =
        delegations.data.find((item) => item.id === revokeId) ?? null;
    const detailTarget =
        delegations.data.find((item) => item.id === detailId) ?? null;
    const selected = sheet.request;
    const hasAssistant = assistants.length > 0;
    // Setelah diputuskan baris hilang: fokus ke judul seksi Permintaan. Seksi itu selalu dirender untuk dokter (D-332),
    // jadi judulnya selalu ada dan tidak perlu cadangan lain.
    const requestsHeading = 'delegation-requests-heading';

    // Pemicu yang membuka sheet didahulukan, lalu pemicu lainnya, lalu judul seksi (baris hilang setelah diputuskan).
    const nameTrigger = `view-delegation-request-${selected?.id}`;
    const detailTrigger = `view-delegation-request-detail-${selected?.id}`;
    const requestTriggers =
        sheetTrigger === 'detail'
            ? [detailTrigger, nameTrigger]
            : [nameTrigger, detailTrigger];

    function openRequest(id: number, trigger?: OpenRequestTrigger) {
        setSheetTrigger(trigger ?? null);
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
                searchPlaceholder="Cari nama asisten atau cabang"
                pageKeys={[DELEGATION_KEYS.page, REQUEST_KEYS.page]}
                delegationsTotal={delegations.meta.total}
                requestsTotal={requests.meta.total}
                delegations={
                    <DelegationTable
                        delegations={delegations}
                        isFiltered={query !== null}
                        onRevoke={(id) => {
                            setRevokeId(id);
                            setRevokeOpen(true);
                        }}
                        onDetail={(id) => {
                            setDetailId(id);
                            setDetailOpen(true);
                        }}
                    />
                }
                requests={
                    <DelegationRequestTable
                        requests={requests}
                        isFiltered={query !== null}
                        onOpen={openRequest}
                    />
                }
            />

            <DelegationDetailDialog
                detail={detailTarget ? delegationDetail(detailTarget) : null}
                open={isDetailOpen}
                onOpenChange={setDetailOpen}
                onCloseAutoFocus={(event) =>
                    focusFirst(event, [
                        `view-delegation-detail-${detailId}`,
                        'delegations-heading',
                    ])
                }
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
                    focusFirst(event, [...requestTriggers, requestsHeading])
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
                        ...requestTriggers,
                        requestsHeading,
                    ])
                }
            />
        </>
    );
}
