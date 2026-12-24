import { History } from 'lucide-react';

import { PANEL_TEXT } from '@/components/assistant-calendar/panels/panel-text';
import { WizardFiles } from '@/components/assistant-calendar/panels/wizard-files';
import { WizardTreatmentSection } from '@/components/assistant-calendar/panels/wizard-treatment-section';
import { WizardRecordField } from '@/components/assistant-calendar/panels/wizard-record-field';
import {
    areChoicesChanged,
    fieldMode,
    isFieldChanged,
    STEP_FIELDS,
    TREATMENT_IDS_FIELD,
} from '@/components/assistant-calendar/panels/wizard-changes';
import type {
    WizardValues,
    WizardVisibility,
} from '@/components/assistant-calendar/panels/wizard-changes';
import { REASON_FIELD } from '@/components/assistant-calendar/panels/use-wizard-save';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { TreatmentChoice } from '@/components/visits/staff-visit';
import type {
    CalendarAppointmentDetail,
    MedicalRecordTextField,
    WizardStep,
} from '@/types/assistant-calendar';

export type WizardStepContentProps = {
    step: WizardStep;
    detail: CalendarAppointmentDetail;
    values: WizardValues;
    choices: TreatmentChoice[];
    visibility: WizardVisibility;
    reason: string;
    needsReason: boolean;
    errors: Record<string, string>;
    onValueChange: (field: MedicalRecordTextField, value: string) => void;
    onChoicesChange: (choices: TreatmentChoice[]) => void;
    onVisibilityChange: (
        field: MedicalRecordTextField,
        visible: boolean,
    ) => void;
    onReasonChange: (reason: string) => void;
    onOpenHistory: (opener: HTMLElement) => void;
    onFilesUploaded: () => void;
    onAccessLost: (message: string) => void;
};

/** Isi satu langkah wizard: field catatan + tambahan langkah (riwayat, lampiran, visibilitas, alasan). */
export function WizardStepContent(props: WizardStepContentProps) {
    const { step, detail, values, errors, onValueChange } = props;
    const { wizard } = detail;

    return (
        <div className="grid gap-4">
            {STEP_FIELDS[step].map((field) => {
                const label =
                    wizard.fields.find((item) => item.key === field)?.label ??
                    PANEL_TEXT.recordFields[field];
                const fieldProps = {
                    mode: fieldMode(wizard, field),
                    value: values[field],
                    isChanged: isFieldChanged(wizard, values, field),
                    error: errors[field] ?? errors[`proposed_values.${field}`],
                    onChange: (value: string) => onValueChange(field, value),
                };

                return field === 'treatment' ? (
                    <WizardTreatmentSection
                        key={field}
                        title={label}
                        {...fieldProps}
                        options={wizard.treatment_options}
                        choices={props.choices}
                        isChanged={
                            fieldProps.isChanged ||
                            areChoicesChanged(wizard, props.choices)
                        }
                        choicesError={
                            errors[TREATMENT_IDS_FIELD] ??
                            errors[`proposed_values.${TREATMENT_IDS_FIELD}`]
                        }
                        onChoicesChange={props.onChoicesChange}
                    />
                ) : (
                    <WizardRecordField
                        key={field}
                        id={`wizard-${field}`}
                        label={label}
                        {...fieldProps}
                    />
                );
            })}
            {step === 2 && (
                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-start"
                    onClick={(event) =>
                        props.onOpenHistory(event.currentTarget)
                    }
                >
                    <History aria-hidden />
                    {PANEL_TEXT.wizard.viewHistory}
                </Button>
            )}
            {step === 3 && detail.visit_id !== null && (
                <section aria-labelledby="wizard-files" className="grid gap-2">
                    <h4 id="wizard-files" className="font-semibold">
                        {PANEL_TEXT.wizard.files}
                    </h4>
                    <WizardFiles
                        visitId={detail.visit_id}
                        files={wizard.files}
                        canManageFiles={wizard.can_manage_files}
                        onUploaded={props.onFilesUploaded}
                        onAccessLost={props.onAccessLost}
                    />
                </section>
            )}
            {step === 4 && <VisibilityAndReason {...props} />}
        </div>
    );
}

function VisibilityAndReason({
    detail,
    visibility,
    reason,
    needsReason,
    errors,
    onVisibilityChange,
    onReasonChange,
}: WizardStepContentProps) {
    const { wizard } = detail;

    return (
        <>
            <section aria-labelledby="wizard-visibility" className="grid gap-2">
                <h4 id="wizard-visibility" className="font-semibold">
                    {PANEL_TEXT.wizard.visibility}
                </h4>
                {!wizard.can_manage_visibility && (
                    <p className="text-sm text-muted-foreground">
                        {PANEL_TEXT.wizard.noVisibilityPermission}
                    </p>
                )}
                <ul className="divide-y divide-rule">
                    {wizard.fields.map((field) => (
                        <li
                            key={field.key}
                            className="flex min-h-11 items-center justify-between gap-3 py-1 text-sm"
                        >
                            <span>{field.label}</span>
                            <span className="flex items-center gap-2 text-muted-foreground">
                                {PANEL_TEXT.wizard.showToPatient}
                                <Switch
                                    checked={visibility[field.key]}
                                    disabled={!wizard.can_manage_visibility}
                                    aria-label={`${PANEL_TEXT.wizard.showToPatient}: ${field.label}`}
                                    onCheckedChange={(checked) =>
                                        onVisibilityChange(field.key, checked)
                                    }
                                />
                            </span>
                        </li>
                    ))}
                </ul>
            </section>
            {needsReason && (
                <div className="grid gap-2">
                    <Label htmlFor="wizard-reason">
                        {PANEL_TEXT.wizard.reason}
                    </Label>
                    <Textarea
                        id="wizard-reason"
                        value={reason}
                        aria-invalid={errors[REASON_FIELD] ? true : undefined}
                        aria-describedby={
                            errors[REASON_FIELD]
                                ? 'wizard-reason-error'
                                : undefined
                        }
                        onChange={(event) => onReasonChange(event.target.value)}
                    />
                    <InputError
                        id="wizard-reason-error"
                        message={errors[REASON_FIELD]}
                    />
                </div>
            )}
        </>
    );
}
