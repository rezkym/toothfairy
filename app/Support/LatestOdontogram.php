<?php

namespace App\Support;

use App\Models\OdontogramEntry;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Kondisi gigi terakhir pasien sebagai titik awal kunjungan ini [PRD ODONTO-04, domains/07-odontogram/spec.md §4.2, D-178]. Hanya entri aktif
 * yang dihitung, dan penyaringannya sebelum ROW_NUMBER agar entri yang sudah diganti tidak memenangkan peringkat [D-179].
 */
class LatestOdontogram
{
    /**
     * Per pasangan (tooth_number, surface): entri dari kunjungan dengan started_at terbaru (seri: id kunjungan terbesar), hanya
     * kunjungan pasien yang sama dengan started_at lebih awal dari kunjungan ini. Pembaca semua rekam medis dan pembaca dokter
     * [D-191 (d)2]: semua dokter dan cabang ikut (pembacaan dicatat `LogSuperadminMedicalRead` atau `LogCrossDoctorHistoryRead`,
     * ACCESS-12); pembaca lain (asisten, juga akun dokter yang bertindak
     * sebagai asisten pada kunjungan ini, D-599): hanya dokter dan cabang yang sama [D-178]. Atribut tambahan `source_started_at` dan `source_doctor_id` (kunjungan sumber).
     *
     * @return Collection<int, OdontogramEntry>
     */
    public static function forVisit(Visit $visit, User $viewer): Collection
    {
        $ranked = OdontogramEntry::query()->active()
            ->join('visits', 'visits.id', '=', 'odontogram_entries.visit_id')
            ->where('visits.patient_id', $visit->patient_id)
            ->where('visits.started_at', '<', $visit->started_at)
            ->when(! $viewer->readsAllClinicalRecords() && (! $viewer->hasRole('doctor') || Gate::forUser($viewer)->allows('actsAsAssistant', $visit)), fn (Builder $query) => $query
                ->where('visits.doctor_id', $visit->doctor_id)->where('visits.branch_id', $visit->branch_id))
            ->select('odontogram_entries.*', 'visits.started_at as source_started_at', 'visits.doctor_id as source_doctor_id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY odontogram_entries.tooth_number, odontogram_entries.surface ORDER BY visits.started_at DESC, visits.id DESC) as latest_rank');

        return OdontogramEntry::query()->fromSub($ranked, 'odontogram_entries')->where('latest_rank', 1)
            ->with('toothCondition')->get()
            ->sort(fn (OdontogramEntry $a, OdontogramEntry $b): int => OdontogramEntries::sortKey($a->tooth_number, $a->surface?->value)
                <=> OdontogramEntries::sortKey($b->tooth_number, $b->surface?->value))
            ->values();
    }
}
