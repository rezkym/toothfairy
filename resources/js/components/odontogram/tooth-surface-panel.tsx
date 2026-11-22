import {
    asSurface,
    conditionColor,
} from '@/components/odontogram/odontogram-marks';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import type { SurfaceKey } from '@/components/odontogram/tooth-anatomy';
import type { ToothDraftForm } from '@/components/odontogram/tooth-draft-form';
import type { SurfaceCell } from '@/components/odontogram/tooth-surface-cells';
import {
    ScopeSwitch,
    SurfaceCard,
} from '@/components/odontogram/tooth-surface-picker';
import type { SurfaceStage } from '@/components/odontogram/tooth-surface-picker';

/** Petunjuk di bawah kotak permukaan sesuai cakupan dan jumlah pilihan. */
function hintText(form: ToothDraftForm): string {
    if (form.scope === 'whole') {
        return 'Kondisi berlaku untuk seluruh gigi.';
    }

    return form.picked.length === 0
        ? 'Pilih permukaan di sini atau langsung di gambar gigi.'
        : `${form.picked.length} permukaan dipilih.`;
}

/**
 * Pilihan cakupan + kotak permukaan di meja kerja layar detail (hanya untuk yang bisa mengubah). Tahap kotak mengikuti
 * panel kanan: belum ada → kotak kosong → berlabel dan bisa dipilih.
 */
export function ToothSurfacePanel({
    cells,
    stage,
    form,
    entries,
    conditions,
    surfaceLabel,
    onFormChange,
    onToggle,
}: {
    cells: SurfaceCell[];
    stage: SurfaceStage;
    form: ToothDraftForm;
    entries: OdontogramDraftEntry[];
    conditions: ToothConditionOption[];
    surfaceLabel: (surface: SurfaceKey) => string;
    onFormChange: (form: ToothDraftForm) => void;
    onToggle: (surface: SurfaceKey) => void;
}) {
    const ready = stage === 'ready';
    const recordedColor = (surface: SurfaceKey) => {
        const entry = entries.find(
            (item) => asSurface(item.surface) === surface,
        );

        return entry === undefined
            ? null
            : conditionColor(entry.tooth_condition_id, conditions);
    };

    return (
        <fieldset className="contents">
            <legend className="sr-only">Permukaan</legend>
            <div
                className="odo-cell-sc odo-stage-item flex justify-center"
                data-stage={stage}
                aria-hidden={ready ? undefined : true}
                inert={!ready}
            >
                <ScopeSwitch
                    scope={form.scope}
                    onChange={(scope) =>
                        onFormChange({
                            ...form,
                            scope,
                            picked: scope === 'whole' ? [] : form.picked,
                        })
                    }
                />
            </div>
            {cells.map(({ surface, cell }, index) => (
                <div key={surface} className={cell}>
                    <SurfaceCard
                        surface={surface}
                        label={surfaceLabel(surface)}
                        checked={
                            form.scope === 'surfaces' &&
                            form.picked.includes(surface)
                        }
                        dimmed={form.scope === 'whole'}
                        recordedColor={recordedColor(surface)}
                        stage={stage}
                        order={index}
                        className="w-full"
                        onToggle={onToggle}
                    />
                </div>
            ))}
            <p
                className="odo-cell-ht odo-stage-item text-center text-xs text-muted-foreground"
                data-stage={stage}
            >
                {ready ? hintText(form) : ''}
            </p>
        </fieldset>
    );
}
