<?php

namespace App\Support;

use App\Models\OdontogramEntry;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Collection;

/**
 * Kondisi gigi terakhir pasien sebagai titik awal kunjungan ini [PRD ODONTO-04, schema §4.8.7, D-178]. Hanya entri aktif
 * yang dihitung, dan penyaringannya sebelum ROW_NUMBER agar entri yang sudah diganti tidak memenangkan peringkat [D-179].
 */
class LatestOdontogram
{
    /**
     * Per pasangan (tooth_number, surface): entri dari kunjungan dengan started_at terbaru (seri: id kunjungan terbesar).
     * Hanya kunjungan pasien yang sama dengan dokter dan cabang yang sama, dan started_at lebih awal dari kunjungan ini;
     * perluasan lintas dokter/cabang beserta log ACCESS-12 menunggu MT-T6.9-01. Atribut tambahan `source_started_at`.
     *
     * @return Collection<int, OdontogramEntry>
     */
    public static function forVisit(Visit $visit): Collection
    {
        $ranked = OdontogramEntry::query()->active()
            ->join('visits', 'visits.id', '=', 'odontogram_entries.visit_id')
            ->where('visits.patient_id', $visit->patient_id)
            ->where('visits.doctor_id', $visit->doctor_id)
            ->where('visits.branch_id', $visit->branch_id)
            ->where('visits.started_at', '<', $visit->started_at)
            ->select('odontogram_entries.*', 'visits.started_at as source_started_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY odontogram_entries.tooth_number, odontogram_entries.surface ORDER BY visits.started_at DESC, visits.id DESC) as latest_rank');

        return OdontogramEntry::query()->fromSub($ranked, 'odontogram_entries')->where('latest_rank', 1)
            ->with('toothCondition')->get()
            ->sort(fn (OdontogramEntry $a, OdontogramEntry $b): int => OdontogramEntries::sortKey($a->tooth_number, $a->surface?->value)
                <=> OdontogramEntries::sortKey($b->tooth_number, $b->surface?->value))
            ->values();
    }
}
