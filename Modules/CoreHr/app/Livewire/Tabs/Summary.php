<?php

namespace Modules\CoreHr\Livewire\Tabs;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Enums\AddressType;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Livewire\Concerns\RejectsResignedMutations;
use Modules\CoreHr\Livewire\Concerns\SubmitsEmploymentRequests;
use Modules\CoreHr\Models\EmployeeBankAccount;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\Person;
use Modules\CoreHr\Readiness\ReadinessService;
use Modules\CoreHr\Support\AssignmentLookup;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Models\EmployeeComponent;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;

class Summary extends Component
{
    use RejectsResignedMutations;
    use SubmitsEmploymentRequests;

    public Employment $employment;

    public bool $editable = true;

    public string|int|null $staffWorkCategoryId = null;

    public string $staffWorkMessage = '';

    public function mount(Employment $employment, bool $editable = true): void
    {
        $this->employment = $employment;
        $this->editable = $editable;
        $this->flashOnParent = true;
        $this->staffWorkCategoryId = $employment->staff_work_category_id;
    }

    public function saveStaffWorkCategory(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        $this->validate([
            'staffWorkCategoryId' => ['nullable', 'integer', 'exists:staff_work_categories,id'],
        ]);

        $categoryId = $this->staffWorkCategoryId === null || $this->staffWorkCategoryId === ''
            ? null
            : (int) $this->staffWorkCategoryId;

        if ($categoryId === $this->employment->staff_work_category_id) {
            $this->staffWorkMessage = 'Nothing was changed.';

            return;
        }

        if ($this->submitRequest('UPDATE_STAFF_CATEGORY', [
            'staff_work_category_id' => $categoryId,
        ])) {
            $this->staffWorkMessage = $this->message;
        }
    }

    public function render(ReadinessService $readiness, TimeProfileService $profiles, CompensationService $compensation): View
    {
        $this->authorize('employee.view');

        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $employment = $this->employment->load([
            'person.contacts',
            'person.addresses',
            'person.emergencyContacts',
            'person.dependents',
            'person.qualifications',
            'person.experience',
            'employeeCategory.breaks',
            'staffWorkCategory',
            'company',
        ]);
        $person = $employment->person;
        $assignment = AssignmentLookup::display($employment);
        $assignment?->loadMissing(['orgUnit.parent.parent', 'designation', 'location', 'manager.person']);
        $orgParts = $this->orgUnitParts($assignment?->orgUnit);
        $profile = $profiles->on($employment, $today);
        $profile?->loadMissing(['shift.breaks', 'breaks']);
        $resolvedTime = $profile === null ? null : $profiles->resolve($employment, $profile);
        $resolvedBreakAvailable = $profile === null
            ? null
            : ($profile->break_available ?? ($resolvedTime['breaks'] !== []));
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

        $canViewBank = auth()->user()?->can('employee.bank.view') ?? false;
        $bank = null;
        if ($canViewBank) {
            $bank = EmployeeBankAccount::query()
                ->with(['bank', 'branch'])
                ->where('employment_id', $employment->id)
                ->effectiveOn($today)
                ->first();
        }

        return view('corehr::livewire.tabs.summary', [
            'employment' => $employment,
            'person' => $person,
            'assignment' => $assignment,
            'departmentName' => $orgParts['department'],
            'sectionName' => $orgParts['section'],
            'subSectionName' => $orgParts['subsection'],
            'profile' => $profile,
            'resolvedOtMode' => $resolvedTime['ot_mode'] ?? null,
            'resolvedLateDeduction' => $resolvedTime['late_deduction'] ?? null,
            'resolvedEveningLate' => $resolvedTime['evening_late'] ?? null,
            'resolvedBreakAvailable' => $resolvedBreakAvailable,
            'enrolment' => $enrolment,
            'mobile' => $this->primaryContact($person, ContactType::MOBILE),
            'homeNo' => $this->primaryContact($person, ContactType::HOME),
            'email' => $this->primaryContact($person, ContactType::EMAIL),
            'permanentAddress' => $this->addressOfType($person, AddressType::PERMANENT),
            'temporaryAddress' => $this->addressOfType($person, AddressType::CURRENT),
            'emergencyContacts' => $this->emergencySummary($person),
            'emergencyContactRows' => $person->emergencyContacts->map(fn ($row) => [
                'name' => $row->name ?: '—',
                'relationship' => $row->relationship ?: '—',
                'address' => $row->address ?: '—',
                'phone' => $row->phone ?: '—',
            ])->values()->all(),
            'dependentRows' => $person->dependents->map(fn ($row) => [
                'name' => $row->name ?: '—',
                'relationship' => $row->relationship ?: '—',
                'date_of_birth' => $row->date_of_birth?->format('Y-m-d') ?? '—',
            ])->values()->all(),
            'qualificationRows' => $person->qualifications->map(fn ($row) => [
                'type' => $row->type ?: '—',
                'institute' => $row->institute ?: '—',
                'title' => $row->title ?: '—',
                'year' => $row->year !== null ? (string) $row->year : '—',
            ])->values()->all(),
            'experienceRows' => $person->experience->map(fn ($row) => [
                'employer' => $row->employer ?: '—',
                'job_title' => $row->job_title ?: '—',
                'from_date' => $row->from_date?->format('Y-m-d') ?? '—',
                'to_date' => $row->to_date?->format('Y-m-d') ?? 'Present',
            ])->values()->all(),
            'canViewCompensation' => $canViewCompensation,
            'compensation' => $pay,
            'earningFields' => $this->componentFields($components, 'EARNING'),
            'deductionFields' => $this->componentFields($components, 'DEDUCTION'),
            'canViewBank' => $canViewBank,
            'bank' => $bank,
            'staffWorkCategories' => StaffWorkCategory::query()
                ->where(function ($query) use ($employment) {
                    $query->where('is_active', true);
                    if ($employment->staff_work_category_id !== null) {
                        $query->orWhere('id', $employment->staff_work_category_id);
                    }
                })
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'issues' => $readiness->forEmployment($employment, $today),
            'others' => Employment::query()
                ->with('company')
                ->where('person_id', $employment->person_id)
                ->where('id', '!=', $employment->id)
                ->orderByDesc('hire_date')
                ->get(),
        ]);
    }

    /** @return array{department: string, section: string, subsection: string} */
    private function orgUnitParts(?OrgUnit $orgUnit): array
    {
        if ($orgUnit === null) {
            return ['department' => '—', 'section' => '—', 'subsection' => '—'];
        }

        return match ($orgUnit->type) {
            OrgUnitType::DEPARTMENT => [
                'department' => (string) $orgUnit->name,
                'section' => '—',
                'subsection' => '—',
            ],
            OrgUnitType::SECTION => [
                'department' => (string) ($orgUnit->parent?->name ?? '—'),
                'section' => (string) $orgUnit->name,
                'subsection' => '—',
            ],
            OrgUnitType::SUBSECTION => [
                'department' => (string) ($orgUnit->parent?->parent?->name ?? $orgUnit->parent?->name ?? '—'),
                'section' => (string) ($orgUnit->parent?->name ?? '—'),
                'subsection' => (string) $orgUnit->name,
            ],
        };
    }

    private function primaryContact(Person $person, ContactType $type): string
    {
        $contact = $person->contacts
            ->where('type', $type)
            ->sortByDesc('is_primary')
            ->first();

        return $contact?->value !== null && $contact->value !== '' ? (string) $contact->value : '—';
    }

    private function addressOfType(Person $person, AddressType $type): string
    {
        $address = $person->addresses->first(
            fn ($row) => $row->type === $type || $row->type?->value === $type->value
        );

        if ($address === null) {
            return '—';
        }

        $parts = array_values(array_filter([
            trim((string) $address->line1),
            trim((string) ($address->line2 ?? '')),
            trim((string) $address->city),
            trim((string) ($address->district ?? '')),
            trim((string) ($address->postal_code ?? '')),
        ]));

        return $parts === [] ? '—' : implode(', ', $parts);
    }

    private function emergencySummary(Person $person): string
    {
        $rows = $person->emergencyContacts->map(function ($row) {
            return trim(implode(' · ', array_filter([
                $row->name,
                $row->relationship,
                $row->phone,
            ])));
        })->filter()->values()->all();

        return $rows === [] ? '—' : implode('; ', $rows);
    }

    /**
     * One labelled amount per pay component of the given kind.
     * Performance allowance is always shown; other components only when above zero.
     *
     * @param  Collection<int, EmployeeComponent>  $components
     * @return array<string, string>
     */
    private function componentFields(Collection $components, string $kind): array
    {
        $fields = [];

        if ($kind === 'EARNING') {
            $performance = $components->first(fn ($row) => $row->payComponent?->code === 'PERF');
            $label = trim((string) ($performance?->payComponent->name
                ?: PayComponent::query()->where('code', 'PERF')->value('name'))) ?: 'Performance allowance';
            $fields[$label] = $performance !== null
                ? number_format((float) $performance->amount, 2, '.', ',')
                : '—';
        }

        foreach ($components as $row) {
            if ($row->payComponent?->kind?->value !== $kind) {
                continue;
            }

            if ($row->payComponent->code === 'PERF' || bccomp((string) $row->amount, '0', 2) <= 0) {
                continue;
            }

            $label = trim((string) ($row->payComponent->name ?: $row->payComponent->code ?: 'Component'));
            if ($label === '') {
                $label = 'Component';
            }

            if (array_key_exists($label, $fields)) {
                $label .= ' ('.($row->payComponent->code ?: (string) $row->id).')';
            }

            $fields[$label] = number_format((float) $row->amount, 2, '.', ',');
        }

        return $fields;
    }
}
