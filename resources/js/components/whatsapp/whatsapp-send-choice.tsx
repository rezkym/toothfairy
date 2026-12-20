import { useId, useState } from 'react';

import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useAppointmentWhatsappRecipients } from '@/hooks/use-whatsapp-recipients';
import type {
    WhatsappRecipient,
    WhatsappRecipientAction,
    WhatsappRecipientsState,
} from '@/hooks/use-whatsapp-recipients';
import { formatPhone } from '@/lib/format-phone';
import { cn } from '@/lib/utils';

/** Pilihan penerima anggota keluarga ber-HP (`WhatsappRecipientChoice`, D-848). */
export type WhatsappRecipientChoice = 'member' | 'member_and_account';

/** `single` = aksi satu pendaftaran; `many` = aksi banyak pasien (kotak centang per baris). */
export type WhatsappSendMode = 'single' | 'many';

/** Nilai pop-up: kirim atau tidak, baris yang dikecualikan, dan pilihan penerima yang diubah petugas. */
export type WhatsappSendValue = {
    send: boolean;
    excludedIds: number[];
    recipients: Record<number, WhatsappRecipientChoice>;
};

/** Field form `whatsapp_*` (kontrak `App\Support\WhatsappSendChoice`) beserta field lain body yang sama. */
export type WhatsappFields = Record<
    string,
    boolean | string | number[] | Record<number, string>
>;

export const INITIAL_WHATSAPP_SEND: WhatsappSendValue = {
    send: true,
    excludedIds: [],
    recipients: {},
};

/** Bawaan penerima anggota ber-HP (D-848). */
export const DEFAULT_RECIPIENT_CHOICE: WhatsappRecipientChoice =
    'member_and_account';

/** Petunjuk kedua di kolom Alasan (domains/09-notifications/ui.md §4, D-845); satu-satunya salinan teks ini. */
export const WHATSAPP_REASON_HINT =
    'Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis.';

const TEXT = {
    legend: 'Pesan WhatsApp ke pasien',
    send: 'Kirim',
    skip: 'Jangan kirim',
    recipientLabel: (name: string) => `Penerima untuk ${name}`,
    member: 'Anggota saja',
    memberAndAccount: 'Anggota dan akun induk',
    sendTo: (name: string) => `Kirim ke ${name}`,
    memberRole: '(anggota)',
    accountRole: (name: string) => `(akun ${name})`,
    // Teks yang sudah ada di daftar terdampak (domains/03-schedule-sessions/ui.md §4, D-645).
    noPhone: 'Nomor HP belum ada.',
    loading: 'Memuat penerima WhatsApp',
    failed: 'Gagal memuat penerima WhatsApp.',
    retry: 'Coba lagi',
};

/** Segmented control (design/04-components/01-buttons-forms.md §2): kelas yang sama dengan `account-transfer-dialog.tsx` dan `opening-exception-dialog.tsx`. */
const SEGMENT =
    'h-11 flex-1 px-2 text-sm first:rounded-full last:rounded-full rounded-full hover:bg-card hover:text-foreground data-[state=on]:bg-tab-active data-[state=on]:text-primary-foreground data-[state=on]:hover:bg-tab-active data-[state=on]:hover:text-primary-foreground md:h-10';

const SEGMENT_GROUP = 'w-full gap-1 rounded-full bg-muted p-1';

const HELP = 'text-sm text-muted-foreground';

const SKELETON_ROWS = 2;

function choiceOf(
    value: WhatsappSendValue,
    recipient: WhatsappRecipient,
): WhatsappRecipientChoice {
    return (
        value.recipients[recipient.appointment_id] ?? DEFAULT_RECIPIENT_CHOICE
    );
}

/**
 * Nomor yang akan dikirimi, siap tampil: nomor akun tidak ditampilkan bila petugas memilih "Anggota saja" (keputusan kecil mandor
 * atas P5: pop-up hanya menampilkan nomor yang akan dikirimi, domains/09-notifications/spec.md §4.4 butir 3).
 */
export function recipientLine(
    recipient: WhatsappRecipient,
    choice: WhatsappRecipientChoice,
): string {
    const hasAccount = recipient.numbers.some(
        (number) => number.role === 'account',
    );
    const numbers = recipient.numbers.filter(
        (number) => number.role === 'patient' || choice !== 'member',
    );
    const parts = numbers.map((number) => {
        const phone = formatPhone(number.phone);

        if (number.role === 'account') {
            return `${phone} ${TEXT.accountRole(number.account_name ?? '')}`;
        }

        return hasAccount ? `${phone} ${TEXT.memberRole}` : phone;
    });

    return [recipient.patient_name, ...parts].join(' · ');
}

function isSendable(
    value: WhatsappSendValue,
    recipient: WhatsappRecipient,
): boolean {
    return (
        recipient.numbers.length > 0 &&
        !value.excludedIds.includes(recipient.appointment_id)
    );
}

/** Petunjuk WhatsApp di kolom Alasan tampil hanya bila pesan akan dikirim ke sedikitnya satu nomor (D-845). */
export function showsWhatsappReasonHint(
    value: WhatsappSendValue,
    state: WhatsappRecipientsState,
): boolean {
    return (
        value.send &&
        state.status === 'ready' &&
        state.recipients.some((recipient) => isSendable(value, recipient))
    );
}

/** Tombol simpan pemanggil nonaktif selama pratinjau memuat atau galat, hanya bila Kirim terpilih (D-847). */
export function whatsappBlocksSubmit(
    value: WhatsappSendValue,
    state: WhatsappRecipientsState,
): boolean {
    return value.send && state.status !== 'ready';
}

/**
 * Field form dari nilai pop-up (kontrak `App\Support\WhatsappSendChoice`): `whatsapp_send`; mode satu = `whatsapp_recipient` bila
 * pasien anggota ber-HP; mode banyak = `whatsapp_excluded_ids` dan `whatsapp_recipients[id]` untuk anggota ber-HP yang dikirimi.
 */
export function toWhatsappFields(
    value: WhatsappSendValue,
    mode: WhatsappSendMode,
    recipients: WhatsappRecipient[],
): WhatsappFields {
    if (!value.send) {
        return { whatsapp_send: false };
    }

    const choosing = recipients.filter(
        (recipient) =>
            recipient.needs_recipient_choice &&
            !value.excludedIds.includes(recipient.appointment_id),
    );

    if (mode === 'single') {
        return choosing.length === 0
            ? { whatsapp_send: true }
            : {
                  whatsapp_send: true,
                  whatsapp_recipient: choiceOf(value, choosing[0]),
              };
    }

    return {
        whatsapp_send: true,
        whatsapp_excluded_ids: value.excludedIds,
        whatsapp_recipients: Object.fromEntries(
            choosing.map((recipient) => [
                recipient.appointment_id,
                choiceOf(value, recipient),
            ]),
        ),
    };
}

/** Teks bantu kedua di bawah kolom Alasan (D-845); `id` dipakai `aria-describedby` setelah galat dan petunjuk lama. */
export function WhatsappReasonHint({ id }: { id: string }) {
    return (
        <p id={id} className={HELP} data-test="whatsapp-reason-hint">
            {WHATSAPP_REASON_HINT}
        </p>
    );
}

/**
 * Nilai pop-up untuk satu dialog. Radix membuang isi dialog saat tertutup, jadi nilai selalu mulai dari bawaan (Kirim, semua
 * tercentang, penerima `member_and_account`).
 */
export function useWhatsappSend(
    mode: WhatsappSendMode,
    state: WhatsappRecipientsState,
) {
    const [value, setValue] = useState(INITIAL_WHATSAPP_SEND);

    return {
        mode,
        state,
        value,
        onChange: setValue,
        fields: () => toWhatsappFields(value, mode, state.recipients),
        blocksSubmit: whatsappBlocksSubmit(value, state),
        showsReasonHint: showsWhatsappReasonHint(value, state),
    };
}

export type WhatsappSend = ReturnType<typeof useWhatsappSend>;

/**
 * Pratinjau penerima pendaftaran + nilai pop-up untuk dialog aksi petugas yang sudah ada (spec tukang 3b §3.4). `ids` null = aksi
 * yang dipilih di dialog tidak memicu pesan (mis. ubah urutan di dialog Pindahkan): tanpa permintaan pratinjau.
 */
export function useAppointmentWhatsappSend(
    ids: number[] | null,
    action: WhatsappRecipientAction,
    mode: WhatsappSendMode = 'single',
): WhatsappSend {
    return useWhatsappSend(mode, useAppointmentWhatsappRecipients(ids, action));
}

/** Galat 422 pertama untuk field `whatsapp_*` (mis. `whatsapp_recipient`): ditampilkan di dalam dialog, bukan toast (D-847). */
export function whatsappError(
    errors: Partial<Record<string, string>>,
): string | undefined {
    return Object.entries(errors).find(
        ([key, message]) =>
            key.startsWith('whatsapp_') && message !== undefined,
    )?.[1];
}

/** Id petunjuk WhatsApp sebuah kolom alasan: `aria-describedby` urutan galat, petunjuk lama, lalu petunjuk ini (D-845). */
export function whatsappHintId(field: string): string {
    return `${field}-whatsapp-hint`;
}

/** Id petunjuk yang aktif untuk `errorProps`: petunjuk lama (bila ada) lalu petunjuk WhatsApp selama ditampilkan. */
export function reasonHelpIds(
    choice: WhatsappSend,
    field: string,
    oldHintIds: string[] = [],
): string[] {
    return choice.showsReasonHint
        ? [...oldHintIds, whatsappHintId(field)]
        : oldHintIds;
}

/**
 * Bagian "Pesan WhatsApp ke pasien" di dialog aksi petugas (domains/09-notifications/ui.md §3.3, D-847): Kirim/Jangan kirim
 * (bawaan Kirim, tidak dapat dikosongkan), nama dan nomor tujuan utuh berformat lokal, pilihan penerima anggota ber-HP (D-848),
 * dan pada mode banyak kotak centang per baris. Memuat = kerangka; galat = alert dengan "Coba lagi".
 */
export function WhatsappSendChoice({ choice }: { choice: WhatsappSend }) {
    const { mode, state, value, onChange } = choice;
    const legendId = useId();

    function setSend(next: string): void {
        // Radix mengosongkan nilai saat item terpilih ditekan lagi; pilihan selalu satu dari dua.
        if (next === 'send' || next === 'skip') {
            onChange({ ...value, send: next === 'send' });
        }
    }

    function setIncluded(id: number, included: boolean): void {
        onChange({
            ...value,
            excludedIds: included
                ? value.excludedIds.filter((excluded) => excluded !== id)
                : [...value.excludedIds, id],
        });
    }

    function setRecipient(id: number, next: string): void {
        if (next === 'member' || next === 'member_and_account') {
            onChange({
                ...value,
                recipients: { ...value.recipients, [id]: next },
            });
        }
    }

    return (
        <fieldset
            className="grid min-w-0 gap-3"
            data-test="whatsapp-send-choice"
        >
            <legend id={legendId} className="mb-2 text-sm font-medium">
                {TEXT.legend}
            </legend>

            <ToggleGroup
                type="single"
                value={value.send ? 'send' : 'skip'}
                onValueChange={setSend}
                aria-labelledby={legendId}
                className={SEGMENT_GROUP}
            >
                <ToggleGroupItem
                    value="send"
                    className={SEGMENT}
                    data-test="whatsapp-send"
                >
                    {TEXT.send}
                </ToggleGroupItem>
                <ToggleGroupItem
                    value="skip"
                    className={SEGMENT}
                    data-test="whatsapp-skip"
                >
                    {TEXT.skip}
                </ToggleGroupItem>
            </ToggleGroup>

            {state.status === 'loading' && <RecipientsSkeleton />}

            {state.status === 'error' && (
                <Alert variant="danger" data-test="whatsapp-recipients-error">
                    <AlertDescription className="flex flex-col gap-2">
                        <p>{TEXT.failed}</p>
                        <Button
                            type="button"
                            variant="outline"
                            className="self-start bg-card"
                            onClick={state.reload}
                        >
                            {TEXT.retry}
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {state.status === 'ready' && state.recipients.length > 0 && (
                <ul className="grid gap-3" data-test="whatsapp-recipients">
                    {state.recipients.map((recipient) => (
                        <RecipientRow
                            key={recipient.appointment_id}
                            recipient={recipient}
                            mode={mode}
                            value={value}
                            onIncludedChange={setIncluded}
                            onRecipientChange={setRecipient}
                        />
                    ))}
                </ul>
            )}
        </fieldset>
    );
}

function RecipientRow({
    recipient,
    mode,
    value,
    onIncludedChange,
    onRecipientChange,
}: {
    recipient: WhatsappRecipient;
    mode: WhatsappSendMode;
    value: WhatsappSendValue;
    onIncludedChange: (id: number, included: boolean) => void;
    onRecipientChange: (id: number, next: string) => void;
}) {
    const id = recipient.appointment_id;
    const checkboxId = `whatsapp-include-${id}`;
    const noPhoneId = `whatsapp-no-phone-${id}`;
    const choiceLabelId = `whatsapp-recipient-${id}-label`;
    const hasPhone = recipient.numbers.length > 0;
    const disabled = !value.send || !hasPhone;
    const choice = choiceOf(value, recipient);
    const line = recipientLine(recipient, choice);

    return (
        <li className="grid gap-2" data-test={`whatsapp-recipient-${id}`}>
            {mode === 'many' ? (
                <div className="flex min-h-11 items-start gap-3 md:min-h-10">
                    <Checkbox
                        id={checkboxId}
                        className={cn(
                            'mt-3 size-5 md:mt-2.5',
                            disabled &&
                                'disabled:opacity-100 data-[state=checked]:border-muted-foreground data-[state=checked]:bg-muted-foreground',
                        )}
                        checked={hasPhone && !value.excludedIds.includes(id)}
                        disabled={disabled}
                        aria-label={TEXT.sendTo(recipient.patient_name)}
                        aria-describedby={hasPhone ? undefined : noPhoneId}
                        onCheckedChange={(checked) =>
                            onIncludedChange(id, checked === true)
                        }
                    />
                    <Label
                        htmlFor={checkboxId}
                        className="min-h-11 min-w-0 py-3 leading-normal break-words peer-disabled:opacity-100 md:min-h-10 md:py-2.5"
                    >
                        {line}
                    </Label>
                </div>
            ) : (
                <p className="text-sm break-words">{line}</p>
            )}

            {!hasPhone && (
                <p id={noPhoneId} className={HELP}>
                    {TEXT.noPhone}
                </p>
            )}

            {value.send && recipient.needs_recipient_choice && (
                <div className="grid gap-2">
                    <p id={choiceLabelId} className="text-sm font-medium">
                        {TEXT.recipientLabel(recipient.patient_name)}
                    </p>
                    <ToggleGroup
                        type="single"
                        value={choice}
                        onValueChange={(next) => onRecipientChange(id, next)}
                        aria-labelledby={choiceLabelId}
                        disabled={value.excludedIds.includes(id)}
                        className={SEGMENT_GROUP}
                    >
                        <ToggleGroupItem value="member" className={SEGMENT}>
                            {TEXT.member}
                        </ToggleGroupItem>
                        <ToggleGroupItem
                            value="member_and_account"
                            className={SEGMENT}
                        >
                            {TEXT.memberAndAccount}
                        </ToggleGroupItem>
                    </ToggleGroup>
                </div>
            )}
        </li>
    );
}

/** Kerangka memuat: baris seukuran baris penerima, dengan teks tersembunyi untuk pembaca layar (design/04-components/05-overlays-feedback.md §8). */
function RecipientsSkeleton() {
    return (
        <div className="grid gap-3" data-test="whatsapp-recipients-loading">
            <span className="sr-only" role="status">
                {TEXT.loading}
            </span>
            {Array.from({ length: SKELETON_ROWS }, (_, index) => (
                <Skeleton key={index} className="h-5 bg-muted" />
            ))}
        </div>
    );
}
