import { Plus } from 'lucide-react';
import { useState } from 'react';
import type {
    AssistantDelegation,
    DelegationAttention,
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationFilters,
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
import { DelegationsLayout } from '@/components/delegations/delegations-layout';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';

/**
 * Tampilan asisten `staff/delegations/index` (domains/06-clinical-records/ui.md §2.6, teks D-174, D-333): tombol utama "Minta izin edit" (form di sheet),
 * tab Delegasi (tabel delegasi miliknya, tanpa Cabut) dan Permintaan (status + catatan penolakan) lewat
 * `DelegationsLayout`, masing-masing dengan kata cari dan paginasi sendiri. Prefill
 * dari tab Visibilitas (D-173) membuka sheet saat halaman dimuat; `router.post` mempertahankan state sehingga sheet tidak
 * terbuka lagi setelah kirim/tutup.
 */
export function AssistantDelegations({
    myDelegations,
    myRequests,
    doctorOptions,
    fields,
    prefill,
    filters,
    attention,
}: {
    myDelegations: Paginated<AssistantDelegation>;
    myRequests: Paginated<DelegationRequest>;
    doctorOptions: DelegationDoctorOption[];
    fields: DelegationFieldOption[];
    prefill: DelegationRequestPrefill | null;
    filters: DelegationFilters;
    attention: DelegationAttention;
}) {
    const [isRequestOpen, setRequestOpen] = useState(prefill !== null);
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
                delegations={{
                    pageKey: MY_DELEGATION_KEYS.page,
                    searchKey: MY_DELEGATION_KEYS.search,
                    searchPlaceholder: 'Cari nama dokter atau cabang',
                    attention: attention.delegations,
                    table: (
                        <AssistantDelegationTable
                            delegations={myDelegations}
                            isFiltered={filters.my_delegations_q !== null}
                        />
                    ),
                }}
                requests={{
                    pageKey: MY_REQUEST_KEYS.page,
                    searchKey: MY_REQUEST_KEYS.search,
                    searchPlaceholder: 'Cari nama dokter atau cabang',
                    attention: attention.requests,
                    table: (
                        <MyDelegationRequestList
                            requests={myRequests}
                            isFiltered={filters.my_requests_q !== null}
                        />
                    ),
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
