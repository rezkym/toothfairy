import { useSessionActions } from '@/components/sessions/session-context';
import {
    isAffected,
    SESSION_STATE_TONE,
    sessionLabel,
} from '@/components/sessions/session-options';
import type { Session } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

const NO_VALUE = '—';

function useSessionDoctor(session: Session) {
    const { doctors } = useSessionActions();

    return doctors.find((doctor) => doctor.id === session.doctor_id);
}

export function SessionDoctorCell({ session }: { session: Session }) {
    return useSessionDoctor(session)?.display_name ?? NO_VALUE;
}

export function SessionBranchCell({ session }: { session: Session }) {
    return (
        useSessionDoctor(session)?.branches.find(
            (branch) => branch.id === session.branch_id,
        )?.name ?? NO_VALUE
    );
}

/** Badge status sesi + "Terdampak" bila daftar terdampak tidak kosong (SCHED-12, D-103). */
export function SessionStatusCell({ session }: { session: Session }) {
    return (
        <div className="flex flex-wrap justify-end gap-1 md:justify-start">
            <Badge tone={SESSION_STATE_TONE[session.state] ?? 'neutral'}>
                {session.state_label}
            </Badge>
            {isAffected(session) && (
                <Badge
                    tone="warning"
                    data-test={`session-${session.id}-affected`}
                >
                    Terdampak
                </Badge>
            )}
        </div>
    );
}

export function SessionEditCell({ session }: { session: Session }) {
    const { onEdit } = useSessionActions();

    return (
        <Button
            type="button"
            variant="outline"
            aria-label={`Ubah ${sessionLabel(session)}`}
            data-test={`edit-session-${session.id}`}
            className="h-11 md:h-8"
            onClick={() => onEdit(session.id)}
        >
            Ubah
        </Button>
    );
}
