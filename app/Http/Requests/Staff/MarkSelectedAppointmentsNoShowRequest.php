<?php

namespace App\Http\Requests\Staff;

use App\Models\Appointment;
use Illuminate\Support\Facades\Gate;

class MarkSelectedAppointmentsNoShowRequest extends SelectedAppointmentsRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewQueue', Appointment::class)->allowed();
    }
}
