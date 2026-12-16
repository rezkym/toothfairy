<?php

namespace App\Http\Requests\Staff;

use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreWalkInAppointmentRequest extends FormRequest
{
    private const PATIENT_MODES = ['existing', 'temporary_account', 'offline', 'family_member'];

    private ?AppointmentSession $walkInSession = null;

    public function authorize(): bool
    {
        return Gate::authorize('viewWalkIn', Patient::class)->allowed();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $mode = $this->input('patient_mode');
        $isNew = in_array($mode, ['temporary_account', 'offline', 'family_member'], true);
        $hasIdentity = in_array($mode, ['offline', 'family_member'], true);

        return [
            'appointment_session_id' => ['required', 'integer'],
            'patient_mode' => ['required', Rule::in(self::PATIENT_MODES)],
            'identity_verified' => ['accepted'],
            'patient_id' => [Rule::requiredIf($mode === 'existing'), Rule::prohibitedIf($mode !== 'existing'), 'integer'],
            'account_user_id' => [Rule::requiredIf($mode === 'family_member'), Rule::prohibitedIf($mode !== 'family_member'), 'integer'],
            'name' => [Rule::requiredIf($isNew), Rule::prohibitedIf(! $isNew), 'string', 'max:150'],
            'phone' => [Rule::requiredIf(in_array($mode, ['temporary_account', 'offline'], true)), Rule::prohibitedIf(! in_array($mode, ['temporary_account', 'offline'], true)), 'string'],
            'relationship_to_account' => [Rule::prohibitedIf($mode !== 'family_member'), 'nullable', Rule::enum(FamilyRelationship::class)->except([FamilyRelationship::Self])],
            'nik' => [Rule::prohibitedIf(! $hasIdentity), 'nullable', 'string', 'digits:16'],
            'birth_date' => [Rule::prohibitedIf(! $hasIdentity), 'nullable', 'date_format:Y-m-d'],
            'gender' => [Rule::prohibitedIf(! $hasIdentity), 'nullable', Rule::enum(Gender::class)],
            'address' => [Rule::prohibitedIf(! $hasIdentity), 'nullable', 'string'],
            'confirm_new_patient' => [Rule::prohibitedIf(! $hasIdentity), 'nullable', 'boolean'],
        ];
    }

    protected function passedValidation(): void
    {
        Gate::authorize('createForStaff', [Appointment::class, $this->appointmentSession()]);
        Gate::authorize('createForStaff', [Patient::class, $this->appointmentSession()]);
        if ($this->validated('patient_mode') === 'existing') {
            $this->patient();
        }
        if ($this->validated('patient_mode') === 'family_member') {
            $this->owner();
        }
    }

    public function appointmentSession(): AppointmentSession
    {
        return $this->walkInSession ??= AppointmentSession::query()->with(['doctor', 'branch'])->findOrFail($this->integer('appointment_session_id'));
    }

    /** @return 'existing'|'temporary_account'|'offline'|'family_member' */
    public function patientMode(): string
    {
        return $this->validated('patient_mode');
    }

    public function patient(): Patient
    {
        return Patient::query()->findOrFail($this->integer('patient_id'));
    }

    public function owner(): User
    {
        return User::query()->role('patient')->where('account_status', AccountStatus::Active)->findOrFail($this->integer('account_user_id'));
    }
}
