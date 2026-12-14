<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpdateBranchOpeningHours;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBranchOpeningHoursRequest;
use App\Http\Resources\BranchOpeningHoursResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** Jam buka mingguan satu cabang: baca untuk sheet Cabang dan simpan tujuh hari sekaligus [D-619]. */
class BranchOpeningHoursController extends Controller
{
    public function show(Request $request, Branch $branch): JsonResponse
    {
        Gate::authorize('manageOpeningHours', $branch);

        return response()->json((new BranchOpeningHoursResource($branch))->resolve($request), 200, ['Cache-Control' => 'no-store']);
    }

    public function update(UpdateBranchOpeningHoursRequest $request, Branch $branch, UpdateBranchOpeningHours $updateOpeningHours): RedirectResponse
    {
        $updateOpeningHours->handle($branch, $request->openDays(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('branches.opening_hours_saved', ['name' => $branch->name])]);

        return back();
    }
}
