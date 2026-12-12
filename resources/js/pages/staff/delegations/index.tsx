import { Head, usePage } from '@inertiajs/react';
import { AssistantDelegations } from '@/components/delegations/assistant-delegations';
import type {
    AssistantDelegation,
    Delegation,
    DelegationAssistantOption,
    DelegationAttention,
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationFilters,
    DelegationRequest,
    DelegationRequestPrefill,
} from '@/components/delegations/delegation-options';
import { DoctorDelegations } from '@/components/delegations/doctor-delegations';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Props `staff/delegations/index` (domains/06-clinical-records/backend.md §5.2, D-170, D-173, D-255, D-333): sepuluh kunci selalu hadir; daftar berpaginasi `{data, links, meta}` (audiens lain: paginator kosong),
 * `filters` = kata cari tiap daftar (`delegations_q`, `requests_q`, `my_delegations_q`, `my_requests_q`), `attention` = angka pil tab (tidak ikut hasil cari);
 * audiens dokter mengisi `delegations/assistants/requests`, audiens asisten `myDelegations/myRequests/doctorOptions/prefill`.
 */
type Props = {
    delegations: Paginated<Delegation>;
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    requests: Paginated<DelegationRequest>;
    myDelegations: Paginated<AssistantDelegation>;
    myRequests: Paginated<DelegationRequest>;
    filters: DelegationFilters;
    attention: DelegationAttention;
    doctorOptions: DelegationDoctorOption[];
    prefill: DelegationRequestPrefill | null;
};

/**
 * `staff/delegations/index` (domains/06-clinical-records/ui.md §2.6, ACCESS-10, D-32). Audiens dokter = role `doctor` + `assistants.manage` (sama
 * dengan jalur dokter Policy `viewAny`, D-170/D-173; multi-role memakai audiens dokter); selain itu audiens asisten.
 * Hanya pemilihan tampilan: server tetap mengirim props sesuai Policy.
 */
export default function Delegations(props: Props) {
    const { auth } = usePage().props;
    const isDoctor =
        auth.user.roles.includes('doctor') &&
        auth.user.permissions.includes('assistants.manage');

    return (
        <>
            <Head title="Delegasi" />

            {isDoctor ? (
                <DoctorDelegations
                    delegations={props.delegations}
                    assistants={props.assistants}
                    fields={props.fields}
                    requests={props.requests}
                    filters={props.filters}
                    attention={props.attention}
                />
            ) : (
                <AssistantDelegations
                    myDelegations={props.myDelegations}
                    myRequests={props.myRequests}
                    doctorOptions={props.doctorOptions}
                    fields={props.fields}
                    prefill={props.prefill}
                    filters={props.filters}
                    attention={props.attention}
                />
            )}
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
