import { useState } from 'react';

import { OdontogramArch } from '@/components/odontogram/odontogram-arch';
import { OdontogramEntryList } from '@/components/odontogram/odontogram-entry-list';
import { OdontogramLegend } from '@/components/odontogram/odontogram-legend';
import { OdontogramModeSwitch } from '@/components/odontogram/odontogram-mode-switch';
import { initialOdontogramMode } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import { periodontalChart } from '@/components/odontogram/periodontal-data';
import type { PeriodontalMeasurement } from '@/components/odontogram/periodontal-data';
import type { PatientOdontogramEntry } from '@/components/visits-history/patient-visit';

/**
 * Kondisi yang tampil di grafik pasien, dibentuk dari entri (D-192 d2): `code`/`symbol`/`color` dari server agar singkatan dan garis
 * warna sama dengan staf (D-228) (keputusan USER D-180 b, domains/07-odontogram/spec.md §6.7). ID hanya kunci lokal tampilan (bukan ID server).
 */
function toChart(entries: PatientOdontogramEntry[]): {
    conditions: ToothConditionOption[];
    rows: OdontogramDraftEntry[];
} {
    const conditions: ToothConditionOption[] = [];
    const rows = entries.map((entry) => {
        let condition = conditions.find(
            (item) => item.code === entry.condition_code,
        );

        if (condition === undefined) {
            condition = {
                id: conditions.length + 1,
                code: entry.condition_code,
                label: entry.condition_label,
                symbol: entry.symbol,
                color: entry.color,
            };
            conditions.push(condition);
        }

        return {
            tooth_number: entry.tooth_number,
            surface: entry.surface,
            surface_label: entry.surface_label,
            tooth_condition_id: condition.id,
            condition_label: entry.condition_label,
            note: entry.note,
            recorded_on: null,
        };
    });

    return { conditions, rows };
}

/**
 * Odontogram terlihat pasien (domains/07-odontogram/ui.md §3.8 `patient/visits/show`, ODONTO-07, domains/07-odontogram/ui.md §3.8, D-192 d): pengalih "Jenis gigi"
 * (kontrol sekunder berlabel), grafik hanya-baca (tanpa dialog; hover/fokus menampilkan teks lengkap) dengan garis, area, dan
 * titik periodontal bila server mengirim ukuran, legenda "Keterangan" dari kondisi yang tampil, dan daftar "Entri kunjungan
 * ini". Dirender hanya bila server mengirim `odontogram` (ditandai terlihat).
 */
export function PatientVisitOdontogram({
    entries,
    measurements,
}: {
    entries: PatientOdontogramEntry[];
    /** Ukuran periodontal kunjungan ini (`odontogram_detail.periodontal.measurements`); tanpa itu hanya kondisi gigi. */
    measurements?: PeriodontalMeasurement[];
}) {
    const { conditions, rows } = toChart(entries);
    const periodontal =
        measurements === undefined ? undefined : periodontalChart(measurements);
    const [mode, setMode] = useState(() =>
        initialOdontogramMode(entries.map((entry) => entry.tooth_number)),
    );

    return (
        <section
            data-test="patient-visit-odontogram"
            aria-labelledby="patient-visit-odontogram-title"
            className="grid gap-4 rounded-2xl border border-border bg-card p-4 md:p-5"
        >
            <h2
                id="patient-visit-odontogram-title"
                className="text-base font-semibold"
            >
                Odontogram
            </h2>
            <div className="flex flex-wrap items-center gap-x-2">
                <p className="text-(length:--odo-text-label) font-semibold">
                    Jenis gigi
                </p>
                <OdontogramModeSwitch mode={mode} onChange={setMode} />
            </div>
            <div className="rounded-3xl bg-card shadow-soft ring-1 ring-border">
                <OdontogramArch
                    mode={mode}
                    entries={rows}
                    conditions={conditions}
                    readOnly
                    periodontal={periodontal}
                    measurements={measurements}
                />
            </div>
            {conditions.length > 0 && (
                <OdontogramLegend
                    conditions={conditions}
                    inactiveLabels={[]}
                    showFlags={measurements !== undefined}
                    hasPeriodontalData={
                        periodontal !== undefined &&
                        Object.keys(periodontal).length > 0
                    }
                />
            )}
            <OdontogramEntryList
                entries={rows}
                conditions={conditions}
                errors={{}}
                timeZone="UTC"
            />
        </section>
    );
}
