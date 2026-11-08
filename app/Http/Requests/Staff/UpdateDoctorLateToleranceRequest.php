<?php

namespace App\Http\Requests\Staff;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateDoctorLateToleranceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $doctor = $this->route('doctor');

        return $doctor instanceof Doctor && Gate::authorize('updateLateTolerance', $doctor)->allowed();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['late_after_minutes' => ['bail', 'required', 'integer', 'min:1', 'max:65535']];
    }
}
