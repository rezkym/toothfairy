import { Plus } from 'lucide-react';
import { useState } from 'react';
import type {
    AssistantDelegation,
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationRequest,
    DelegationRequestPrefill,
} from '@/components/delegations/delegation-options';
import {
    MY_DELEGATION_KEYS,
    MY_REQUEST_KEYS,
} from '@/components/delegations/delegation-options';
import { AssistantDelegationTable } from '@/components/delegations/assistant-delegation-table';
import { MyDelegationRequestList } from '@/components/delegations/my-delegation-request-list';
import { RequestDelegationSheet } from '@/components/delegations/request-delegation-sheet';
import {
    DelegationDetailDialog,
    delegationDetail,
    requestDetail,
} from '@/components/delegations/delegation-detail-dialog';
import { DelegationsLayout } from '@/components/delegations/delegations-layout';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';

/**
 * Tampilan asisten `staff/delegations/index` (design/06 §4, teks D-174, D-332): tombol utama "Minta izin edit" (form di sheet),
 * Delegasi (tabel delegasi miliknya, tanpa Cabut) dan Permintaan (status + catatan penolakan) berdampingan lewat
 * `DelegationsLayout`; "Detail" di bentuk tabel membuka dialog detail. Prefill
 * dari tab Visibilitas (D-173) membuka sheet saat halaman dimuat; `router.post` mempertahankan state sehingga sheet tidak
 * terbuka lagi setelah kirim/tutup.
 */
export function AssistantDelegations({
    myDelegations,
    myRequests,
    doctorOptions,
    fields,
    prefill,
    query,
}: {
    myDelegations: Paginated<AssistantDelegation>;
    myRequests: Paginated<DelegationRequest>;
    doctorOptions: DelegationDoctorOption[];
    fields: DelegationFieldOption[];
    prefill: DelegationRequestPrefill | null;
    query: string | null;
}) {
    const [isRequestOpen, setRequestOpen] = useState(prefill !== null);
    // Dialog detail (D-332): jenis + ID saja, isi dari props terbaru (pola D-87).
    const [target, setTarget] = useState<{
        kind: 'delegation' | 'request';
        id: number;
    } | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const delegationTarget =
        target?.kind === 'delegation'
            ? (myDelegations.data.find((item) => item.id === target.id) ?? null)
            : null;
    const requestTarget =
        target?.kind === 'request'
            ? (myRequests.data.find((item) => item.id === target.id) ?? null)
            : null;
    const detail = delegationTarget
        ? delegationDetail(delegationTarget)
        : requestTarget
          ? requestDetail(requestTarget, 'assistant')
          : null;
    function openDetail(kind: 'delegation' | 'request', id: number) {
        setTarget({ kind, id });
        setDetailOpen(true);
    }
    const hasDoctorOption = doctorOptions.length > 0;

    return (
        <>
            <DelegationsLayout
                action={
                    <>
                        <Button
                            type="button"
                            data-test="request-delegation-button"
                            disabled={!hasDoctorOption}
                            className="h-11 w-full md:h-10 md:w-auto"
                            onClick={() => setRequestOpen(true)}
                        >
                            <Plus aria-hidden />
                            Minta izin edit
                        </Button>
                        {!hasDoctorOption && (
                            <p
                                data-test="no-doctor-option-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Belum ada penugasan aktif dengan dokter.
                            </p>
                        )}
                    </>
                }
                searchPlaceholder="Cari nama dokter atau cabang"
                pageKeys={[MY_DELEGATION_KEYS.page, MY_REQUEST_KEYS.page]}
                delegationsTotal={myDelegations.meta.total}
                requestsTotal={myRequests.meta.total}
                delegations={
                    <AssistantDelegationTable
                        delegations={myDelegations}
                        isFiltered={query !== null}
                        onDetail={(id) => openDetail('delegation', id)}
                    />
                }
                requests={
                    <MyDelegationRequestList
                        requests={myRequests}
                        isFiltered={query !== null}
                        onDetail={(id) => openDetail('request', id)}
                    />
                }
            />

            <DelegationDetailDialog
                detail={detail}
                open={detailOpen}
                onOpenChange={setDetailOpen}
                onCloseAutoFocus={(event) => {
                    // Pemicu hilang bila baris berubah: jatuh ke judul seksi (pola D-87).
                    event.preventDefault();
                    const prefix =
                        target?.kind === 'request'
                            ? 'view-my-delegation-request-detail'
                            : 'view-delegation-detail';
                    (
                        document.querySelector<HTMLElement>(
                            `[data-test="${prefix}-${target?.id}"]`,
                        ) ??
                        document.querySelector<HTMLElement>(
                            `[data-test="${target?.kind === 'request' ? 'delegation-requests-heading' : 'delegations-heading'}"]`,
                        )
                    )?.focus();
                }}
            />

            <RequestDelegationSheet
                doctorOptions={doctorOptions}
                fields={fields}
                prefill={prefill}
                open={isRequestOpen}
                onOpenChange={setRequestOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'request-delegation-button')
                }
            />
        </>
    );
}
