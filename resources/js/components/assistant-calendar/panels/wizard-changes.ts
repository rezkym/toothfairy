import type { TreatmentChoice } from '@/components/visits/staff-visit';
import type {
    CalendarMedicalRecord,
    CalendarWizard,
    MedicalRecordTextField,
    WizardStep,
} from '@/types/assistant-calendar';

export const RECORD_FIELDS: MedicalRecordTextField[] = [
    'complaint',
    'findings',
    'diagnosis',
    'treatment',
    'medication',
    'summary',
    'recommendation',
];

/** Field per langkah (domains/08-assistant-calendar/ui-panels.md §3.11, D-308). */
export const STEP_FIELDS: Record<WizardStep, MedicalRecordTextField[]> = {
    1: ['complaint', 'findings'],
    2: ['diagnosis', 'treatment'],
    3: ['medication'],
    4: ['summary', 'recommendation'],
};

/** Kunci galat dan isian pilihan tindakan; bukan field teks, jadi di luar `RECORD_FIELDS`. */
export const TREATMENT_IDS_FIELD = 'treatment_ids';

/** Urutan tampil isian wizard: pilihan tindakan berada di atas catatan tindakan. */
const ERROR_ORDER = RECORD_FIELDS.flatMap((field) =>
    field === 'treatment' ? [TREATMENT_IDS_FIELD, field] : [field],
);

/** Langkah yang memuat isian galat pertama (urut tampil) dan id isiannya; null bila tanpa galat isian. */
export function firstErrorTarget(
    errors: Record<string, string>,
    reasonField: string,
): { step: WizardStep; elementId: string } | null {
    const key = ERROR_ORDER.find(
        (item) =>
            errors[item] !== undefined ||
            errors[`proposed_values.${item}`] !== undefined,
    );

    if (key !== undefined) {
        const field = (
            key === TREATMENT_IDS_FIELD ? 'treatment' : key
        ) as MedicalRecordTextField;
        const step = (
            Object.keys(STEP_FIELDS).map(Number) as WizardStep[]
        ).find((item) => STEP_FIELDS[item].includes(field));

        return step === undefined ? null : { step, elementId: `wizard-${key}` };
    }

    return errors[reasonField] === undefined
        ? null
        : { step: 4, elementId: `wizard-${reasonField}` };
}

export type WizardValues = Record<MedicalRecordTextField, string>;
export type WizardVisibility = Record<MedicalRecordTextField, boolean>;

/** Cara simpan satu field menurut mode (domains/08-assistant-calendar/ui-panels.md §3.11, D-312 U2). */
export type FieldMode = 'direct' | 'request' | 'readonly';

export type WizardChanges = {
    direct: MedicalRecordTextField[];
    request: MedicalRecordTextField[];
    visibility: MedicalRecordTextField[];
    /** Cara kirim pilihan tindakan yang berubah; null bila tidak berubah. */
    treatmentChoices: 'direct' | 'request' | null;
};

export function initialValues(
    record: CalendarMedicalRecord | null,
): WizardValues {
    return Object.fromEntries(
        RECORD_FIELDS.map((field) => [field, record?.[field] ?? '']),
    ) as WizardValues;
}

export function initialVisibility(wizard: CalendarWizard): WizardVisibility {
    return Object.fromEntries(
        RECORD_FIELDS.map((field) => [
            field,
            wizard.fields.find((item) => item.key === field)
                ?.is_visible_to_patient ?? false,
        ]),
    ) as WizardVisibility;
}

export function fieldMode(
    wizard: CalendarWizard,
    field: MedicalRecordTextField,
): FieldMode {
    if (wizard.direct_fields.includes(field)) {
        return 'direct';
    }

    return wizard.request_fields.includes(field) ? 'request' : 'readonly';
}

/** Null dan string kosong sama dengan "tidak ada" (domains/08-assistant-calendar/ui-panels.md §3.11). */
export function isFieldChanged(
    wizard: CalendarWizard,
    values: WizardValues,
    field: MedicalRecordTextField,
): boolean {
    return values[field] !== (wizard.record?.[field] ?? '');
}

/** Pilihan tindakan dibandingkan sebagai himpunan: urutan berbeda bukan perubahan. */
export function areChoicesChanged(
    wizard: CalendarWizard,
    choices: TreatmentChoice[],
): boolean {
    const saved = new Set(
        wizard.record?.treatment_choices.map((choice) => choice.id),
    );

    return (
        saved.size !== choices.length ||
        choices.some((choice) => !saved.has(choice.id))
    );
}

export function computeChanges(
    wizard: CalendarWizard,
    values: WizardValues,
    visibility: WizardVisibility,
    choices: TreatmentChoice[],
): WizardChanges {
    const treatmentMode = fieldMode(wizard, 'treatment');
    const saved = initialVisibility(wizard);
    const changed = RECORD_FIELDS.filter((field) =>
        isFieldChanged(wizard, values, field),
    );

    return {
        direct: changed.filter(
            (field) => fieldMode(wizard, field) === 'direct',
        ),
        request: changed.filter(
            (field) => fieldMode(wizard, field) === 'request',
        ),
        visibility: wizard.can_manage_visibility
            ? RECORD_FIELDS.filter(
                  (field) => visibility[field] !== saved[field],
              )
            : [],
        treatmentChoices:
            treatmentMode !== 'readonly' && areChoicesChanged(wizard, choices)
                ? treatmentMode
                : null,
    };
}

export function hasRequest(changes: WizardChanges): boolean {
    return changes.request.length > 0 || changes.treatmentChoices === 'request';
}

/** Bagian yang berubah untuk satu cara kirim; "Tindakan" sekali walau pilihan dan catatannya sama-sama berubah. */
export function changedSections(
    changes: WizardChanges,
    mode: 'direct' | 'request',
): MedicalRecordTextField[] {
    return RECORD_FIELDS.filter(
        (field) =>
            changes[mode].includes(field) ||
            (field === 'treatment' && changes.treatmentChoices === mode),
    );
}

export function hasChanges(changes: WizardChanges): boolean {
    return (
        changes.direct.length +
            changes.request.length +
            changes.visibility.length >
            0 || changes.treatmentChoices !== null
    );
}

/**
 * Langkah rantai simpan (domains/08-assistant-calendar/ui-panels.md §3.11): (1) `PATCH` bila ada perubahan `direct`, atau mode `direct` tanpa catatan dengan
 * perubahan permintaan (`PATCH {}` membuat catatan pertama); (2) permintaan perubahan bila ada perubahan `request`;
 * (3) satu `PUT` visibilitas per sakelar berubah.
 */
export function savePlan(wizard: CalendarWizard, changes: WizardChanges) {
    return {
        patch:
            changes.direct.length > 0 ||
            changes.treatmentChoices === 'direct' ||
            (wizard.mode === 'direct' &&
                !wizard.has_record &&
                hasRequest(changes)),
        changeRequest: hasRequest(changes),
        visibility: changes.visibility,
    };
}

/**
 * Isian terpilih untuk body; string kosong dikirim null (middleware server juga mengubahnya). `choices` null = pilihan
 * tindakan tidak ikut; daftar kosong = semua dilepas.
 */
export function pickValues(
    values: WizardValues,
    fields: MedicalRecordTextField[],
    choices: TreatmentChoice[] | null,
) {
    return {
        ...Object.fromEntries(
            fields.map((field) => [
                field,
                values[field] === '' ? null : values[field],
            ]),
        ),
        ...(choices === null
            ? {}
            : { [TREATMENT_IDS_FIELD]: choices.map((choice) => choice.id) }),
    };
}

export function fieldLabels(
    wizard: CalendarWizard,
    fields: MedicalRecordTextField[],
): string[] {
    return fields.map(
        (field) =>
            wizard.fields.find((item) => item.key === field)?.label ?? field,
    );
}
