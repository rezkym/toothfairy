import { useRevokeAction } from '@/components/assistants/revoke-action-context';
import type {
    Assistant,
    Invite,
} from '@/components/assistants/assistant-options';
import { Button } from '@/components/ui/button';

const REVOKE_BUTTON_CLASS = 'h-11 text-danger-foreground md:h-8';

/** "Cabut" hanya untuk asisten yang belum Dicabut (D-86, D-87). */
export function AssistantRevokeCell({ assistant }: { assistant: Assistant }) {
    const { onRevoke } = useRevokeAction();

    return (
        assistant.status !== 'revoked' && (
            <Button
                type="button"
                variant="outline"
                aria-label={`Cabut ${assistant.name}`}
                data-test={`revoke-assignment-${assistant.id}`}
                className={REVOKE_BUTTON_CLASS}
                onClick={() => onRevoke(assistant.id)}
            >
                Cabut
            </Button>
        )
    );
}

/** "Batalkan" hanya untuk undangan `can_revoke` (aturan dari server, D-249). */
export function InviteRevokeCell({ invite }: { invite: Invite }) {
    const { onRevoke } = useRevokeAction();

    return (
        invite.can_revoke && (
            <Button
                type="button"
                variant="outline"
                aria-label={`Batalkan undangan ${invite.branch_name}`}
                data-test={`revoke-invite-${invite.id}`}
                className={REVOKE_BUTTON_CLASS}
                onClick={() => onRevoke(invite.id)}
            >
                Batalkan
            </Button>
        )
    );
}
