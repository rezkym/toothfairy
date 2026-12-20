<?php

namespace App\Http\Requests\Staff;

use App\Enums\SessionState;
use App\Models\AppointmentSession;
use App\Support\BranchSessionQuotas;
use App\Support\WhatsappSendChoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('update', $this->route('session'))->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'date' => ['bail', 'sometimes', 'required', 'date_format:Y-m-d'],
            'start_time' => ['bail', 'sometimes', 'required', 'date_format:H:i'],
            'end_time' => ['bail', 'sometimes', 'required', 'date_format:H:i'],
            'capacity' => ['bail', 'sometimes', 'required', 'integer', 'min:1'],
            'state' => ['sometimes', 'required', Rule::enum(SessionState::class)],
            // D-856, D-857: whatsapp_send tidak wajib di validasi; SaveSession mewajibkannya hanya bila jam berubah atau sesi dibatalkan dan ada pendaftaran terdampak.
            ...WhatsappSendChoice::bulkRules('sometimes', null),
            // D-846, D-857: alasan hanya ikut ke WhatsApp, untuk ubah jam dan batal sesi.
            'whatsapp_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return WhatsappSendChoice::messages();
    }

    /**
     * Kuota yang berubah harus dalam batas maksimal cabang sesi; nilai yang sama dengan tersimpan tetap diterima [D-626].
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $session = $this->route('session');
            if (! $session instanceof AppointmentSession || ! $this->has('capacity') || $validator->errors()->has('capacity')) {
                return;
            }
            $error = BranchSessionQuotas::capacityError($session->branch_id, $this->integer('capacity'), $session->capacity);
            if ($error !== null) {
                $validator->errors()->add('capacity', $error);
            }
        }];
    }
}
