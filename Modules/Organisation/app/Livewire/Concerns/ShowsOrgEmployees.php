<?php

namespace Modules\Organisation\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;

trait ShowsOrgEmployees
{
    public bool $showEmployeesModal = false;

    public string $employeesModalTitle = '';

    /** @var list<array{id: int, employee_no: string, name: string}> */
    public array $employeesModalRows = [];

    public function closeEmployees(): void
    {
        $this->showEmployeesModal = false;
        $this->employeesModalTitle = '';
        $this->employeesModalRows = [];
    }

    /**
     * @param  Collection<int, Employment>|iterable<Employment>  $employments
     */
    protected function presentEmployees(string $title, iterable $employments): void
    {
        $rows = Collection::wrap($employments)
            ->sortBy('employee_no')
            ->values()
            ->map(fn (Employment $employment) => [
                'id' => $employment->id,
                'employee_no' => $employment->employee_no,
                'name' => $employment->person?->name_with_initials
                    ?: trim(($employment->person?->first_name ?? '').' '.($employment->person?->last_name ?? '')),
            ])
            ->all();

        $this->employeesModalTitle = $title;
        $this->employeesModalRows = $rows;
        $this->showEmployeesModal = true;
    }

    /** @return Builder<Employment> */
    protected function nonExitedEmploymentsQuery(): Builder
    {
        return Employment::query()
            ->with('person')
            ->where('status', '!=', EmploymentStatus::EXITED)
            ->orderBy('employee_no');
    }

    /** @param  Builder<Model>  $query */
    protected function constrainCurrentAssignment(Builder $query, string $column, int $id): Builder
    {
        return $query->whereHas(
            'assignments',
            fn (Builder $assignments) => $assignments->current()->where($column, $id)
        );
    }

    /** @return \Closure(Builder<Model>): void */
    protected function nonExitedEmploymentsCountConstraint(): \Closure
    {
        return function (Builder $query): void {
            $query->where('status', '!=', EmploymentStatus::EXITED);
        };
    }

    /** @return \Closure(Builder<Model>): void */
    protected function currentAssignmentEmployeesCountConstraint(): \Closure
    {
        return function (Builder $query): void {
            $query->current()->whereHas(
                'employment',
                fn (Builder $employment) => $employment->where('status', '!=', EmploymentStatus::EXITED)
            );
        };
    }
}
