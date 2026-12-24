import { ChevronLeft } from 'lucide-react';
import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';

import { groupConditions } from '@/components/odontogram/odontogram-marks';
import { WHOLE_TOOTH_LABEL } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
    ToothSurfaceOption,
} from '@/components/odontogram/odontogram-options';
import { PANEL_BORDER } from '@/components/odontogram/odontogram-style';
import type { ToothInfo } from '@/components/odontogram/tooth-anatomy';
import { inspectorLevel } from '@/components/odontogram/tooth-draft-form';
import type { ToothDraftForm } from '@/components/odontogram/tooth-draft-form';
import {
    InspectorCondition,
    InspectorGroup,
    InspectorRoot,
} from '@/components/odontogram/tooth-inspector-levels';
import { ToothInspectorTabs } from '@/components/odontogram/tooth-inspector-tabs';
import type { InspectorTab } from '@/components/odontogram/tooth-inspector-tabs';
import { useToothConditionEditor } from '@/components/odontogram/use-tooth-condition-editor';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Judul panel kanan (kedua tab): ukuran dari token `--odo-text-title-lg`. */
export const INSPECTOR_TITLE =
    'text-(length:--odo-text-title-lg) leading-9 font-semibold tracking-tight break-words outline-hidden';

const SLIDE: Record<'forward' | 'back', string> = {
    forward: 'animate-in fade-in-0 slide-in-from-right-10',
    back: 'animate-in fade-in-0 slide-in-from-left-10',
};

const BACK_LABEL = {
    group: 'Kembali ke kelompok kondisi',
    condition: 'Kembali ke pilihan kondisi',
} as const;

/**
 * Panel kanan bertingkat layar detail: (1) "Gigi n" — kondisi tercatat + kartu Kosongkan dan kelompok kondisi;
 * (2) "‹ kelompok" — kartu kondisi; (3) "‹ kondisi" — ringkasan lokasi, "Catatan", "Batal"/"Terapkan". Pengelompokan
 * hanya tampilan dari kondisi master per `code`. Ketiga tingkat itu isi tab "Kondisi"; tab "Riwayat" di sebelahnya.
 */
export function ToothInspector({
    tooth,
    info,
    entries,
    conditions,
    surfaces,
    editable,
    timeZone,
    form,
    groupKey,
    periodontal,
    tab,
    history,
    className,
    onTabChange,
    onFormChange,
    onGroupChange,
    onApply,
}: {
    tooth: number;
    info: ToothInfo;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    surfaces: ToothSurfaceOption[];
    editable: boolean;
    timeZone: string;
    form: ToothDraftForm;
    /** Kelompok kondisi yang dibuka (dikendalikan layar detail agar gigi dan kotak permukaan ikut bertahap). */
    groupKey: string | null;
    /** Bagian "Periodontal" (kartu situs hanya-baca) di tingkat pertama. */
    periodontal?: ReactNode;
    tab: InspectorTab;
    /** Isi tab "Riwayat"; dipasang saat tabnya dibuka. */
    history: ReactNode;
    className?: string;
    onTabChange: (tab: InspectorTab) => void;
    onFormChange: (form: ToothDraftForm) => void;
    onGroupChange: (key: string | null) => void;
    onApply: (entries: OdontogramDraftEntry[]) => void;
}) {
    const heading = useRef<HTMLHeadingElement>(null);
    const groups = groupConditions(conditions);
    const group = groups.find((item) => item.key === groupKey);
    const condition = conditions.find(
        (item) => String(item.id) === form.conditionId,
    );
    const level = inspectorLevel(form, groupKey);
    const surfaceLabel = (value: string | null) =>
        value === null
            ? WHOLE_TOOTH_LABEL
            : (surfaces.find((surface) => surface.value === value)?.label ??
              value);
    const editor = useToothConditionEditor({
        tooth,
        entries,
        condition,
        form,
        level,
        surfaceLabel,
        onFormChange,
        onGroupChange,
        onApply,
    });
    const conditionGroupKey =
        groups.find((item) => condition && item.items.includes(condition))
            ?.key ?? 'other';
    const title = {
        root: `Gigi ${tooth}`,
        group: group?.label,
        condition: condition?.label,
    }[level];

    useEffect(() => {
        heading.current?.focus({ preventScroll: true });
    }, [level]);

    return (
        <section
            aria-labelledby={
                tab === 'condition'
                    ? 'tooth-inspector-title'
                    : 'tooth-history-title'
            }
            data-test="tooth-inspector"
            className={cn(
                PANEL_BORDER,
                'odo-inspector @container/inspector rounded-3xl bg-secondary p-4 md:p-5 lg:p-4',
                className,
            )}
        >
            <ToothInspectorTabs
                tooth={tooth}
                tab={tab}
                onTabChange={onTabChange}
                history={history}
                condition={
                    <div
                        key={`${level}-${groupKey ?? ''}`}
                        className={cn(
                            'grid min-w-0 grid-cols-[minmax(0,1fr)] gap-5 duration-400 ease-out motion-reduce:animate-none',
                            SLIDE[editor.direction],
                        )}
                    >
                        <header className="flex items-start gap-1">
                            {level !== 'root' && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={BACK_LABEL[level]}
                                    onClick={editor.back}
                                    className="-ml-2 shrink-0 rounded-full text-muted-foreground hover:bg-muted hover:text-foreground md:mt-0.5"
                                >
                                    <ChevronLeft
                                        aria-hidden
                                        className="size-5"
                                    />
                                </Button>
                            )}
                            <div className="min-w-0">
                                <h3
                                    id="tooth-inspector-title"
                                    ref={heading}
                                    tabIndex={-1}
                                    className={INSPECTOR_TITLE}
                                >
                                    {title}
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    {level === 'root'
                                        ? info.name
                                        : `Gigi ${tooth} · ${info.name}`}
                                </p>
                            </div>
                        </header>

                        {level === 'root' && (
                            <InspectorRoot
                                entries={entries}
                                groups={groups}
                                editable={editable}
                                timeZone={timeZone}
                                conditions={conditions}
                                periodontal={periodontal}
                                form={form}
                                onForm={onFormChange}
                                onGroup={onGroupChange}
                                onApply={onApply}
                                onEdit={editor.edit}
                                forward={editor.forward}
                            />
                        )}
                        {level === 'group' && group !== undefined && (
                            <InspectorGroup
                                group={group}
                                form={form}
                                onForm={onFormChange}
                                forward={editor.forward}
                            />
                        )}
                        {level === 'condition' && condition !== undefined && (
                            <InspectorCondition
                                tooth={tooth}
                                condition={condition}
                                groupKey={conditionGroupKey}
                                targetLabels={editor.targets.map(surfaceLabel)}
                                form={form}
                                onForm={onFormChange}
                                onCancel={editor.back}
                                onApply={editor.apply}
                            />
                        )}
                    </div>
                }
            />
        </section>
    );
}
