import { usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import type {
    AssistantDelegation,
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationRequest,
    DelegationRequestPrefill,
} from '@/components/delegations/delegation-options';
import { DelegationTable } from '@/components/delegations/delegation-table';
import { MyDelegationRequestList } from '@/components/delegations/my-delegation-request-list';
import { RequestDelegationSheet } from '@/components/delegations/request-delegation-sheet';
import { focusTrigger } from '@/components/form-sheet';
import { LIST_SEARCH_MAX_LENGTH } from '@/components/list-search';
import type { Paginated } from '@/components/paginated';
import { SearchField } from '@/components/search-field';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { index } from '@/routes/staff/delegations';

/**
 * Tampilan asisten `staff/delegations/index` (design/06 §4, teks D-174): tombol utama "Minta izin edit" (form di sheet),
 * seksi "Delegasi" (tabel delegasi miliknya, tanpa Cabut) lalu seksi "Permintaan" (status + catatan penolakan). Prefill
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
    const { errors } = usePage().props;
    const [isRequestOpen, setRequestOpen] = useState(prefill !== null);
    const hasDoctorOption = doctorOptions.length > 0;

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
                    </div>
                </header>

                <SearchField
                    id="delegation-search"
                    label="Cari"
                    placeholder="Cari nama dokter atau cabang"
                    url={index().url}
                    value={query}
                    maxLength={LIST_SEARCH_MAX_LENGTH}
                    error={errors.q}
                />

                <section className="space-y-3" aria-labelledby="delegations-h">
                    <h2
                        id="delegations-h"
                        data-test="delegations-heading"
                        className="text-lg font-semibold"
                    >
                        Delegasi
                    </h2>
                    <DelegationTable
                        audience="assistant"
                        delegations={myDelegations.data}
                        isFiltered={query !== null}
                    />
                    <Pagination
                        meta={myDelegations.meta}
                        links={myDelegations.links}
                        label="Halaman daftar delegasi"
                    />
                </section>

                <section
                    className="space-y-3"
                    aria-labelledby="delegation-requests-h"
                >
                    <h2
                        id="delegation-requests-h"
                        data-test="delegation-requests-heading"
                        className="text-lg font-semibold"
                    >
                        Permintaan
                    </h2>
                    <MyDelegationRequestList
                        requests={myRequests.data}
                        isFiltered={query !== null}
                    />
                    <Pagination
                        meta={myRequests.meta}
                        links={myRequests.links}
                        label="Halaman daftar permintaan saya"
                    />
                </section>
            </div>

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
