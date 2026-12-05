<?php

namespace App\Http\Requests\Staff;

use App\Enums\Dentition;
use App\Models\Visit;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SetPatientDentitionRequest extends FormRequest
{
    public function authorize(): Response
    {
        $visit = $this->route('visit');

        return $visit instanceof Visit ? Gate::inspect('updateOdontogram', $visit) : Response::denyAsNotFound();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['dentition' => ['present', 'nullable', Rule::enum(Dentition::class)]];
    }

    public function dentition(): ?Dentition
    {
        $value = $this->validated('dentition');

        return $value === null ? null : Dentition::from($value);
    }
}
