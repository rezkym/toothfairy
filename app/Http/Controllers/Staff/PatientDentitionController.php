<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Periodontal\SetPatientDentition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SetPatientDentitionRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;

class PatientDentitionController extends Controller
{
    public function update(SetPatientDentitionRequest $request, Visit $visit, SetPatientDentition $setPatientDentition): RedirectResponse
    {
        $setPatientDentition->handle($visit, $request->dentition(), $request->user());

        return back();
    }
}
