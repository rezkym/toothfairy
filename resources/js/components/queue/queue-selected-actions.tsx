import { SelectedAppointmentsBar } from '@/components/appointments/selected-appointments-bar';
import {
    focusFirstAvailable,
    SelectedAppointmentsDialog,
    useSelectedAppointmentsDialog,
} from '@/components/appointments/selected-appointments-dialog';
import type { SelectedAction } from '@/components/appointments/selected-appointments-text';
import { SELECT_ALL_LABEL } from '@/components/data-table/data-table-text';
import { Button } from '@/components/ui/button';
import { noShowSelected } from '@/routes/staff/appointments';

const MARK_NO_SHOW_SELECTED: SelectedAction = {
    buttonLabel: 'Tandai tidak hadir',
    title: (count) => `Tandai ${count} pasien tidak hadir?`,
    description:
        'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien yang tidak dapat ditandai akan dilewati dan dilaporkan.',
    confirmLabel: 'Tandai Tidak Hadir',
    confirmVariant: 'destructive',
    whatsappAction: 'no_show',
    url: noShowSelected.url(),
};

const TRIGGER_TEST_ID = 'mark-no-show-selected-button';

/** Pemicu aksi merusak di halaman biasa: outline bertuliskan merah (design/04-components/04-data-table.md §Aksi massal). */
const DANGER_OUTLINE = 'text-danger-foreground hover:text-danger-foreground';

/**
 * Aksi massal "Tandai tidak hadir" (D-271) untuk baris antrean terpilih: bilah di atas tabel, dialog konfirmasi, lalu POST
 * id ke backend. Semua id terpilih dikirim; backend yang melewati dan melaporkan baris yang tidak dapat ditandai. Setelah
 * berhasil fokus ke kotak "Pilih semua baris di halaman ini" (pemicu sudah hilang).
 */
export function QueueSelectedActions({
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
                    variant="outline"
                    className={DANGER_OUTLINE}
                    data-test={TRIGGER_TEST_ID}
                    onClick={() => dialog.openWith(ids)}
                >
                    {MARK_NO_SHOW_SELECTED.buttonLabel}
                </Button>
            </SelectedAppointmentsBar>
            <SelectedAppointmentsDialog
                action={MARK_NO_SHOW_SELECTED}
                ids={dialog.ids}
                open={dialog.open}
                onOpenChange={dialog.onOpenChange}
                onDone={onDone}
                onCloseAutoFocus={(event) =>
                    focusFirstAvailable(event, [
                        `[data-test="${TRIGGER_TEST_ID}"]`,
                        `[data-test="queue-table"] [aria-label="${SELECT_ALL_LABEL}"]`,
                    ])
                }
            />
        </>
    );
}
