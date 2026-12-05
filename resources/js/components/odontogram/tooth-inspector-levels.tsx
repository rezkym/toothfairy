import type { ReactNode } from 'react';

import { groupConditions } from '@/components/odontogram/odontogram-marks';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { NOTE_MAX_LENGTH } from '@/components/odontogram/odontogram-options';
import { conditionAbbreviation } from '@/components/odontogram/odontogram-options';
import { enterDelay } from '@/components/odontogram/odontogram-style';
import {
    ActionCard,
    ConditionCard,
    groupIcon,
} from '@/components/odontogram/tooth-condition-cards';
import { defaultScope } from '@/components/odontogram/tooth-draft-form';
import type { ToothDraftForm } from '@/components/odontogram/tooth-draft-form';
import { INSPECTOR_CARD_GRID } from '@/components/odontogram/tooth-inspector-style';
import { RecordedSummary } from '@/components/odontogram/tooth-recorded-summary';
import { ToothIcon } from '@/components/odontogram/tooth-icons';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type Group = ReturnType<typeof groupConditions>[number];

/** Jeda masuk bagian "Ringkasan" tingkat pertama. */
const SUMMARY_ENTER_MS = 120;

/** Tingkat 1: kartu Kosongkan + kelompok kondisi (kelompok berisi satu kondisi langsung jadi kartu kondisi), ringkasan, periodontal. */
export function InspectorRoot({
    entries,
    groups,
    editable,
    timeZone,
    conditions,
    periodontal,
    form,
    onForm,
    onGroup,
    onApply,
    onEdit,
    forward,
}: {
    entries: OdontogramDraftEntry[];
    groups: Group[];
    editable: boolean;
    timeZone: string;
    conditions: ToothConditionOption[];
    periodontal?: ReactNode;
    form: ToothDraftForm;
    onForm: (form: ToothDraftForm) => void;
    onGroup: (key: string) => void;
    onApply: (entries: OdontogramDraftEntry[]) => void;
    onEdit: (entry: OdontogramDraftEntry) => void;
    forward: (next: () => void) => void;
}) {
    return (
        <>
            {editable && (
                <fieldset className="grid gap-3">
                    <legend className="sr-only">Kondisi</legend>
                    <div className={INSPECTOR_CARD_GRID}>
                        <ActionCard
                            icon="reset"
                            label="Kosongkan"
                            testId="reset-tooth-card"
                            disabled={entries.length === 0}
                            onClick={() => onApply([])}
                        />
                        {groups.map((group) =>
                            group.items.length === 1 ? (
                                <ConditionCard
                                    key={group.key}
                                    condition={group.items[0]}
                                    checked={false}
                                    icon={groupIcon(group.key)}
                                    onChoose={() =>
                                        forward(() =>
                                            onForm({
                                                ...form,
                                                scope: defaultScope(group.key),
                                                conditionId: String(
                                                    group.items[0].id,
                                                ),
                                            }),
                                        )
                                    }
                                />
                            ) : (
                                <ActionCard
                                    key={group.key}
                                    icon={groupIcon(group.key)}
                                    label={group.label}
                                    hint={`${group.items.length} kondisi`}
                                    testId={`condition-group-${group.key}`}
                                    onClick={() =>
                                        forward(() => onGroup(group.key))
                                    }
                                />
                            ),
                        )}
                    </div>
                </fieldset>
            )}
            <div
                className="odo-enter grid gap-2"
                style={enterDelay(SUMMARY_ENTER_MS)}
            >
                <h4 className="text-sm font-semibold">Ringkasan</h4>
                <RecordedSummary
                    entries={entries}
                    conditions={conditions}
                    editable={editable}
                    timeZone={timeZone}
                    onEdit={onEdit}
                    onRemove={(entry) =>
                        onApply(entries.filter((item) => item !== entry))
                    }
                    onClear={() => onApply([])}
                />
            </div>
            {periodontal}
        </>
    );
}

/** Tingkat 2: kartu kondisi dalam satu kelompok. */
export function InspectorGroup({
    group,
    form,
    onForm,
    forward,
}: {
    group: Group;
    form: ToothDraftForm;
    onForm: (form: ToothDraftForm) => void;
    forward: (next: () => void) => void;
}) {
    return (
        <fieldset className="grid gap-3">
            <legend className="sr-only">{group.label}</legend>
            <div className={INSPECTOR_CARD_GRID}>
                {group.items.map((item) => (
                    <ConditionCard
                        key={item.id}
                        condition={item}
                        checked={form.conditionId === String(item.id)}
                        icon={groupIcon(group.key)}
                        onChoose={() =>
                            forward(() =>
                                onForm({
                                    ...form,
                                    scope: defaultScope(group.key),
                                    conditionId: String(item.id),
                                }),
                            )
                        }
                    />
                ))}
            </div>
        </fieldset>
    );
}

/** Tingkat 3: kondisi terpilih — ringkasan lokasi, "Catatan", "Batal"/"Terapkan". */
export function InspectorCondition({
    tooth,
    condition,
    groupKey,
    targetLabels,
    form,
    onForm,
    onCancel,
    onApply,
}: {
    tooth: number;
    condition: ToothConditionOption;
    groupKey: string;
    targetLabels: string[];
    form: ToothDraftForm;
    onForm: (form: ToothDraftForm) => void;
    onCancel: () => void;
    onApply: () => void;
}) {
    return (
        <>
            <div className="flex items-center gap-3 rounded-2xl bg-primary p-3 text-primary-foreground shadow-primary">
                <span className="flex size-12 items-center justify-center rounded-xl bg-primary-foreground/20">
                    <ToothIcon
                        variant={groupIcon(groupKey)}
                        className="size-8"
                    />
                </span>
                <div className="min-w-0">
                    <p className="text-xs font-semibold opacity-90">
                        {conditionAbbreviation(condition)}
                    </p>
                    <p className="font-semibold break-words">
                        {condition.label}
                    </p>
                </div>
            </div>
            <div className="grid gap-1.5">
                <h4 className="text-sm font-semibold">Ringkasan</h4>
                <p
                    data-test="tooth-draft-summary"
                    className="rounded-2xl bg-muted/70 px-4 py-3 text-sm"
                >
                    {targetLabels.length === 0
                        ? 'Pilih minimal satu permukaan di gambar gigi, atau pilih "Seluruh gigi".'
                        : `${tooth} · ${targetLabels.join(', ')} · ${condition.label}`}
                </p>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="tooth-note">Catatan</Label>
                <Textarea
                    id="tooth-note"
                    name="note"
                    maxLength={NOTE_MAX_LENGTH}
                    value={form.note}
                    onChange={(event) =>
                        onForm({ ...form, note: event.target.value })
                    }
                />
            </div>
            <div className="grid grid-cols-[1fr_2fr] gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="h-12"
                    data-test="cancel-tooth-condition-button"
                    onClick={onCancel}
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    className="h-12 text-base"
                    data-test="apply-tooth-condition-button"
                    disabled={targetLabels.length === 0}
                    onClick={onApply}
                >
                    Terapkan
                </Button>
            </div>
        </>
    );
}
