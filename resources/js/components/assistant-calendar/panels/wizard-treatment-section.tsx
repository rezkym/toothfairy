import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import type { FieldMode } from '@/components/assistant-calendar/panels/wizard-changes';
import InputError from '@/components/input-error';
import {
    TREATMENT_NOTE_LABEL,
    TreatmentChoicesField,
} from '@/components/treatment-choices-field';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { TreatmentChoice } from '@/components/visits/staff-visit';

const HELP_BY_MODE: Record<FieldMode, string | null> = {
    direct: null,
    request: PANEL_TEXT.wizard.requestHelp,
    readonly: PANEL_TEXT.wizard.readOnlyHelp,
};

/**
 * Bagian Tindakan wizard (domains/08-assistant-calendar/ui-panels.md §3.11): "Pilihan tindakan" lalu "Catatan tindakan"
 * dengan satu mode, satu teks bantuan, dan satu badge "Menunggu dokter" bila salah satunya berubah.
 */
export function WizardTreatmentSection({
    title,
    mode,
    options,
    choices,
    choicesError,
    onChoicesChange,
    value,
    error,
    onChange,
    isChanged,
}: {
    title: string;
    mode: FieldMode;
    options: TreatmentChoice[];
    choices: TreatmentChoice[];
    choicesError?: string;
    onChoicesChange: (choices: TreatmentChoice[]) => void;
    value: string;
    error?: string;
    onChange: (value: string) => void;
    isChanged: boolean;
}) {
    const help = HELP_BY_MODE[mode];
    const helpId = help ? 'wizard-treatment-help' : undefined;
    const describedBy = [error ? 'wizard-treatment-error' : null, helpId]
        .filter(Boolean)
        .join(' ');

    return (
        <section
            aria-labelledby="wizard-treatment-title"
            className="grid gap-4"
        >
            <div className="flex flex-wrap items-center gap-2">
                <h4 id="wizard-treatment-title" className="font-semibold">
                    {title}
                </h4>
                {mode === 'request' && isChanged && (
                    <Badge tone="warning">
                        {PANEL_TEXT.wizard.requestBadge}
                    </Badge>
                )}
            </div>
            <TreatmentChoicesField
                id="wizard-treatment_ids"
                options={options}
                choices={choices}
                onChange={onChoicesChange}
                error={choicesError}
                disabled={mode === 'readonly'}
                aria-describedby={helpId}
            />
            <div className="grid gap-2">
                <Label htmlFor="wizard-treatment">{TREATMENT_NOTE_LABEL}</Label>
                <Textarea
                    id="wizard-treatment"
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
                <InputError id="wizard-treatment-error" message={error} />
            </div>
        </section>
    );
}
