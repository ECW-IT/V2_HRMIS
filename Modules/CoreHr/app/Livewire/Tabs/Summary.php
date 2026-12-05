<?php

namespace Modules\CoreHr\Livewire\Tabs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Readiness\ReadinessService;
use Modules\CoreHr\Support\AssignmentLookup;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Services\CompensationService;

class Summary extends Component
{
    public Employment $employment;

    public function mount(Employment $employment): void
    {
        $this->employment = $employment;
    }

    public function render(ReadinessService $readiness, TimeProfileService $profiles, CompensationService $compensation): View
    {
        $this->authorize('employee.view');

        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $employment = $this->employment->load(['person', 'employeeCategory', 'staffWorkCategory', 'company']);
        $assignment = AssignmentLookup::display($employment);
        $profile = $profiles->on($employment, $today);
        $profile?->loadMissing('shift');
        $enrolment = BiometricEnrolment::query()
            ->where('employment_id', $employment->id)
            ->whereDate('valid_from', '<=', $today)
            ->where(function ($query) use ($today) {
                $query->whereNull('valid_to')
                    ->orWhereDate('valid_to', '>=', $today);
            })
            ->orderByDesc('valid_from')
            ->first();

        $canViewCompensation = auth()->user()?->can('compensation.view') ?? false;
        $pay = $canViewCompensation ? $compensation->on($employment, $today) : null;
        $components = $canViewCompensation
            ? EmployeeComponent::query()
                ->with('payComponent')
                ->where('employment_id', $employment->id)
                ->whereDate('effective_from', '<=', $today)
                ->where(function ($query) use ($today) {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $today);
                })
                ->orderBy('id')
                ->get()
            : collect();

        return view('corehr::livewire.tabs.summary', [
            'employment' => $employment,
            'assignment' => $assignment,
            'departmentName' => $this->departmentName($assignment?->orgUnit),
            'sectionName' => $this->sectionName($assignment?->orgUnit),
            'profile' => $profile,
            'enrolment' => $enrolment,
            'canViewCompensation' => $canViewCompensation,
            'compensation' => $pay,
            'earnings' => $this->componentSummary($components, 'EARNING'),
            'deductions' => $this->componentSummary($components, 'DEDUCTION'),
            'meals' => $this->mealsSummary($employment),
            'issues' => $readiness->forEmployment($employment, $today),
            'others' => Employment::query()
                ->with('company')
                ->where('person_id', $employment->person_id)
                ->where('id', '!=', $employment->id)
                ->orderByDesc('hire_date')
                ->get(),
        ]);
    }

    private function departmentName(mixed $orgUnit): string
    {
        if ($orgUnit === null) {
            return '—';
        }

        if ($orgUnit->type === OrgUnitType::DEPARTMENT) {
            return (string) $orgUnit->name;
        }

        return (string) ($orgUnit->parent?->name ?? $orgUnit->name);
    }

    private function sectionName(mixed $orgUnit): string
    {
        if ($orgUnit === null) {
            return '—';
        }

        if ($orgUnit->type === OrgUnitType::DEPARTMENT) {
            return '—';
        }

        return (string) $orgUnit->name;
    }

    /** @param  Collection<int, EmployeeComponent>  $components */
    private function componentSummary(Collection $components, string $kind): string
    {
        $rows = $components
            ->filter(fn (EmployeeComponent $row) => $row->payComponent?->kind?->value === $kind)
            ->map(function (EmployeeComponent $row) {
                $code = $row->payComponent?->code ?? '—';
                $amount = number_format((float) $row->amount, 2, '.', ',');

                return $code.' '.$amount;
            })
            ->values()
            ->all();

        return $rows === [] ? '—' : implode('; ', $rows);
    }

    private function mealsSummary(Employment $employment): string
    {
        $meals = array_values(array_filter([
            $employment->food_breakfast ? 'Breakfast' : null,
            $employment->food_lunch ? 'Lunch' : null,
            $employment->food_dinner ? 'Dinner' : null,
        ]));

        return $meals === [] ? 'None' : implode(', ', $meals);
    }
}
