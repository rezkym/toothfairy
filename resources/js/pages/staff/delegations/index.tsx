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
import { index } from '@/routes/staff/delegations';

/**
 * Props `staff/delegations/index` (03-system-design §2.2, D-170, D-173): delapan kunci selalu hadir; audiens dokter mengisi
 * `delegations/assistants/requests`, audiens asisten `myDelegations/myRequests/doctorOptions/prefill`.
 */
type Props = {
    delegations: Delegation[];
    assistants: DelegationAssistantOption[];
    fields: DelegationFieldOption[];
    requests: DelegationRequest[];
    myDelegations: AssistantDelegation[];
    myRequests: DelegationRequest[];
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
                />
            ) : (
                <AssistantDelegations
                    myDelegations={props.myDelegations}
                    myRequests={props.myRequests}
                    doctorOptions={props.doctorOptions}
                    fields={props.fields}
                    prefill={props.prefill}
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
