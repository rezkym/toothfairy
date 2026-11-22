import { Head, usePage } from '@inertiajs/react';
import { AssistantDelegations } from '@/components/delegations/assistant-delegations';
import type {
    AssistantDelegation,
    Delegation,
    DelegationAssistantOption,
    DelegationDoctorOption,
    DelegationFieldOption,
    DelegationRequest,
    DelegationRequestPrefill,
} from '@/components/delegations/delegation-options';
import { DoctorDelegations } from '@/components/delegations/doctor-delegations';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/staff/delegations';

/**
 * Props `staff/delegations/index` (03-system-design §2.2, D-170, D-173, D-255): sembilan kunci selalu hadir; daftar berpaginasi `{data, links, meta}` (audiens lain: paginator kosong), `filters.q` kata kunci; audiens dokter mengisi
 * `delegations/assistants/requests`, audiens asisten `myDelegations/myRequests/doctorOptions/prefill`.
 */
type Props = {
    delegations: Paginated<Delegation>;
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    requests: Paginated<DelegationRequest>;
    myDelegations: Paginated<AssistantDelegation>;
    myRequests: Paginated<DelegationRequest>;
    filters: { q: string | null };
    doctorOptions: DelegationDoctorOption[];
    prefill: DelegationRequestPrefill | null;
};

/**
 * `staff/delegations/index` (design/06 §4, ACCESS-10, D-32). Audiens dokter = role `doctor` + `assistants.manage` (sama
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
                    query={props.filters.q}
                />
            ) : (
                <AssistantDelegations
                    myDelegations={props.myDelegations}
                    myRequests={props.myRequests}
                    doctorOptions={props.doctorOptions}
                    fields={props.fields}
                    prefill={props.prefill}
                    query={props.filters.q}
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
