<?php

namespace App\Http\Requests\Staff;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Support\BranchSessionQuotas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreManualSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', AppointmentSession::class)->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['bail', 'required', 'integer'],
            'branch_id' => ['bail', 'required', 'integer'],
            'date' => ['bail', 'required', 'date_format:Y-m-d'],
            'start_time' => ['bail', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'required', 'date_format:H:i'],
            'capacity' => ['bail', 'required', 'integer', 'min:1'],
            'state' => ['sometimes', 'required', Rule::enum(SessionState::class)],
            // D-648: wajib-tidaknya dinilai Action dari baris dokter yang terkunci; di sini hanya bentuknya.
            'late_after_minutes' => ['bail', 'nullable', 'integer', 'min:1', 'max:65535'],
        ];
    }

    /**
     * Batas atas kuota = batas maksimal cabang yang dipilih [D-626].
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['branch_id', 'capacity'])) {
                return;
            }
            $error = BranchSessionQuotas::capacityError($this->integer('branch_id'), $this->integer('capacity'));
            if ($error !== null) {
                $validator->errors()->add('capacity', $error);
            }
        }];
    }
}
