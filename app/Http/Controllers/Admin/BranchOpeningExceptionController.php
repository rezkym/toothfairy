<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateBranchOpeningException;
use App\Actions\Admin\DeleteBranchOpeningException;
use App\Actions\Admin\UpdateBranchOpeningException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeleteBranchOpeningExceptionRequest;
use App\Http\Requests\Admin\StoreBranchOpeningExceptionRequest;
use App\Http\Requests\Admin\UpdateBranchOpeningExceptionRequest;
use App\Models\Branch;
use App\Models\BranchOpeningException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Pengecualian jam buka per tanggal: tambah, ubah, hapus lewat sheet Cabang [D-619, D-622]. */
class BranchOpeningExceptionController extends Controller
{
    public function store(StoreBranchOpeningExceptionRequest $request, Branch $branch, CreateBranchOpeningException $create): RedirectResponse
    {
        $exception = $create->handle($branch, $request->validated(), $request->user());

        return $this->saved('opening_exception_created', $exception);
    }

    public function update(UpdateBranchOpeningExceptionRequest $request, Branch $branch, BranchOpeningException $openingException, UpdateBranchOpeningException $update): RedirectResponse
    {
        $exception = $update->handle($branch, $openingException, $request->validated(), $request->user());

        return $this->saved('opening_exception_updated', $exception);
    }

    public function destroy(DeleteBranchOpeningExceptionRequest $request, Branch $branch, BranchOpeningException $openingException, DeleteBranchOpeningException $delete): RedirectResponse
    {
        $delete->handle($branch, $openingException, $request->user());

        return $this->saved('opening_exception_deleted', $openingException);
    }

    private function saved(string $message, BranchOpeningException $exception): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => trans("branches.{$message}", ['date' => $exception->date->isoFormat('D MMM Y')])]);

        return back();
    }
}
