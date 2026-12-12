import type { FormEvent } from 'react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { SessionReorderList } from '@/components/assistant-calendar/panels/session-reorder-list';
import { errorProps } from '@/components/form-sheet';
import type { Errors } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { CalendarAppointment } from '@/types/assistant-calendar';

const REASON = 'reason';

/**
 * Formulir mode "Atur urutan" (domains/08-assistant-calendar/ui-panels.md §3.9): galat daftar dengan "Muat ulang", daftar urutan yang bisa digeser, alasan
 * wajib, "Kembali" dan "Simpan urutan".
 */
export function SessionReorderForm({
    boxes,
    order,
    label,
    reason,
    errors,
    processing,
    onOrderChange,
    onAnnounce,
    onReasonChange,
    onReload,
    onBack,
    onSubmit,
}: {
    boxes: CalendarAppointment[];
    order: number[];
    label: string;
    reason: string;
    errors: Errors;
    processing: boolean;
    onOrderChange: (order: number[]) => void;
    onAnnounce: (announcement: string) => void;
    onReasonChange: (reason: string) => void;
    onReload: () => void;
    onBack: () => void;
    onSubmit: (event: FormEvent) => void;
}) {
    const listError = Object.entries(errors).find(([key]) => key !== REASON);

    return (
        <form onSubmit={onSubmit} className="space-y-4">
            {listError !== undefined && (
                <Alert variant="danger">
                    <AlertDescription className="flex flex-col gap-2">
                        <p>{listError[1]}</p>
                        <Button
                            type="button"
                            variant="outline"
                            className="self-start bg-card"
                            onClick={onReload}
                        >
                            {PANEL_TEXT.sessionList.reload}
                        </Button>
                    </AlertDescription>
                </Alert>
            )}
            <SessionReorderList
                boxes={boxes}
                order={order}
                label={label}
                disabled={processing}
                onOrderChange={onOrderChange}
                onAnnounce={onAnnounce}
            />
            <div className="grid gap-2">
                <Label htmlFor={REASON}>{PANEL_TEXT.sessionList.reason}</Label>
                <Input
                    id={REASON}
                    name={REASON}
                    maxLength={255}
                    required
                    value={reason}
                    onChange={(event) => onReasonChange(event.target.value)}
                    className="bg-card"
                    {...errorProps(errors, REASON)}
                />
                <InputError id={`${REASON}-error`} message={errors[REASON]} />
            </div>
            <div className="flex flex-col-reverse gap-2 md:flex-row md:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onClick={onBack}
                >
                    {PANEL_TEXT.back}
                </Button>
                <Button
                    type="submit"
                    disabled={processing || reason.trim() === ''}
                >
                    {processing && <Spinner />}
                    {PANEL_TEXT.sessionList.save}
                </Button>
            </div>
        </form>
    );
}
