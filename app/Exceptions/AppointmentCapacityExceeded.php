<?php

namespace App\Exceptions;

use App\Models\AppointmentSession;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AppointmentCapacityExceeded extends ValidationException
{
    /** @param Collection<int, AppointmentSession> $alternativeSessions */
    public function __construct(public readonly Collection $alternativeSessions = new Collection)
    {
        $validator = Validator::make([], []);
        $validator->errors()->add('appointment_session_id', __('appointments.capacity_full'));

        parent::__construct($validator);
    }
}
