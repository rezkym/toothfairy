<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Periodontal\SavePeriodontalTooth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SavePeriodontalToothRequest;
use App\Models\Visit;
use App\Support\ClinicalVersion;
use Illuminate\Http\RedirectResponse;

class PeriodontalController extends Controller
{
    public function update(SavePeriodontalToothRequest $request, Visit $visit, int $tooth, SavePeriodontalTooth $savePeriodontalTooth): RedirectResponse
    {
        $version = $savePeriodontalTooth->handle($visit, $tooth, $request->validated(), $request->user());
        ClinicalVersion::flashSaved('periodontal', $visit->id, $version, toothNumber: $tooth);

        return back();
    }
}
