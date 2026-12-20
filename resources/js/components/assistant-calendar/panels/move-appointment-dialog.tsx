import { useRef } from 'react';
import type { RefObject } from 'react';

import { dialogTitle } from '@/components/assistant-calendar/panels/move-dialog-choice';
import { MoveDestinationOptions } from '@/components/assistant-calendar/panels/move-destination-options';
import { MoveErrorAlert } from '@/components/assistant-calendar/panels/move-error-alert';
import { MovePositionSelect } from '@/components/assistant-calendar/panels/move-position-select';
import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { useMoveChoice } from '@/components/assistant-calendar/panels/use-move-choice';
import { REASON_FIELD } from '@/components/assistant-calendar/panels/use-move-submit';
import { errorProps } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    reasonHelpIds,
    useAppointmentWhatsappSend,
    whatsappHintId,
    WhatsappReasonHint,
    WhatsappSendChoice,
} from '@/components/whatsapp/whatsapp-send-choice';
import type { MoveAppointmentDialogProps } from '@/types/assistant-calendar';

/**
 * Dialog Pindahkan (domains/08-assistant-calendar/ui-calendar-grid.md §3.7, D-316; kontrak `MoveAppointmentDialogProps`): satu komponen untuk lepas drag
 * (`initialIntent` terisi) dan tombol "Pindahkan…" (pilihan di dialog). Pilihan: posisi di sesi yang sama (urut ulang,
 * bila kotak dan sesi boleh diurutkan), sesi tujuan dari tampilan yang terbuka (bila boleh dipindah), atau tautan
 * "Pilih tanggal lain". Alasan wajib; "Kembali" fokus awal; Esc/Kembali menutup tanpa request. Halaman menjeda polling
 * selama `open`.
 */
export function MoveAppointmentDialog(props: MoveAppointmentDialogProps) {
    const { open, onClose } = props;
    const backRef = useRef<HTMLButtonElement>(null);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
        >
            <DialogContent
                data-test="move-appointment-dialog"
                // Tinggi maksimum; hanya isi tengah yang bergulir, judul + akibat + kaki tetap terlihat (V5 B10).
                className="flex max-h-11/12 flex-col overflow-hidden"
                onOpenAutoFocus={(event) => {
                    // Pindah sesi membatalkan jadwal lama: fokus awal di "Kembali" (design/04-components/05-overlays-feedback.md §1, domains/08-assistant-calendar/ui-calendar-grid.md §3.7).
                    event.preventDefault();
                    backRef.current?.focus();
                }}
            >
                {/* Isi dipasang ulang tiap kotak/niat berganti agar pilihan dan alasan lama tidak terbawa. */}
                <MoveDialogBody
                    key={`${props.appointment.id}-${JSON.stringify(props.initialIntent)}`}
                    {...props}
                    backRef={backRef}
                />
            </DialogContent>
        </Dialog>
    );
}

function MoveDialogBody({
    backRef,
    ...props
}: MoveAppointmentDialogProps & {
    backRef: RefObject<HTMLButtonElement | null>;
}) {
    const { appointment, session, otherDateHref, onClose } = props;
    const move = useMoveChoice(props);
    const { choice, isReorder, submit } = move;
    // Pop-up Kirim WhatsApp hanya untuk pindah sesi (D-847); ubah urutan tidak memicu pesan (jawaban mandor P6).
    const isReschedule = choice?.kind === 'reschedule';
    const whatsapp = useAppointmentWhatsappSend(
        isReschedule ? [appointment.id] : null,
        'reschedule',
    );
    const canSubmit =
        move.canSubmit && !(isReschedule && whatsapp.blocksSubmit);
    const title = dialogTitle(
        choice,
        appointment.patient_name,
        move.target,
        session,
    );
    const reasonLabel = isReorder
        ? PANEL_TEXT.move.reasonReorder
        : PANEL_TEXT.move.reasonReschedule;
    const showOptions =
        !move.onlyReorder && (move.canReorder || move.targets.length > 0);

    return (
        <form
            onSubmit={(event) => {
                if (!canSubmit) {
                    event.preventDefault();

                    return;
                }

                move.onSubmit(event, whatsapp.fields());
            }}
            className="flex min-h-0 flex-1 flex-col gap-4"
        >
            <DialogHeader>
                <DialogTitle className="break-words">{title}</DialogTitle>
                {choice !== null && (
                    <DialogDescription>
                        {isReorder
                            ? PANEL_TEXT.move.effectReorder
                            : PANEL_TEXT.move.effectReschedule}
                    </DialogDescription>
                )}
            </DialogHeader>

            <div
                data-test="move-dialog-body"
                // `-m-1 p-1`: cincin fokus isi tidak terpotong tepi area gulir.
                className="-m-1 flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-1"
            >
                {showOptions && (
                    <MoveDestinationOptions
                        session={session}
                        appointmentId={appointment.id}
                        choice={choice}
                        canReorder={move.canReorder}
                        canReschedule={move.canReschedule}
                        targets={move.targets}
                        otherDateHref={otherDateHref}
                        onChoose={move.choose}
                    />
                )}

                {choice?.kind === 'reorder' && (
                    <MovePositionSelect
                        position={choice.position}
                        siblings={move.siblings}
                        onChange={(position) =>
                            move.choose({ kind: 'reorder', position })
                        }
                    />
                )}

                {submit.problem !== null && (
                    <MoveErrorAlert
                        problem={submit.problem}
                        origin={session}
                        onSelectAlternative={move.selectAlternative}
                    />
                )}

                {choice !== null && (
                    <div className="grid gap-2">
                        <Label htmlFor={REASON_FIELD}>{reasonLabel}</Label>
                        <Textarea
                            ref={move.reasonRef}
                            id={REASON_FIELD}
                            name={REASON_FIELD}
                            maxLength={255}
                            required
                            value={move.reason}
                            onChange={(event) =>
                                move.setReason(event.target.value)
                            }
                            className="bg-card"
                            {...errorProps(
                                submit.errors,
                                REASON_FIELD,
                                isReschedule
                                    ? reasonHelpIds(whatsapp, REASON_FIELD)
                                    : [],
                            )}
                        />
                        <InputError
                            id={`${REASON_FIELD}-error`}
                            message={submit.errors[REASON_FIELD]}
                        />
                        {isReschedule && whatsapp.showsReasonHint && (
                            <WhatsappReasonHint
                                id={whatsappHintId(REASON_FIELD)}
                            />
                        )}
                    </div>
                )}

                {isReschedule && <WhatsappSendChoice choice={whatsapp} />}
            </div>

            <DialogFooter>
                <Button
                    ref={backRef}
                    type="button"
                    variant="outline"
                    onClick={onClose}
                >
                    {PANEL_TEXT.back}
                </Button>
                <Button type="submit" disabled={!canSubmit}>
                    {submit.processing && <Spinner />}
                    {isReorder
                        ? PANEL_TEXT.move.submitReorder
                        : PANEL_TEXT.move.submitReschedule}
                </Button>
            </DialogFooter>
        </form>
    );
}
