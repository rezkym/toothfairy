<?php

namespace App\Http\Requests\Staff;

use App\Enums\PeriodontalSite;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use App\Support\PeriodontalMeasurements;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SavePeriodontalToothRequest extends FormRequest
{
    public function authorize(): Response
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit ? Gate::inspect('updateOdontogram', $visit) : Response::denyAsNotFound();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'sites' => ['present', 'array', 'max:'.count(PeriodontalSite::cases())],
            'sites.*' => ['array'],
            'sites.*.site' => ['bail', 'required', Rule::enum(PeriodontalSite::class), 'distinct:strict'],
            'sites.*.probing_depth_mm' => ['nullable', 'integer', 'between:'.PeriodontalMeasurements::PROBING_DEPTH_MIN.','.PeriodontalMeasurements::PROBING_DEPTH_OVER],
            'sites.*.recession_mm' => ['nullable', 'integer', 'between:'.PeriodontalMeasurements::RECESSION_MIN.','.PeriodontalMeasurements::RECESSION_MAX],
            'sites.*.bleeding' => ['sometimes', 'boolean'],
            'sites.*.plaque' => ['sometimes', 'boolean'],
            'sites.*.pus' => ['sometimes', 'boolean'],
            'sites.*.tartar' => ['sometimes', 'boolean'],
            ...ClinicalVersion::rules(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['sites.*.site.distinct' => trans('medical-records.periodontal_duplicate_site'), ...ClinicalVersion::messages()];
    }
}
