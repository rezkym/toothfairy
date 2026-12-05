<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateBranch;
use App\Actions\Admin\ListBranches;
use App\Actions\Admin\UpdateBranch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexBranchRequest;
use App\Http\Requests\Admin\StoreBranchRequest;
use App\Http\Requests\Admin\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(IndexBranchRequest $request, ListBranches $listBranches): Response
    {
        $user = $request->user();

        return Inertia::render('admin/branches', [
            'branches' => BranchResource::collection($listBranches->handle($request->validated('q'), $user, $request->perPage())),
            'filters' => ['q' => $request->validated('q')],
            // Satu sumber aturan P2: Admin cabang tidak membuat cabang dan tidak mengubah zona waktu/status [D-244 P2].
            'can_manage_all' => ! $user->isBranchScopedAdmin(),
        ]);
    }

    public function store(StoreBranchRequest $request, CreateBranch $createBranch): RedirectResponse
    {
        $branch = $createBranch->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('branches.created', ['name' => $branch->name])]);

        return to_route('admin.branches.index');
    }

    public function update(UpdateBranchRequest $request, Branch $branch, UpdateBranch $updateBranch): RedirectResponse
    {
        $branch = $updateBranch->handle($branch, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('branches.updated', ['name' => $branch->name])]);

        return to_route('admin.branches.index');
    }
}
