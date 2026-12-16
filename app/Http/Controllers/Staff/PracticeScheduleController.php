<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Schedules\SavePracticeSchedule;
use App\Actions\Schedules\SaveScheduleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\SavePracticeScheduleRequest;
use App\Http\Requests\Staff\SaveScheduleExceptionRequest;
use App\Http\Requests\Staff\ScheduleIndexRequest;
use App\Http\Resources\PracticeScheduleResource;
use App\Http\Resources\ScheduleDoctorResource;
use App\Http\Resources\ScheduleExceptionResource;
use App\Models\DoctorBranch;
use App\Models\PracticeSchedule;
use App\Models\ScheduleException;
use App\Support\AssistantClashWarning;
use App\Support\BranchSessionQuotas;
use App\Support\LateToleranceLimit;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PracticeScheduleController extends Controller
{
    public function index(ScheduleIndexRequest $request, LateToleranceLimit $lateToleranceLimit): Response
    {
        Gate::authorize('viewAny', PracticeSchedule::class);
        $practices = DoctorBranch::query()->operableBy($request->user())->with(['doctor.lateToleranceLastChange.causer', 'doctor.branches' => fn ($branches) => $branches->where('branches.is_active', true)->wherePivot('is_active', true), 'branch'])->orderBy('doctor_id')->orderBy('branch_id')->get();
        $schedules = $this->withinScope(PracticeSchedule::query(), $request)
            ->tap(fn (Builder $query) => ListSearch::apply($query, $request->term(), ['doctor' => 'display_name', 'branch' => 'name']))
            ->orderBy('day_of_week')->orderBy('start_time')->orderBy('id')
            ->paginate($request->perPage(ScheduleIndexRequest::SCHEDULES_PER_PAGE_KEY), pageName: 'schedules_page')->withQueryString();
        $exceptions = $this->withinScope(ScheduleException::query(), $request)
            ->tap(fn (Builder $query) => ListSearch::apply($query, $request->term(), ['doctor' => 'display_name', 'branch' => 'name'], ['reason']))
            ->orderBy('date')->orderBy('id')
            ->paginate($request->perPage(ScheduleIndexRequest::EXCEPTIONS_PER_PAGE_KEY), pageName: 'exceptions_page')->withQueryString();

        $limits = $lateToleranceLimit->forDoctors($practices->map(fn (DoctorBranch $practice): int => $practice->doctor_id)->unique()->values()->all());

        return Inertia::render('staff/schedules/index', [
            'practiceSchedules' => PracticeScheduleResource::collection($schedules),
            'scheduleExceptions' => ScheduleExceptionResource::collection($exceptions),
            'filters' => ['q' => $request->term()],
            'doctors' => $practices->groupBy('doctor_id')
                ->map(fn (Collection $pairs, int $doctorId) => (new ScheduleDoctorResource($pairs, $limits[$doctorId]))->resolve($request))->values()->all(),
            'branchQuotas' => BranchSessionQuotas::forBranches($practices->map(fn (DoctorBranch $practice): int => $practice->branch_id)->all()),
        ]);
    }

    public function store(SavePracticeScheduleRequest $request, SavePracticeSchedule $savePracticeSchedule, AssistantClashWarning $assistantClashWarning): RedirectResponse
    {
        $schedule = $savePracticeSchedule->handle(null, $request->validated(), $request->user());

        return $this->saved('created', $assistantClashWarning->forSchedule($schedule, $request->user()));
    }

    public function update(SavePracticeScheduleRequest $request, PracticeSchedule $practiceSchedule, SavePracticeSchedule $savePracticeSchedule, AssistantClashWarning $assistantClashWarning): RedirectResponse
    {
        $schedule = $savePracticeSchedule->handle($practiceSchedule, $request->validated(), $request->user());

        return $this->saved('updated', $assistantClashWarning->forSchedule($schedule, $request->user()));
    }

    public function storeException(SaveScheduleExceptionRequest $request, SaveScheduleException $saveScheduleException): RedirectResponse
    {
        $saveScheduleException->handle(null, $request->validated(), $request->user());

        return $this->saved('exception_created');
    }

    public function updateException(SaveScheduleExceptionRequest $request, ScheduleException $scheduleException, SaveScheduleException $saveScheduleException): RedirectResponse
    {
        $saveScheduleException->handle($scheduleException, $request->validated(), $request->user());

        return $this->saved('exception_updated');
    }

    /**
     * @template TModel of PracticeSchedule|ScheduleException
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function withinScope(Builder $query, Request $request): Builder
    {
        if ($request->user()->hasRole('superadmin')) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        return $query->whereExists(DoctorBranch::query()->operableBy($request->user())->selectRaw('1')
            ->whereColumn('doctor_branches.doctor_id', $table.'.doctor_id')->whereColumn('doctor_branches.branch_id', $table.'.branch_id'));
    }

    private function saved(string $message, ?string $warning = null): RedirectResponse
    {
        Inertia::flash('toast', AssistantClashWarning::toast(trans('schedules.'.$message), $warning));

        return to_route('staff.schedules.index');
    }
}
