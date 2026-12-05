<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateToothCondition;
use App\Actions\Admin\UpdateToothCondition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreToothConditionRequest;
use App\Http\Requests\Admin\UpdateToothConditionRequest;
use App\Http\Resources\ToothConditionResource;
use App\Models\ToothCondition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ToothConditionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ToothCondition::class);

        return Inertia::render('admin/tooth-conditions', [
            'toothConditions' => ToothConditionResource::collection(
                ToothCondition::query()->orderBy('sort_order')->orderBy('id')->get(),
            )->resolve($request),
        ]);
    }

    public function store(StoreToothConditionRequest $request, CreateToothCondition $createToothCondition): RedirectResponse
    {
        $condition = $createToothCondition->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('tooth-conditions.created', ['name' => $condition->label])]);

        return to_route('admin.tooth-conditions.index');
    }

    public function update(UpdateToothConditionRequest $request, ToothCondition $toothCondition, UpdateToothCondition $updateToothCondition): RedirectResponse
    {
        $condition = $updateToothCondition->handle($toothCondition, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('tooth-conditions.updated', ['name' => $condition->label])]);

        return to_route('admin.tooth-conditions.index');
    }
}
