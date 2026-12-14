<?php

namespace App\Http\Requests\Admin;

use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Undangan asisten untuk satu dokter oleh Admin cabang [D-628 butir 1 dan 3]. */
class StoreDoctorAssistantInviteRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('createForDoctor', [DoctorAssistantInvite::class, $this->route('doctor')]);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('valid_days')) {
            $this->merge(['valid_days' => config('clinic.invite_valid_days_default')]);
        }

        // Satu cabang yang dipegang Admin dan tempat dokter berpraktik aktif: dipilih otomatis; lebih dari satu: Admin memilih.
        $candidates = $this->doctor()->activeBranches()->whereIn('branches.id', $this->user()->activeAdminBranchIds())->pluck('branches.id');
        if (! $this->filled('branch_id') && $candidates->count() === 1) {
            $this->merge(['branch_id' => $candidates->first()]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'branch_id' => ['bail', 'required', 'integer',
                Rule::exists('branches', 'id')->where('is_active', true)->whereIn('id', $this->user()->activeAdminBranchIds()),
                Rule::exists('doctor_branches', 'branch_id')->where('doctor_id', $this->doctor()->id)->where('is_active', true)],
            'valid_days' => ['bail', 'required', 'integer', 'min:'.config('clinic.invite_valid_days_min'), 'max:'.config('clinic.invite_valid_days_max')],
        ];
    }

    private function doctor(): Doctor
    {
        $doctor = $this->route('doctor');

        return $doctor instanceof Doctor ? $doctor : abort(404);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['branch_id.exists' => trans('assistants.unavailable_branch')];
    }
}
