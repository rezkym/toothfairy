import { toPayload } from '@/components/odontogram/odontogram-options';
import type { OdontogramDraftEntry } from '@/components/odontogram/odontogram-options';
import { RequestChangeDialog } from '@/components/visits/request-change-dialog';
import type { ChangeRequestFieldKey } from '@/components/visits/staff-visit';

/** Tombol pemicu dialog; fokus kembali ke sini saat dialog ditutup. */
const TRIGGER_SELECTOR = '[data-test="odontogram-request-change-button"]';

const CHANGES_FIELDS: { key: ChangeRequestFieldKey; label: string }[] = [
    { key: 'odontogram', label: 'Odontogram' },
];

/** Dialog alasan "Ajukan perubahan" (D-177) dengan `proposed_values.odontogram` = draf lengkap (D-178). */
export function OdontogramRequestDialog({
    visitId,
    patientName,
    entries,
    open,
    onOpenChange,
    onSubmitted,
}: {
    visitId: number;
    patientName: string;
    entries: OdontogramDraftEntry[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSubmitted: () => void;
}) {
    return (
        <RequestChangeDialog
            visitId={visitId}
            patientName={patientName}
            changes={{
                fields: CHANGES_FIELDS,
                proposedValues: { odontogram: toPayload(entries) },
            }}
            open={open}
            onOpenChange={onOpenChange}
            onSubmitted={onSubmitted}
            onCloseAutoFocus={(event) => {
                event.preventDefault();
                document.querySelector<HTMLElement>(TRIGGER_SELECTOR)?.focus();
            }}
        />
    );
}
