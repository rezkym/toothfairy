<?php

namespace App\Actions\Patients;

use App\Actions\Numbering\ReserveNextNumber;
use App\Enums\Gender;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use App\Support\ClinicClock;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreatePatient
{
    public function __construct(
        private readonly ReserveNextNumber $reserveNextNumber,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, ?User $actor = null, ?AppointmentSession $session = null): Patient
    {
        if (($actor === null) !== ($session === null)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($attributes, $actor, $session): Patient {
            $patientAttributes = $actor !== null && $session !== null
                ? $this->offlineAttributes($attributes, $actor, $session) : $attributes;
            $year = ClinicClock::toBranchTimezone(now(), config('clinic.timezone'))->year;
            $number = $this->reserveNextNumber->handle('medical_record:'.$year);

            return Patient::query()->create([
                ...$patientAttributes,
                'medical_record_number' => sprintf('RM-%d-%05d', $year, $number),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function offlineAttributes(array $attributes, User $actor, AppointmentSession $session): array
    {
        $currentSession = AppointmentSession::query()->with(['doctor', 'branch'])->lockForUpdate()->findOrFail($session->id);
        Gate::forUser($actor)->authorize('createForStaff', [Patient::class, $currentSession]);
        $validated = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string'],
            'nik' => ['bail', 'nullable', 'string', 'digits:16'],
            'birth_date' => ['nullable', 'date_format:Y-m-d'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'address' => ['nullable', 'string'],
        ])->validate();

        return [
            ...Arr::only($validated, ['name', 'nik', 'birth_date', 'gender', 'address']),
            'phone' => PhoneNumber::normalize($validated['phone']),
            'account_user_id' => null,
            'relationship_to_account' => null,
            'created_by_user_id' => $actor->id,
        ];
    }
}
