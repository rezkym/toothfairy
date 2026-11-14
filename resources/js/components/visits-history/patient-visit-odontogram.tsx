import { useMemo, useState } from 'react';

import { OdontogramChart } from '@/components/odontogram/odontogram-chart';
import { OdontogramEntryList } from '@/components/odontogram/odontogram-entry-list';
import { OdontogramLegend } from '@/components/odontogram/odontogram-legend';
import { OdontogramModeSwitch } from '@/components/odontogram/odontogram-mode-switch';
import { initialOdontogramMode } from '@/components/odontogram/odontogram-options';
import type {
    OdontogramDraftEntry,
    ToothConditionOption,
} from '@/components/odontogram/odontogram-options';
import type { PatientOdontogramEntry } from '@/components/visits-history/patient-visit';

/**
 * Kondisi yang tampil di grafik pasien, dibentuk dari entri (D-192 d2): `code`/`symbol`/`color` dari server agar singkatan dan garis
 * warna sama dengan staf (D-228) (keputusan USER D-180 b, glossary §6.2). ID hanya kunci lokal tampilan (bukan ID server).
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
 * Odontogram terlihat pasien (design/06 §3 `patient/visits/show`, ODONTO-07, design/04 §12, D-192 d): pengalih "Jenis gigi",
 * grafik hanya-baca (tanpa dialog; hover/fokus menampilkan teks lengkap), legenda "Keterangan" dari kondisi yang tampil, dan
 * daftar "Entri kunjungan ini". Dirender hanya bila server mengirim `odontogram` (ditandai terlihat).
 */
export function PatientVisitOdontogram({
    entries,
}: {
    entries: PatientOdontogramEntry[];
}) {
    const { conditions, rows } = useMemo(() => toChart(entries), [entries]);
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
            <OdontogramModeSwitch mode={mode} onChange={setMode} />
            <OdontogramChart
                mode={mode}
                entries={rows}
                conditions={conditions}
                readOnly
            />
            {conditions.length > 0 && (
                <OdontogramLegend conditions={conditions} inactiveLabels={[]} />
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
