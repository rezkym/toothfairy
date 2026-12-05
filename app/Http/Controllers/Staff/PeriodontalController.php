<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Periodontal\SavePeriodontalTooth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SavePeriodontalToothRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;

class PeriodontalController extends Controller
{
    public function update(SavePeriodontalToothRequest $request, Visit $visit, int $tooth, SavePeriodontalTooth $savePeriodontalTooth): RedirectResponse
    {
        $savePeriodontalTooth->handle($visit, $tooth, $request->validated('sites'), $request->user());

        return back();
    }
}
