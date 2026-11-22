import { toothMarks } from '@/components/odontogram/odontogram-marks';
import type {
    OdontogramDraftEntry,
    OdontogramMode,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { clinicalToothOrder } from '@/components/odontogram/periodontal-data';

/** Urutan klinis probing untuk jenis gigi aktif; gigi yang tercatat hilang dilewati. */
export function probingToothOrder(
    mode: OdontogramMode,
    entries: OdontogramDraftEntry[],
    conditions: ToothConditionOption[],
): number[] {
    const absent = new Set(
        [...new Set(entries.map((entry) => entry.tooth_number))].filter(
            (tooth) =>
                toothMarks(
                    entries.filter((entry) => entry.tooth_number === tooth),
                    conditions,
                ).presence === 'absent',
        ),
    );

    return clinicalToothOrder(mode).filter((tooth) => !absent.has(tooth));
}
