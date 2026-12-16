<?php

namespace App\Exceptions;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Pasien baru ditahan karena mirip pasien yang sudah ada. `$patients` hanya untuk petugas; jalur pemilik akun tidak meneruskannya. */
class SimilarPatientsFound extends ValidationException
{
    private const NIK_UNIQUE_INDEX = 'patients_nik_unique';

    /** @param Collection<int, Patient> $patients */
    public function __construct(public readonly Collection $patients, public readonly bool $matchedByNik)
    {
        $validator = Validator::make([], []);
        $validator->errors()->add('similar_patient', __('patients.similar_patient'));

        parent::__construct($validator);
    }

    /**
     * Penegasan "orang lain" hanya melewatkan kemiripan selain NIK; NIK yang sama selalu ditahan.
     *
     * @param  array{patients: Collection<int, Patient>, matched_by_nik: bool}  $similar
     *
     * @throws self
     */
    public static function throwUnlessConfirmed(array $similar, bool $confirmed): void
    {
        if ($similar['matched_by_nik'] || ($similar['patients']->isNotEmpty() && ! $confirmed)) {
            throw new self($similar['patients'], $similar['matched_by_nik']);
        }
    }

    /** Dua penyimpanan serentak dengan NIK sama: yang kalah mendapat galat isian NIK. Pelanggaran indeks unik lain dikembalikan apa adanya. */
    public static function nikErrorFrom(UniqueConstraintViolationException $exception, string $messageKey): UniqueConstraintViolationException|ValidationException
    {
        return $exception->index === self::NIK_UNIQUE_INDEX
            ? ValidationException::withMessages(['nik' => trans($messageKey)]) : $exception;
    }
}
