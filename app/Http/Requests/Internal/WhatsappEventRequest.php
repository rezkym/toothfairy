<?php

namespace App\Http\Requests\Internal;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Dasar semua bentuk peristiwa dari service WhatsApp ke `POST internal/whatsapp/events` (domains/12-whatsapp-service/backend.md §1). Penerima tanpa
 * sesi dan tanpa `Accept: application/json`, jadi setiap penolakan dijawab langsung sebagai 422 JSON tetap yang tidak memantulkan nilai kiriman.
 */
abstract class WhatsappEventRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json(['error_code' => 'invalid_event'], 422));
    }
}
