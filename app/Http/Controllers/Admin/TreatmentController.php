<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateTreatment;
use App\Actions\Admin\UpdateTreatment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexTreatmentRequest;
use App\Http\Requests\Admin\StoreTreatmentRequest;
use App\Http\Requests\Admin\UpdateTreatmentRequest;
use App\Http\Resources\TreatmentResource;
use App\Models\Branch;
use App\Models\Treatment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TreatmentController extends Controller
{
    public function index(IndexTreatmentRequest $request): Response
    {
        $user = $request->user();
        $managesAll = $user->can('manageAll', Treatment::class);
        $filtered = $request->validated('branch_id');
        $branchId = $filtered === null ? null : (int) $filtered;

        $treatments = Treatment::query()
            ->with('branch')
            ->when(! $managesAll, fn (Builder $query) => $query->where(fn (Builder $scope) => $scope
                ->whereNull('branch_id')->orWhereIn('branch_id', $user->loadMissing('adminBranches')->adminBranches->modelKeys())))
            ->when($branchId !== null, fn (Builder $query) => $query->where(fn (Builder $scope) => $scope
                ->whereNull('branch_id')->orWhere('branch_id', $branchId)))
            ->orderBy('sort_order')->orderBy('id')
            ->get();
        $option = fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name];

        return Inertia::render('admin/treatments', [
            'treatments' => TreatmentResource::collection($treatments)->resolve($request),
            'filters' => ['branch_id' => $branchId],
            'filter_branches' => $managesAll ? Branch::query()->orderBy('id')->get(['id', 'name'])->map($option)->all() : [],
            'create_branches' => $managesAll ? [] : $user->activeAdminBranches()->map($option)->all(),
            'can_create' => $user->can('create', Treatment::class),
        ]);
    }

    public function store(StoreTreatmentRequest $request, CreateTreatment $createTreatment): RedirectResponse
    {
        $treatment = $createTreatment->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('treatments.created', ['name' => $treatment->name])]);

        return to_route('admin.treatments.index');
    }

    public function update(UpdateTreatmentRequest $request, Treatment $treatment, UpdateTreatment $updateTreatment): RedirectResponse
    {
        $updated = $updateTreatment->handle($treatment, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('treatments.updated', ['name' => $updated->name])]);

        return to_route('admin.treatments.index');
    }
}
