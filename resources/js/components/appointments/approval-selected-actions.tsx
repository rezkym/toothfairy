import {
    focusFirstAvailable,
    SelectedAppointmentsDialog,
    useSelectedAppointmentsDialog,
} from '@/components/appointments/selected-appointments-dialog';
import { SelectedAppointmentsBar } from '@/components/appointments/selected-appointments-bar';
import type { SelectedAction } from '@/components/appointments/selected-appointments-text';
import { Button } from '@/components/ui/button';
import { approveSelected } from '@/routes/staff/appointments';

const APPROVE_SELECTED: SelectedAction = {
    buttonLabel: 'Setujui yang dipilih',
    title: (count) => `Setujui ${count} pendaftaran?`,
    description:
        'Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan.',
    confirmLabel: 'Setujui',
    confirmVariant: 'default',
    whatsappAction: 'approve',
    url: approveSelected.url(),
};

const TRIGGER_TEST_ID = 'approve-selected-button';

/**
 * Aksi massal "Setujui yang dipilih" (D-271): bilah di atas daftar menghitung pilihan gabungan kedua tabel, dialog
 * konfirmasi, lalu POST id ke backend. Setelah berhasil fokus kembali ke daftar (`approval-list`; pemicu sudah hilang).
 */
export function ApprovalSelectedActions({
    ids,
    onDone,
}: {
    ids: number[];
    onDone: () => void;
}) {
    const dialog = useSelectedAppointmentsDialog();

    return (
        <>
            <SelectedAppointmentsBar count={ids.length}>
                <Button
                    type="button"
                    data-test={TRIGGER_TEST_ID}
                    onClick={() => dialog.openWith(ids)}
                >
                    {APPROVE_SELECTED.buttonLabel}
                </Button>
            </SelectedAppointmentsBar>
            <SelectedAppointmentsDialog
                action={APPROVE_SELECTED}
                ids={dialog.ids}
                open={dialog.open}
                onOpenChange={dialog.onOpenChange}
                onDone={onDone}
                onCloseAutoFocus={(event) =>
                    focusFirstAvailable(event, [
                        `[data-test="${TRIGGER_TEST_ID}"]`,
                        '[data-test="approval-list"]',
                    ])
                }
            />
        </>
    );
}
