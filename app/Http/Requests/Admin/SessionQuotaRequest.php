<?php

namespace App\Http\Requests\Admin;

use App\Support\BranchSessionQuotas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Aturan isian kuota awal dan batas maksimal satu cabang atau semua cabang; subkelas hanya menentukan izinnya [D-626]. */
abstract class SessionQuotaRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'initial_capacity' => ['bail', 'required', 'integer', 'min:1'],
            'max_capacity' => ['bail', 'required', 'integer', 'min:1', 'max:'.BranchSessionQuotas::COLUMN_LIMIT],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'initial_capacity.required' => trans('system-settings.session_quota.initial_required'),
            'initial_capacity.integer' => trans('system-settings.session_quota.initial_integer'),
            'initial_capacity.min' => trans('system-settings.session_quota.initial_min'),
            'max_capacity.required' => trans('system-settings.session_quota.max_required'),
            'max_capacity.integer' => trans('system-settings.session_quota.max_integer'),
            'max_capacity.min' => trans('system-settings.session_quota.max_min'),
            'max_capacity.max' => trans('system-settings.session_quota.max_max', ['max' => BranchSessionQuotas::COLUMN_LIMIT]),
        ];
    }

    /**
     * Kuota awal tidak boleh melebihi batas maksimal yang dikirim, dicek setelah kedua isian lolos aturan dasar.
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['initial_capacity', 'max_capacity'])) {
                return;
            }
            if ($this->integer('initial_capacity') > $this->integer('max_capacity')) {
                $validator->errors()->add('initial_capacity', trans('system-settings.session_quota.initial_above_max'));
            }
        }];
    }

    /** @return array{initial_capacity: int, max_capacity: int} */
    public function quota(): array
    {
        return ['initial_capacity' => $this->integer('initial_capacity'), 'max_capacity' => $this->integer('max_capacity')];
    }
}
