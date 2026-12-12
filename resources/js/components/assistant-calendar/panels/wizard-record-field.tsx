import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import type { FieldMode } from '@/components/assistant-calendar/panels/wizard-changes';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

const HELP_BY_MODE: Record<FieldMode, string | null> = {
    direct: null,
    request: PANEL_TEXT.wizard.requestHelp,
    readonly: PANEL_TEXT.wizard.readOnlyHelp,
};

/**
 * Satu field catatan di wizard (domains/08-assistant-calendar/ui-panels.md §3.11, D-312 U2): `direct` = simpan langsung tanpa penanda; `request` = teks
 * bantuan "Dikirim ke dokter sebagai permintaan." + badge `warning` "Menunggu dokter" bila nilainya berubah; `readonly`
 * = hanya-baca berlatar `--muted`. Galat server di bawah field (design/04-components/01-buttons-forms.md §5).
 */
export function WizardRecordField({
    id,
    label,
    mode,
    value,
    isChanged,
    error,
    onChange,
}: {
    id: string;
    label: string;
    mode: FieldMode;
    value: string;
    isChanged: boolean;
    error?: string;
    onChange: (value: string) => void;
}) {
    const helpId = `${id}-help`;
    const errorId = `${id}-error`;
    const help = HELP_BY_MODE[mode];
    const describedBy = [help ? helpId : null, error ? errorId : null]
        .filter((item) => item !== null)
        .join(' ');

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center gap-2">
                <Label htmlFor={id}>{label}</Label>
                {mode === 'request' && isChanged && (
                    <Badge tone="warning">
                        {PANEL_TEXT.wizard.requestBadge}
                    </Badge>
                )}
            </div>
            <Textarea
                id={id}
                value={value}
                readOnly={mode === 'readonly'}
                className={mode === 'readonly' ? 'bg-muted' : undefined}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy || undefined}
                onChange={(event) => onChange(event.target.value)}
            />
            {help && (
                <p id={helpId} className="text-sm text-muted-foreground">
                    {help}
                </p>
            )}
            <InputError id={errorId} message={error} />
        </div>
    );
}
