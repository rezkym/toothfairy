<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Cek versi simpanan klinis (domains/06-clinical-records/spec.md §4.18): aturan isian `base_version`, satu-satunya
 * pembanding, dan versi baru yang dikirim balik ke layar.
 */
class ClinicalVersion
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return ['base_version' => ['required', 'integer', 'min:0']];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        $message = trans('medical-records.version_missing');

        return ['base_version.required' => $message, 'base_version.integer' => $message, 'base_version.min' => $message];
    }

    /** Dipanggil sesudah kunjungan dikunci dan sebelum tulisan apa pun; isi yang sama dari versi lama tetap ditolak. */
    public static function ensureCurrent(int $currentVersion, int $baseVersion): void
    {
        if ($baseVersion !== $currentVersion) {
            throw ValidationException::withMessages(['base_version' => trans('medical-records.version_conflict')]);
        }
    }

    /**
     * Flash `saved_version`. Identitasnya ikut dikirim karena flash dititipkan di sesi dan bisa terambil jawaban permintaan
     * lain; layar hanya boleh memakai versi yang memang miliknya.
     *
     * @param  'medical_record'|'odontogram'|'periodontal'|'follow_up'  $kind
     */
    public static function flashSaved(string $kind, int $visitId, int $version, ?int $toothNumber = null, ?int $followUpId = null): void
    {
        Inertia::flash('saved_version', [
            'kind' => $kind, 'visit_id' => $visitId, 'tooth_number' => $toothNumber, 'follow_up_id' => $followUpId, 'version' => $version,
        ]);
    }
}
