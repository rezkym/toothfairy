<?php

namespace App\Actions\Patients;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Mencari pasien yang mirip calon pasien baru (domains/01-auth-account/spec.md §4 Pasien yang mirip dan NIK unik). Hasilnya memuat identitas
 * pasien lain, jadi hak pemanggil wajib diperiksa lebih dulu oleh Action yang memanggil.
 */
class FindSimilarPatients
{
    private const CANDIDATE_LIMIT = 5;

    /**
     * @param  string|null  $phone  sudah dinormalkan `PhoneNumber`
     * @return array{patients: Collection<int, Patient>, matched_by_nik: bool}
     */
    public function handle(string $name, ?string $phone, ?string $nik, ?string $birthDate): array
    {
        if ($nik === null && $birthDate === null) {
            return ['patients' => new Collection, 'matched_by_nik' => false];
        }

        $patients = Patient::query()->with('accountUser')
            ->where(function (Builder $match) use ($name, $phone, $nik, $birthDate): void {
                $match->when($nik !== null, fn (Builder $query) => $query->where('nik', $nik));
                $match->when($birthDate !== null, fn (Builder $query) => $query->orWhere(fn (Builder $weak) => $weak->where('birth_date', $birthDate)
                    ->where(fn (Builder $contact) => $contact->where('name', trim($name))
                        ->when($phone !== null, fn (Builder $query) => $query->orWhere('phone', $phone)))));
            })
            // Pemilik NIK didahulukan; pasien tanpa NIK bernilai NULL sehingga berada di belakang.
            ->when($nik !== null, fn (Builder $query) => $query->orderByRaw('nik = ? desc', [$nik]))
            ->orderBy('id')->limit(self::CANDIDATE_LIMIT)->get();

        return ['patients' => $patients, 'matched_by_nik' => $nik !== null && $patients->first()?->nik === $nik];
    }
}
