<?php

namespace Modules\CoreHr\Livewire\Tabs;

use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Models\BiometricEnrolment;
use Modules\Attendance\Models\DeviceGroup;
use Modules\Attendance\Models\EmploymentTimeProfile;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Livewire\Concerns\LoadsAssignmentOptions;
use Modules\CoreHr\Livewire\Concerns\RejectsResignedMutations;
use Modules\CoreHr\Livewire\Concerns\SubmitsEmploymentRequests;
use Modules\CoreHr\Livewire\HireWizard;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\AssignmentLookup;
use Modules\CoreHr\Support\EditChangePreview;
use Modules\CoreHr\Support\OrgUnitOptions;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Models\PayGroup;
use Modules\Payroll\Services\PayRateService;

class EditEmploymentStep extends Component
{
    use LoadsAssignmentOptions;
    use RejectsResignedMutations;
    use SubmitsEmploymentRequests;

    public Employment $employment;

    public string $type = '';

    public string $appointmentDate = '';

    public string $appointmentMessage = '';

    public string $employmentSectionMessage = '';

    public string $employmentSectionError = '';

    public bool $epfLiable = true;

    public string $epfNo = '';

    /** True when employment already has an EPF number — field stays read-only. */
    public bool $epfNoLocked = false;

    public string $confirmationDueDate = '';

    public bool $hostelAvailable = false;

    public bool $foodBreakfast = false;

    public bool $foodLunch = false;

    public bool $foodDinner = false;

    public string $breakfastAmount = '';

    public string $lunchAmount = '';

    public string $dinnerAmount = '';

    /** Read-only total of ticked breakfast, lunch and dinner pay rates. */
    public string $mealsAmount = '';

    public string $employmentDetailsMessage = '';

    public string $employmentDetailsError = '';

    public string $deviceGroup = '';

    public string|int|null $deviceUserId = null;

    public string $enrolFrom = '';

    public string $enrolMessage = '';

    public string $enrolError = '';

    public string|int|null $employeeCategoryId = null;

    public string $classificationMessage = '';

    public string $effectiveFrom = '';

    public string|int|null $orgUnitId = null;

    public string|int|null $departmentId = null;

    public string|int|null $sectionId = null;

    public string|int|null $subsectionId = null;

    public string|int|null $designationId = null;

    public string|int|null $locationId = null;

    public string $reason = '';

    public string $assignmentMessage = '';

    public string $assignmentError = '';

    public string|int|null $staffWorkCategoryId = null;

    public string $staffWorkMessage = '';

    public bool $hrmisActive = true;

    public bool $attendanceActive = true;

    public string $attendanceInactiveFrom = '';

    public bool $payrollActive = true;

    public string $payGroupId = '';

    public string $moduleFlagsMessage = '';

    public string $moduleFlagsError = '';

    public string|int|null $shiftId = null;

    public string $shiftEffectiveFrom = '';

    public string $shiftMessage = '';

    public string $shiftError = '';

    public string $otMode = 'DEFAULT';

    public string $otEffectiveFrom = '';

    public string $otModeMessage = '';

    public string $otModeError = '';

    public string $lateDeduction = 'DEFAULT';

    public string $eveningLate = 'DEFAULT';

    public string $lateEffectiveFrom = '';

    public string $lateDeductionMessage = '';

    public string $lateDeductionError = '';

    public string $breakAvailable = 'DEFAULT';

    public string $breakEffectiveFrom = '';

    public string $breakAvailableMessage = '';

    public string $breakAvailableError = '';

    public string $timeProfileMessage = '';

    public string $timeProfileError = '';

    /** When true (list edit modal), hide per-section Save — top Save for approval handles it. */
    public bool $unifiedApprovalSave = false;

    /** When true, render the Profile sheet layout used by the list edit modal. */
    public bool $profileSheet = false;

    public function mount(
        Employment $employment,
        TimeProfileService $profiles,
        bool $unifiedApprovalSave = false,
        bool $profileSheet = false,
    ): void {
        $this->authorize('employee.update');
        $this->flashOnParent = false;
        $this->unifiedApprovalSave = $unifiedApprovalSave;
        $this->profileSheet = $profileSheet;
        $this->employment = $employment;
        $this->type = $employment->type->value;
        $this->appointmentDate = ($employment->appointment_date ?? $employment->hire_date)->toDateString();
        $this->epfNo = (string) ($employment->epf_no ?? '');
        $this->epfLiable = (bool) $employment->epf_liable;
        $this->epfNoLocked = $this->type !== EmploymentType::INTERN->value && trim($this->epfNo) !== '';
        if ($this->epfNoLocked) {
            $this->epfLiable = true;
        }
        $this->confirmationDueDate = $employment->confirmation_due_date?->toDateString() ?? '';
        $this->hostelAvailable = (bool) $employment->hostel_available;
        $this->foodBreakfast = (bool) $employment->food_breakfast;
        $this->foodLunch = (bool) $employment->food_lunch;
        $this->foodDinner = (bool) $employment->food_dinner;
        $this->refreshMealPayRateAmounts();
        $this->employeeCategoryId = $employment->employee_category_id;
        $this->staffWorkCategoryId = $employment->staff_work_category_id;
        $this->hrmisActive = (bool) $employment->hrmis_active;
        $this->attendanceActive = (bool) $employment->attendance_active;
        $this->attendanceInactiveFrom = $employment->attendance_inactive_from?->toDateString()
            ?? CarbonImmutable::now(config('app.timezone'))->toDateString();
        $this->payrollActive = (bool) $employment->payroll_active;
        $this->payGroupId = $employment->pay_group_id !== null ? (string) $employment->pay_group_id : '';

        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $hire = $employment->hire_date->toDateString();
        $this->effectiveFrom = max($today, $hire);
        $this->shiftEffectiveFrom = $this->effectiveFrom;
        $this->otEffectiveFrom = $this->effectiveFrom;
        $this->lateEffectiveFrom = $this->effectiveFrom;
        $this->breakEffectiveFrom = $this->effectiveFrom;
        $this->enrolFrom = $this->effectiveFrom;
        $this->deviceGroup = HireWizard::DEFAULT_DEVICE_GROUP;

        $enrolment = BiometricEnrolment::query()
            ->where('employment_id', $employment->id)
            ->whereNull('valid_to')
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();
        if ($enrolment !== null) {
            $this->deviceGroup = $enrolment->device_group;
            $this->deviceUserId = $enrolment->device_user_id;
            $this->enrolFrom = $enrolment->valid_from->toDateString();
        }

        $profile = $profiles->on($employment, $today);
        $this->shiftId = $profile?->shift_id;
        $this->otMode = $this->displayedOt($profile);
        $this->lateDeduction = $this->displayedLate($profile);
        $this->eveningLate = $this->displayedEarly($profile);
        $this->breakAvailable = $this->displayedBreak($profile);

        $this->loadAssignmentFields();
    }

    public function updatedFoodBreakfast(): void
    {
        $this->refreshMealPayRateAmounts();
    }

    public function updatedFoodLunch(): void
    {
        $this->refreshMealPayRateAmounts();
    }

    public function updatedFoodDinner(): void
    {
        $this->refreshMealPayRateAmounts();
    }

    public function updatedType(): void
    {
        if ($this->type === EmploymentType::INTERN->value) {
            $this->epfLiable = false;
            $this->epfNo = '';
            $this->epfNoLocked = false;
        }
    }

    public function updatedEpfLiable(bool $value): void
    {
        if ($this->epfNoLocked) {
            $this->epfLiable = true;
            $this->epfNo = (string) ($this->employment->epf_no ?? '');

            return;
        }

        if (! $value || $this->type === EmploymentType::INTERN->value) {
            $this->epfLiable = false;
            $this->epfNo = '';
        }
    }

    public function updatedEpfNo(string $value): void
    {
        if ($this->epfNoLocked) {
            $this->epfNo = (string) ($this->employment->epf_no ?? '');

            return;
        }

        if ($this->type === EmploymentType::INTERN->value) {
            $this->epfNo = '';
            $this->epfLiable = false;

            return;
        }

        if (trim($value) !== '') {
            $this->epfLiable = true;
        }
    }

    public function toggleEpfLiable(): void
    {
        if ($this->epfNoLocked || $this->type === EmploymentType::INTERN->value) {
            if ($this->epfNoLocked) {
                $this->epfLiable = true;
                $this->epfNo = (string) ($this->employment->epf_no ?? '');
            } else {
                $this->epfLiable = false;
                $this->epfNo = '';
            }

            return;
        }

        $this->epfLiable = ! $this->epfLiable;
        $this->updatedEpfLiable($this->epfLiable);
    }

    public function updatedShiftEffectiveFrom(string $value): void
    {
        $this->otEffectiveFrom = $value;
        $this->lateEffectiveFrom = $value;
        $this->breakEffectiveFrom = $value;
    }

    public function updatedEffectiveFrom(string $value): void
    {
        if ($value === '') {
            return;
        }

        $this->loadAssignmentFields($value);
    }

    private function loadAssignmentFields(?string $on = null): void
    {
        $date = $on ?? $this->effectiveFrom;
        $assignment = $date !== ''
            ? $this->employment->assignmentOn($date)
            : null;
        $assignment ??= AssignmentLookup::display($this->employment);

        $this->orgUnitId = $assignment?->org_unit_id;
        $this->designationId = $assignment?->designation_id;
        $this->locationId = $assignment?->location_id;
        $this->hydrateOrgTreeFromOrgUnit();
    }

    public function updatedDepartmentId(): void
    {
        $this->sectionId = null;
        $this->subsectionId = null;
        $this->syncOrgUnitFromSectionTree();
    }

    public function updatedSectionId(): void
    {
        $this->subsectionId = null;
        $this->syncOrgUnitFromSectionTree();
    }

    public function updatedSubsectionId(): void
    {
        $this->syncOrgUnitFromSectionTree();
    }

    private function hydrateOrgTreeFromOrgUnit(): void
    {
        $orgUnitId = $this->orgUnitId === null || $this->orgUnitId === '' ? null : (int) $this->orgUnitId;
        if ($orgUnitId === null) {
            $this->departmentId = null;
            $this->sectionId = null;
            $this->subsectionId = null;

            return;
        }

        $unit = OrgUnit::query()->with('parent.parent')->find($orgUnitId);
        if ($unit === null) {
            $this->departmentId = null;
            $this->sectionId = null;
            $this->subsectionId = null;

            return;
        }

        if ($unit->type === OrgUnitType::DEPARTMENT) {
            $this->departmentId = $unit->id;
            $this->sectionId = null;
            $this->subsectionId = null;

            return;
        }

        if ($unit->type === OrgUnitType::SECTION) {
            $this->departmentId = $unit->parent_id;
            $this->sectionId = $unit->id;
            $this->subsectionId = null;

            return;
        }

        if ($unit->type === OrgUnitType::SUBSECTION) {
            $this->departmentId = $unit->parent?->parent_id;
            $this->sectionId = $unit->parent_id;
            $this->subsectionId = $unit->id;

            return;
        }

        $this->departmentId = null;
        $this->sectionId = null;
        $this->subsectionId = null;
    }

    private function syncOrgUnitFromSectionTree(): void
    {
        $companyId = (int) $this->employment->company_id;
        $departmentId = $this->departmentId === null || $this->departmentId === '' ? null : (int) $this->departmentId;
        $sectionId = $this->sectionId === null || $this->sectionId === '' ? null : (int) $this->sectionId;
        $subsectionId = $this->subsectionId === null || $this->subsectionId === '' ? null : (int) $this->subsectionId;

        if ($departmentId === null) {
            $this->orgUnitId = null;

            return;
        }

        $sections = OrgUnitOptions::sections($departmentId, $companyId);
        if ($sections === []) {
            $this->sectionId = null;
            $this->subsectionId = null;
            $this->orgUnitId = $departmentId;

            return;
        }

        if ($sectionId === null) {
            $this->orgUnitId = null;

            return;
        }

        $subsections = OrgUnitOptions::subsections($sectionId, $companyId);
        if ($subsections === []) {
            $this->subsectionId = null;
            $this->orgUnitId = $sectionId;

            return;
        }

        $this->orgUnitId = $subsectionId;
    }

    public function saveAppointmentDate(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->appointmentMessage = '';

        $this->validate([
            'appointmentDate' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($this->submitRequest('UPDATE_APPOINTMENT', [
            'appointment_date' => $this->appointmentDate,
        ])) {
            $this->appointmentMessage = $this->message;
        }
    }

    public function saveEmploymentDetails(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->employmentDetailsMessage = '';

        $isIntern = $this->type === EmploymentType::INTERN->value;

        if ($this->epfNoLocked) {
            $this->epfLiable = true;
            $this->epfNo = (string) ($this->employment->epf_no ?? '');
        }

        $this->validate([
            'epfLiable' => ['boolean'],
            'epfNo' => [$isIntern || ! $this->epfLiable ? 'nullable' : 'required', 'string', 'max:20'],
            'confirmationDueDate' => ['nullable', 'date_format:Y-m-d'],
            'hostelAvailable' => ['boolean'],
            'foodBreakfast' => ['boolean'],
            'foodLunch' => ['boolean'],
            'foodDinner' => ['boolean'],
            'payGroupId' => ['nullable'],
        ], [
            'epfNo.required' => 'Enter the EPF number when EPF liable is selected.',
        ]);

        $details = [
            'epf_liable' => $isIntern ? false : ($this->epfNoLocked ? true : $this->epfLiable),
            'epf_no' => $isIntern || (! $this->epfLiable && ! $this->epfNoLocked)
                ? null
                : ($this->epfNoLocked
                    ? trim((string) ($this->employment->epf_no ?? ''))
                    : trim($this->epfNo)),
            'confirmation_due_date' => $this->confirmationDueDate !== '' ? $this->confirmationDueDate : null,
            'pay_group_id' => $this->payGroupId !== '' ? (int) $this->payGroupId : null,
        ];
        if (! $this->profileSheet) {
            $details['hostel_available'] = $this->hostelAvailable;
            $details['food_breakfast'] = $this->foodBreakfast;
            $details['food_lunch'] = $this->foodLunch;
            $details['food_dinner'] = $this->foodDinner;
        }
        $current = [
            'epf_liable' => (bool) $this->employment->epf_liable,
            'epf_no' => $this->employment->epf_no !== null && $this->employment->epf_no !== ''
                ? trim((string) $this->employment->epf_no)
                : null,
            'confirmation_due_date' => $this->employment->confirmation_due_date?->toDateString(),
            'pay_group_id' => $this->employment->pay_group_id !== null ? (int) $this->employment->pay_group_id : null,
        ];
        if (! $this->profileSheet) {
            $current['hostel_available'] = (bool) $this->employment->hostel_available;
            $current['food_breakfast'] = (bool) $this->employment->food_breakfast;
            $current['food_lunch'] = (bool) $this->employment->food_lunch;
            $current['food_dinner'] = (bool) $this->employment->food_dinner;
        }
        $changed = [];
        foreach ($details as $field => $value) {
            $next = is_string($value) ? trim($value) : $value;
            if ($next === '') {
                $next = null;
            }
            if ($current[$field] !== $next) {
                $changed[$field] = $next;
            }
        }

        if ($changed === []) {
            $this->employmentDetailsMessage = 'Nothing was changed.';

            return;
        }

        if ($this->submitRequest('UPDATE_EMPLOYMENT_DETAILS', [
            'details' => $changed,
        ])) {
            $this->employmentDetailsMessage = $this->message;
        }
    }

    public function saveEnrolment(): void
    {
        $this->authorize('attendance.device.manage');
        $this->ensureNotResigned();
        $this->enrolMessage = '';

        $this->validate([
            'deviceGroup' => ['required', 'string', 'max:20'],
            'deviceUserId' => ['required', 'integer', 'min:1'],
            'enrolFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
        ], [
            'enrolFrom.after_or_equal' => 'The date cannot be before the hire date.',
        ]);

        if ($this->submitRequest('ENROL_BIOMETRIC', [
            'device_group' => trim($this->deviceGroup),
            'device_user_id' => (int) $this->deviceUserId,
            'from' => $this->enrolFrom,
        ])) {
            $this->enrolMessage = $this->message;
        }
    }

    public function saveClassification(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->classificationMessage = '';

        $this->validate([
            'type' => ['required', 'string', 'in:'.implode(',', array_column(EmploymentType::cases(), 'value'))],
            'employeeCategoryId' => ['nullable', 'integer', 'exists:employee_categories,id'],
        ]);

        $categoryId = $this->employeeCategoryId === null || $this->employeeCategoryId === ''
            ? null
            : (int) $this->employeeCategoryId;

        if ($this->type === $this->employment->type->value && $categoryId === $this->employment->employee_category_id) {
            $this->classificationMessage = 'Nothing was changed.';

            return;
        }

        $classification = ['type' => $this->type];
        if ($categoryId !== $this->employment->employee_category_id) {
            $classification['employee_category_id'] = $categoryId;
        }

        if ($this->submitRequest('UPDATE_CLASSIFICATION', [
            'classification' => $classification,
        ])) {
            $this->classificationMessage = $this->message;
        }
    }

    public function saveAssignment(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->assignmentMessage = '';
        $this->assignmentError = '';

        $isIntern = $this->type === EmploymentType::INTERN->value;
        if ($this->profileSheet) {
            $this->syncOrgUnitFromSectionTree();
        }

        $rules = [
            'effectiveFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
            'orgUnitId' => ['required', 'integer'],
            'designationId' => $isIntern
                ? ['nullable', 'integer']
                : ['required', 'integer'],
            'locationId' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:255'],
        ];
        $messages = [
            'effectiveFrom.after_or_equal' => 'The date cannot be before the hire date.',
            'orgUnitId.required' => 'Select the section or subsection.',
        ];
        if ($this->profileSheet) {
            $rules['departmentId'] = ['required', 'integer'];
            $messages['departmentId.required'] = 'Select the department.';
        }

        $this->validate($rules, $messages);

        $current = $this->employment->assignmentOn($this->effectiveFrom);
        $designationId = $this->designationId === null || $this->designationId === ''
            ? null
            : (int) $this->designationId;
        $new = [
            'org_unit_id' => (int) $this->orgUnitId,
            'designation_id' => $designationId,
            'location_id' => (int) $this->locationId,
            'manager_employment_id' => $current?->manager_employment_id !== null
                ? (int) $current->manager_employment_id
                : null,
        ];

        $changes = [];
        foreach ($new as $field => $value) {
            $old = $current?->{$field};
            $oldNorm = $old === null || $old === '' ? null : (int) $old;
            $newNorm = $value === null || $value === '' ? null : (int) $value;
            if ($oldNorm !== $newNorm) {
                $changes[$field] = $value;
            }
        }

        if ($changes === []) {
            $this->message = '';
            $this->errorMessage = 'Nothing was changed.';
            $this->assignmentError = 'Nothing was changed.';

            return;
        }

        if ($this->submitRequest('CHANGE_ASSIGNMENT', [
            'from' => $this->effectiveFrom,
            'changes' => $changes,
            'reason' => $this->reason,
        ])) {
            $this->assignmentMessage = $this->message;
        } elseif ($this->errorMessage !== '') {
            $this->assignmentError = $this->errorMessage;
        }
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

        $payload = [
            'staff_work_category_id' => $categoryId,
        ];
        $reason = trim($this->reason);
        if ($reason !== '') {
            $payload['reason'] = $reason;
        }

        if ($this->submitRequest('UPDATE_STAFF_CATEGORY', $payload)) {
            $this->staffWorkMessage = $this->message;
        }
    }

    public function updatedHrmisActive(bool $value): void
    {
        if ($value || $this->employment->isResigned()) {
            $this->hrmisActive = (bool) $this->employment->hrmis_active;

            return;
        }

        if ($this->employment->status === EmploymentStatus::EXITED || ! (bool) $this->employment->hrmis_active) {
            $this->hrmisActive = (bool) $this->employment->hrmis_active;

            return;
        }

        $this->authorize('employee.exit');
        $this->hrmisActive = true;
        $this->moduleFlagsMessage = 'Complete the exit form to deactivate HRMIS.';
        $this->dispatch('open-exit-action');
    }

    public function updatedEmployeeCategoryId(): void
    {
        $profile = app(TimeProfileService::class)->on(
            $this->employment,
            CarbonImmutable::now(config('app.timezone'))->toDateString(),
        );

        if ($profile === null || $profile->ot_mode === null) {
            $this->otMode = $this->categoryOtValue();
        }
        if ($profile === null || $profile->late_deduction === null) {
            $this->lateDeduction = $this->categoryLateValue();
        }
        if ($profile === null || $profile->evening_late === null) {
            $this->eveningLate = $this->categoryEarlyValue();
        }
        if ($profile === null || $profile->break_available === null) {
            $this->breakAvailable = $this->categoryBreakValue();
        }
    }

    public function updatedAttendanceActive(bool $value): void
    {
        if (! $value && $this->attendanceInactiveFrom === '') {
            $this->attendanceInactiveFrom = CarbonImmutable::now(config('app.timezone'))->toDateString();
        }
    }

    public function saveModuleFlags(): void
    {
        $this->authorize('employee.update');

        $turningAttendanceOff = (bool) $this->employment->attendance_active && ! $this->attendanceActive;

        $rules = [
            'hrmisActive' => ['boolean'],
            'attendanceActive' => ['boolean'],
            'payrollActive' => ['boolean'],
        ];
        if ($turningAttendanceOff) {
            $rules['attendanceInactiveFrom'] = [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$this->employment->hire_date->toDateString(),
            ];
        }

        $this->validate($rules, [
            'attendanceInactiveFrom.required' => 'Select the effective date when turning attendance off.',
            'attendanceInactiveFrom.after_or_equal' => 'The effective date cannot be before the hire date.',
        ]);

        if ($this->employment->isResigned()) {
            $this->hrmisActive = (bool) $this->employment->hrmis_active;
            $this->attendanceActive = (bool) $this->employment->attendance_active;
            $this->submitModuleFlags(['payroll_active' => $this->payrollActive]);

            return;
        }

        $turningHrmisOff = $this->employment->status !== EmploymentStatus::EXITED
            && (bool) $this->employment->hrmis_active
            && ! $this->hrmisActive;

        if ($turningHrmisOff) {
            $this->authorize('employee.exit');
            $this->hrmisActive = true;
            $this->submitModuleFlags([
                'attendance_active' => $this->attendanceActive,
                'payroll_active' => $this->payrollActive,
            ], $turningAttendanceOff ? $this->attendanceInactiveFrom : null);
            $this->moduleFlagsMessage = 'Complete the exit form to deactivate HRMIS.';
            $this->dispatch('open-exit-action');

            return;
        }

        $this->submitModuleFlags([
            'hrmis_active' => $this->hrmisActive,
            'attendance_active' => $this->attendanceActive,
            'payroll_active' => $this->payrollActive,
        ], $turningAttendanceOff ? $this->attendanceInactiveFrom : null);
    }

    /** @param  array<string, bool>  $flags */
    private function submitModuleFlags(array $flags, ?string $on = null): void
    {
        $changed = [];
        foreach ($flags as $field => $value) {
            if ((bool) $this->employment->{$field} !== (bool) $value) {
                $changed[$field] = (bool) $value;
            }
        }

        if ($changed === []) {
            $this->moduleFlagsMessage = 'Nothing was changed.';

            return;
        }

        $payload = ['flags' => $changed];
        if ($on !== null && $on !== '') {
            $payload['on'] = $on;
        }

        if ($this->submitRequest('UPDATE_MODULE_FLAGS', $payload)) {
            $this->moduleFlagsMessage = $this->message;
        }
    }

    public function saveShift(TimeProfileService $profiles): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->shiftMessage = '';
        $this->shiftError = '';

        $this->validate([
            'shiftEffectiveFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
            'shiftId' => ['required', 'integer', 'exists:shifts,id'],
        ], [
            'shiftEffectiveFrom.after_or_equal' => 'The date cannot be before the hire date.',
        ]);

        $current = $profiles->on($this->employment, $this->shiftEffectiveFrom);

        if ($current !== null && (int) $current->shift_id === (int) $this->shiftId) {
            $this->shiftError = 'Nothing was changed.';

            return;
        }

        if ($this->submitRequest('SET_TIME_PROFILE', [
            'profile' => [
                'effective_from' => $this->shiftEffectiveFrom,
                'shift_id' => (int) $this->shiftId,
                'times' => null,
            ],
        ])) {
            $this->shiftMessage = $this->message;
            if ($this->errorMessage !== '') {
                $this->shiftError = $this->errorMessage;
                $this->shiftMessage = '';
            }
        } elseif ($this->errorMessage !== '') {
            $this->shiftError = $this->errorMessage;
        }
    }

    public function saveOtMode(TimeProfileService $profiles): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->otModeMessage = '';
        $this->otModeError = '';

        $this->validate([
            'otEffectiveFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
            'otMode' => ['required', 'string', 'in:'.implode(',', array_column(OtMode::cases(), 'value'))],
        ], [
            'otEffectiveFrom.after_or_equal' => 'The date cannot be before the hire date.',
        ]);

        $current = $profiles->on($this->employment, $this->otEffectiveFrom);

        if ($current === null) {
            $this->otModeError = 'No time profile is in force. Set a shift on the time profile before changing OT mode.';

            return;
        }

        $currentMode = $this->displayedOt($current);

        if ($currentMode === $this->otMode) {
            $this->otModeError = 'Nothing was changed.';

            return;
        }

        if ($this->submitRequest('SET_TIME_PROFILE', [
            'profile' => [
                'effective_from' => $this->otEffectiveFrom,
                'shift_id' => $current->shift_id,
                'ot_mode' => $this->otMode,
            ],
        ])) {
            $this->otModeMessage = $this->message;
            if ($this->errorMessage !== '') {
                $this->otModeError = $this->errorMessage;
                $this->otModeMessage = '';
            }
        } elseif ($this->errorMessage !== '') {
            $this->otModeError = $this->errorMessage;
        }
    }

    public function saveLateDeduction(TimeProfileService $profiles): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->lateDeductionMessage = '';
        $this->lateDeductionError = '';

        $this->validate([
            'lateEffectiveFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
            'lateDeduction' => ['required', 'string', 'in:YES,NO'],
            'eveningLate' => ['required', 'string', 'in:YES,NO'],
        ], [
            'lateEffectiveFrom.after_or_equal' => 'The date cannot be before the hire date.',
        ]);

        $current = $profiles->on($this->employment, $this->lateEffectiveFrom);

        if ($current === null) {
            $this->lateDeductionError = 'No time profile is in force. Set a shift on the time profile before changing late settings.';

            return;
        }

        $morningChanged = $this->displayedLate($current) !== $this->lateDeduction;
        $eveningChanged = $this->displayedEarly($current) !== $this->eveningLate;

        if (! $morningChanged && ! $eveningChanged) {
            $this->lateDeductionError = 'Nothing was changed.';

            return;
        }

        $profile = [
            'effective_from' => $this->lateEffectiveFrom,
            'shift_id' => $current->shift_id,
        ];
        if ($morningChanged) {
            $profile['late_deduction'] = $this->lateDeduction;
        }
        if ($eveningChanged) {
            $profile['evening_late'] = $this->eveningLate;
        }

        if ($this->submitRequest('SET_TIME_PROFILE', [
            'profile' => $profile,
        ])) {
            $this->lateDeductionMessage = $this->message;
            if ($this->errorMessage !== '') {
                $this->lateDeductionError = $this->errorMessage;
                $this->lateDeductionMessage = '';
            }
        } elseif ($this->errorMessage !== '') {
            $this->lateDeductionError = $this->errorMessage;
        }
    }

    public function saveBreakAvailable(TimeProfileService $profiles): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->breakAvailableMessage = '';
        $this->breakAvailableError = '';

        $this->validate([
            'breakEffectiveFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
            'breakAvailable' => ['required', 'string', 'in:YES,NO'],
        ], [
            'breakEffectiveFrom.after_or_equal' => 'The date cannot be before the hire date.',
        ]);

        $current = $profiles->on($this->employment, $this->breakEffectiveFrom);

        if ($current === null) {
            $this->breakAvailableError = 'No time profile is in force. Set a shift on the time profile before changing break available.';

            return;
        }

        if ($this->displayedBreak($current) === $this->breakAvailable) {
            $this->breakAvailableError = 'Nothing was changed.';

            return;
        }

        if ($this->submitRequest('SET_TIME_PROFILE', [
            'profile' => [
                'effective_from' => $this->breakEffectiveFrom,
                'shift_id' => $current->shift_id,
                'break_available' => $this->breakAvailable,
            ],
        ])) {
            $this->breakAvailableMessage = $this->message;
            if ($this->errorMessage !== '') {
                $this->breakAvailableError = $this->errorMessage;
                $this->breakAvailableMessage = '';
            }
        } elseif ($this->errorMessage !== '') {
            $this->breakAvailableError = $this->errorMessage;
        }
    }

    public function saveEmploymentSection(): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->employmentSectionMessage = '';
        $this->employmentSectionError = '';
        $this->appointmentMessage = '';
        $this->classificationMessage = '';

        $sent = 0;
        $currentAppointment = ($this->employment->appointment_date ?? $this->employment->hire_date)->toDateString();
        if ($this->appointmentDate !== $currentAppointment) {
            $this->saveAppointmentDate();
            if ($this->errorMessage !== '') {
                $this->employmentSectionError = $this->errorMessage;
                $this->notifySectionFailure($this->errorMessage);

                return;
            }
            $sent++;
        }

        $categoryId = $this->employeeCategoryId === null || $this->employeeCategoryId === ''
            ? null
            : (int) $this->employeeCategoryId;
        if ($this->type !== $this->employment->type->value || $categoryId !== $this->employment->employee_category_id) {
            $this->saveClassification();
            if ($this->errorMessage !== '') {
                $this->employmentSectionError = $this->errorMessage;
                $this->notifySectionFailure($this->errorMessage);

                return;
            }
            if ($this->classificationMessage === 'Nothing was changed.') {
                // no-op
            } else {
                $sent++;
            }
        }

        if ($sent === 0) {
            $this->employmentSectionError = 'Nothing was changed.';

            return;
        }

        $this->employmentSectionMessage = $sent === 1
            ? 'Sent for approval.'
            : "Sent for approval ({$sent} changes).";
        $this->notifySectionSuccess($this->employmentSectionMessage);
    }

    public function saveAssignmentSection(): void
    {
        $this->saveAssignment();
        if ($this->assignmentError !== '') {
            if ($this->assignmentError !== 'Nothing was changed.') {
                $this->notifySectionFailure($this->assignmentError);
            }

            return;
        }
        if ($this->assignmentMessage !== '') {
            $this->notifySectionSuccess($this->assignmentMessage);
        }
    }

    public function saveTimeProfileSection(TimeProfileService $profiles): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();
        $this->timeProfileMessage = '';
        $this->timeProfileError = '';

        $this->validate([
            'shiftEffectiveFrom' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->employment->hire_date->toDateString()],
            'shiftId' => ['required', 'integer', 'exists:shifts,id'],
            'otMode' => ['required', 'string', 'in:'.implode(',', array_column(OtMode::cases(), 'value'))],
            'lateDeduction' => ['required', 'string', 'in:YES,NO'],
            'eveningLate' => ['required', 'string', 'in:YES,NO'],
            'breakAvailable' => ['required', 'string', 'in:YES,NO'],
        ], [
            'shiftEffectiveFrom.after_or_equal' => 'The date cannot be before the hire date.',
        ]);

        $current = $profiles->on($this->employment, $this->shiftEffectiveFrom);
        $currentOt = $this->displayedOt($current);
        $shiftChanged = $current === null || (int) $current->shift_id !== (int) $this->shiftId;
        $otChanged = $current !== null && $this->otMode !== $currentOt;
        $lateChanged = $current !== null && $this->lateDeduction !== $this->displayedLate($current);
        $eveningChanged = $current !== null && $this->eveningLate !== $this->displayedEarly($current);
        $breakChanged = $current !== null && $this->breakAvailable !== $this->displayedBreak($current);

        if (! $shiftChanged && ! $otChanged && ! $lateChanged && ! $eveningChanged && ! $breakChanged) {
            $this->timeProfileError = 'Nothing was changed.';

            return;
        }

        if ($current === null && ! $shiftChanged) {
            $this->timeProfileError = 'No time profile is in force. Set a shift before changing OT, late or break.';

            return;
        }

        $profile = [
            'effective_from' => $this->shiftEffectiveFrom,
            'shift_id' => (int) $this->shiftId,
        ];

        if ($shiftChanged) {
            $profile['times'] = null;
        }
        if ($otChanged) {
            $profile['ot_mode'] = $this->otMode;
        }
        if ($lateChanged) {
            $profile['late_deduction'] = $this->lateDeduction;
        }
        if ($eveningChanged) {
            $profile['evening_late'] = $this->eveningLate;
        }
        if ($breakChanged) {
            $profile['break_available'] = $this->breakAvailable;
        }

        if ($this->submitRequest('SET_TIME_PROFILE', ['profile' => $profile])) {
            $this->timeProfileMessage = $this->message;
            $this->notifySectionSuccess($this->message);
        } elseif ($this->errorMessage !== '') {
            $this->timeProfileError = $this->errorMessage;
            $this->notifySectionFailure($this->errorMessage);
        }
    }

    public function saveEmploymentDetailsSection(): void
    {
        $this->employmentDetailsError = '';
        $employment = $this->employment;
        $detailsChanged = ((bool) $employment->epf_liable) !== $this->epfLiable
            || (string) ($employment->epf_no ?? '') !== trim($this->epfNo)
            || ($employment->confirmation_due_date?->toDateString() ?? '') !== $this->confirmationDueDate
            || (string) ($employment->pay_group_id ?? '') !== $this->payGroupId;
        if (! $this->profileSheet) {
            $detailsChanged = $detailsChanged
                || (bool) $employment->hostel_available !== $this->hostelAvailable
                || (bool) $employment->food_breakfast !== $this->foodBreakfast
                || (bool) $employment->food_lunch !== $this->foodLunch
                || (bool) $employment->food_dinner !== $this->foodDinner;
        }

        if (! $detailsChanged) {
            $this->employmentDetailsMessage = '';
            $this->employmentDetailsError = 'Nothing was changed.';

            return;
        }

        $this->saveEmploymentDetails();
        if ($this->errorMessage !== '' && $this->employmentDetailsMessage === '') {
            $this->employmentDetailsError = $this->errorMessage;
            $this->notifySectionFailure($this->errorMessage);

            return;
        }
        if ($this->employmentDetailsMessage !== '') {
            $this->notifySectionSuccess($this->employmentDetailsMessage);
        }
    }

    public function saveEnrolmentSection(): void
    {
        $this->enrolError = '';
        $this->saveEnrolment();
        if ($this->errorMessage !== '' && $this->enrolMessage === '') {
            $this->enrolError = $this->errorMessage;
            $this->notifySectionFailure($this->errorMessage);

            return;
        }
        if ($this->enrolMessage !== '') {
            $this->notifySectionSuccess($this->enrolMessage);
        }
    }

    public function saveStaffWorkCategorySection(): void
    {
        $this->saveStaffWorkCategory();
        if ($this->staffWorkMessage === 'Nothing was changed.') {
            return;
        }
        if ($this->errorMessage !== '' && $this->staffWorkMessage === '') {
            $this->notifySectionFailure($this->errorMessage);

            return;
        }
        if ($this->staffWorkMessage !== '') {
            $this->notifySectionSuccess($this->staffWorkMessage);
        }
    }

    public function saveModuleFlagsSection(): void
    {
        $this->moduleFlagsError = '';
        $this->saveModuleFlags();
        if ($this->errorMessage !== '' && $this->moduleFlagsMessage === '') {
            $this->moduleFlagsError = $this->errorMessage;
            $this->notifySectionFailure($this->errorMessage);

            return;
        }
        if ($this->moduleFlagsMessage !== '' && $this->moduleFlagsMessage !== 'Nothing was changed.') {
            $this->notifySectionSuccess($this->moduleFlagsMessage);
        }
    }

    private function notifySectionSuccess(string $message): void
    {
        if ($message === '') {
            return;
        }

        $this->dispatch('employment-updated', message: $message);
    }

    private function notifySectionFailure(string $message): void
    {
        if ($message === '' || $message === 'Nothing was changed.') {
            return;
        }

        $this->dispatch('edit-form-error', message: $message);
    }

    #[On('collect-edit-preview')]
    public function collectEditPreview(): array
    {
        $this->skipRender();
        $rows = $this->buildEditPreviewRows();
        $this->dispatch('edit-preview-chunk', changes: $rows);

        return $rows;
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    public function previewEditChanges(): array
    {
        $this->skipRender();

        return $this->buildEditPreviewRows();
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    private function buildEditPreviewRows(): array
    {
        $employment = $this->employment->fresh(['employeeCategory', 'staffWorkCategory']) ?? $this->employment;
        $assignment = $employment->assignmentOn(now(config('app.timezone'))->toDateString());
        $assignment?->loadMissing(['designation', 'orgUnit', 'location']);
        $rows = [];

        $compare = function (string $field, mixed $old, mixed $new, ?string $label = null) use (&$rows): void {
            $oldDisplay = EditChangePreview::display($old);
            $newDisplay = EditChangePreview::display($new);
            if ($oldDisplay === $newDisplay) {
                return;
            }
            $rows[] = EditChangePreview::row(
                $field,
                $label ?? EditChangePreview::labelFor($field),
                $old,
                $new,
            );
        };

        $currentAppointment = ($employment->appointment_date ?? $employment->hire_date)?->toDateString();
        $compare('appointment_date', $currentAppointment, $this->appointmentDate);

        $compare('type', $employment->type->value, $this->type);
        $compare(
            'employee_category_id',
            $employment->employeeCategory?->name,
            $this->resolveOptionName(EmployeeCategory::class, $this->employeeCategoryId),
            EditChangePreview::labelFor('employee_category_id'),
        );

        $compare('epf_liable', (bool) $employment->epf_liable, (bool) $this->epfLiable);
        $compare(
            'epf_no',
            $employment->epf_no,
            trim($this->epfNo) !== '' ? trim($this->epfNo) : null,
        );
        $compare(
            'confirmation_due_date',
            $employment->confirmation_due_date?->toDateString(),
            trim($this->confirmationDueDate) !== '' ? trim($this->confirmationDueDate) : null,
        );

        $compare(
            'staff_work_category_id',
            $employment->staffWorkCategory?->name,
            $this->resolveOptionName(StaffWorkCategory::class, $this->staffWorkCategoryId),
        );

        $compare('hrmis_active', (bool) $employment->hrmis_active, (bool) $this->hrmisActive);
        $compare('attendance_active', (bool) $employment->attendance_active, (bool) $this->attendanceActive);
        $compare('payroll_active', (bool) $employment->payroll_active, (bool) $this->payrollActive);

        $compare(
            'designation_id',
            $assignment?->designation?->name,
            $this->resolveOptionName(Designation::class, $this->designationId),
        );

        $assignment?->orgUnit?->loadMissing(['parent.parent']);
        [$oldDepartment, $oldSection, $oldSubsection] = $this->orgTreeNames($assignment?->orgUnit);
        $compare('department_id', $oldDepartment, $this->resolveOptionName(OrgUnit::class, $this->departmentId));
        $compare('section_id', $oldSection, $this->resolveOptionName(OrgUnit::class, $this->sectionId));
        $compare('subsection_id', $oldSubsection, $this->resolveOptionName(OrgUnit::class, $this->subsectionId));
        $compare(
            'location_id',
            $assignment?->location?->name,
            $this->resolveOptionName(Location::class, $this->locationId),
        );

        $compare(
            'pay_group_id',
            $employment->pay_group_id !== null
                ? PayGroup::query()->whereKey((int) $employment->pay_group_id)->value('name')
                : 'Use category pay group',
            $this->payGroupId !== ''
                ? PayGroup::query()->whereKey((int) $this->payGroupId)->value('name')
                : 'Use category pay group',
        );

        $today = now(config('app.timezone'))->toDateString();
        $profile = app(TimeProfileService::class)->on($employment, $today);
        $compare(
            'shift_id',
            $profile?->shift_id !== null
                ? Shift::query()->whereKey((int) $profile->shift_id)->value('name')
                : null,
            $this->shiftId !== null && $this->shiftId !== ''
                ? Shift::query()->whereKey((int) $this->shiftId)->value('name')
                : null,
        );
        $compare(
            'ot_mode',
            EditChangePreview::choiceLabel($this->displayedOt($profile)),
            EditChangePreview::choiceLabel($this->otMode !== '' ? $this->otMode : $this->categoryOtValue()),
        );
        $compare(
            'late_deduction',
            EditChangePreview::choiceLabel($this->displayedLate($profile)),
            EditChangePreview::choiceLabel($this->lateDeduction),
        );
        $compare(
            'evening_late',
            EditChangePreview::choiceLabel($this->displayedEarly($profile)),
            EditChangePreview::choiceLabel($this->eveningLate),
        );

        if ($this->deviceUserId !== null && $this->deviceUserId !== '') {
            $enrolment = BiometricEnrolment::query()
                ->where('employment_id', $employment->id)
                ->whereDate('valid_from', '<=', $today)
                ->where(function ($query) use ($today) {
                    $query->whereNull('valid_to')
                        ->orWhereDate('valid_to', '>=', $today);
                })
                ->orderByDesc('valid_from')
                ->first();
            $compare('device_user_id', $enrolment?->device_user_id, $this->deviceUserId);
        }

        return $rows;
    }

    private function resolveOptionName(string $modelClass, mixed $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $modelClass::query()->whereKey((int) $id)->value('name');
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} */
    private function orgTreeNames(?OrgUnit $unit): array
    {
        if ($unit === null) {
            return [null, null, null];
        }

        $unit->loadMissing(['parent.parent']);

        return match ($unit->type) {
            OrgUnitType::DEPARTMENT => [$unit->name, null, null],
            OrgUnitType::SECTION => [$unit->parent?->name, $unit->name, null],
            OrgUnitType::SUBSECTION => [$unit->parent?->parent?->name, $unit->parent?->name, $unit->name],
            default => [$unit->name, null, null],
        };
    }

    #[On('save-edit-form')]
    public function saveFromEditForm(TimeProfileService $profiles, string $reason = '', string $effectiveDate = ''): void
    {
        if (trim($reason) !== '') {
            $this->reason = trim($reason);
        }
        if (trim($effectiveDate) !== '') {
            $this->effectiveFrom = trim($effectiveDate);
            $this->enrolFrom = trim($effectiveDate);
            $this->shiftEffectiveFrom = trim($effectiveDate);
            $this->otEffectiveFrom = trim($effectiveDate);
            $this->lateEffectiveFrom = trim($effectiveDate);
            $this->breakEffectiveFrom = trim($effectiveDate);
        }

        $this->save($profiles);

        if ($this->errorMessage !== '' && $this->errorMessage !== 'Nothing was changed.') {
            $this->dispatch('edit-form-error', message: $this->errorMessage);

            return;
        }

        if ($this->message !== '') {
            $this->dispatch('employment-updated', message: $this->message);
            $this->message = '';
        }
    }

    public function save(TimeProfileService $profiles): void
    {
        $this->authorize('employee.update');
        $this->ensureNotResigned();

        $this->message = '';
        $this->errorMessage = '';
        $this->appointmentMessage = '';
        $this->classificationMessage = '';
        $this->employmentDetailsMessage = '';
        $this->enrolMessage = '';
        $this->staffWorkMessage = '';
        $this->moduleFlagsMessage = '';
        $this->shiftMessage = '';
        $this->shiftError = '';
        $this->otModeMessage = '';
        $this->otModeError = '';
        $this->lateDeductionMessage = '';
        $this->lateDeductionError = '';
        $this->breakAvailableMessage = '';
        $this->breakAvailableError = '';

        $sent = 0;
        $employment = $this->employment;

        $currentAppointment = ($employment->appointment_date ?? $employment->hire_date)->toDateString();
        if ($this->appointmentDate !== $currentAppointment) {
            $this->saveAppointmentDate();
            if ($this->errorMessage !== '') {
                return;
            }
            $sent++;
        }

        $categoryId = $this->employeeCategoryId === null || $this->employeeCategoryId === ''
            ? null
            : (int) $this->employeeCategoryId;
        if ($this->type !== $employment->type->value || $categoryId !== $employment->employee_category_id) {
            $this->saveClassification();
            if ($this->errorMessage !== '') {
                return;
            }
            $sent++;
        }

        $assignment = $this->effectiveFrom !== ''
            ? $employment->assignmentOn($this->effectiveFrom)
            : null;
        $formDesignationId = $this->designationId === null || $this->designationId === ''
            ? null
            : (int) $this->designationId;
        $assignmentChanged = $assignment === null
            || (int) $assignment->org_unit_id !== (int) $this->orgUnitId
            || ($assignment->designation_id === null ? null : (int) $assignment->designation_id) !== $formDesignationId
            || (int) $assignment->location_id !== (int) $this->locationId;
        if ($assignmentChanged) {
            $this->saveAssignment();
            if ($this->errorMessage !== '' && ! str_starts_with($this->message, 'Sent for approval')) {
                return;
            }
            if (str_starts_with($this->message, 'Sent for approval')) {
                $sent++;
            }
        }

        if ($this->unifiedApprovalSave) {
            $timeProfile = $this->shiftEffectiveFrom !== ''
                ? $profiles->on($employment, $this->shiftEffectiveFrom)
                : null;
            $currentOt = $this->displayedOt($timeProfile);
            $shiftChanged = $this->shiftId !== null && $this->shiftId !== ''
                && ($timeProfile === null || (int) $timeProfile->shift_id !== (int) $this->shiftId);
            $otChanged = $timeProfile !== null && $this->otMode !== $currentOt;
            $lateChanged = $timeProfile !== null && $this->lateDeduction !== $this->displayedLate($timeProfile);
            $eveningChanged = $timeProfile !== null && $this->eveningLate !== $this->displayedEarly($timeProfile);
            $breakChanged = $timeProfile !== null && $this->breakAvailable !== $this->displayedBreak($timeProfile);

            if ($shiftChanged || $otChanged || $lateChanged || $eveningChanged || $breakChanged) {
                $this->saveTimeProfileSection($profiles);
                if ($this->timeProfileError !== '') {
                    $this->errorMessage = $this->timeProfileError;

                    return;
                }
                $sent++;
            }
        } else {
            $shiftProfile = $this->shiftEffectiveFrom !== ''
                ? $profiles->on($employment, $this->shiftEffectiveFrom)
                : null;
            if ($this->shiftId !== null && $this->shiftId !== ''
                && ($shiftProfile === null || (int) $shiftProfile->shift_id !== (int) $this->shiftId)) {
                $this->saveShift($profiles);
                if ($this->shiftError !== '') {
                    $this->errorMessage = $this->shiftError;

                    return;
                }
                $sent++;
            }

            $otProfile = $this->otEffectiveFrom !== ''
                ? $profiles->on($employment, $this->otEffectiveFrom)
                : null;
            $currentOt = $this->displayedOt($otProfile);
            if ($otProfile !== null && $this->otMode !== $currentOt) {
                $this->saveOtMode($profiles);
                if ($this->otModeError !== '') {
                    $this->errorMessage = $this->otModeError;

                    return;
                }
                $sent++;
            }

            $lateProfile = $this->lateEffectiveFrom !== ''
                ? $profiles->on($employment, $this->lateEffectiveFrom)
                : null;
            if ($lateProfile !== null && (
                $this->lateDeduction !== $this->displayedLate($lateProfile)
                || $this->eveningLate !== $this->displayedEarly($lateProfile)
            )) {
                $this->saveLateDeduction($profiles);
                if ($this->lateDeductionError !== '') {
                    $this->errorMessage = $this->lateDeductionError;

                    return;
                }
                $sent++;
            }

            $breakProfile = $this->breakEffectiveFrom !== ''
                ? $profiles->on($employment, $this->breakEffectiveFrom)
                : null;
            if ($breakProfile !== null && $this->breakAvailable !== $this->displayedBreak($breakProfile)) {
                $this->saveBreakAvailable($profiles);
                if ($this->breakAvailableError !== '') {
                    $this->errorMessage = $this->breakAvailableError;

                    return;
                }
                $sent++;
            }
        }

        $detailsChanged = ((bool) $employment->epf_liable) !== $this->epfLiable
            || (string) ($employment->epf_no ?? '') !== trim($this->epfNo)
            || ($employment->confirmation_due_date?->toDateString() ?? '') !== $this->confirmationDueDate
            || (string) ($employment->pay_group_id ?? '') !== $this->payGroupId;
        if (! $this->profileSheet) {
            $detailsChanged = $detailsChanged
                || (bool) $employment->hostel_available !== $this->hostelAvailable
                || (bool) $employment->food_breakfast !== $this->foodBreakfast
                || (bool) $employment->food_lunch !== $this->foodLunch
                || (bool) $employment->food_dinner !== $this->foodDinner;
        }
        if ($detailsChanged) {
            $this->saveEmploymentDetails();
            if ($this->errorMessage !== '' && $this->employmentDetailsMessage === '') {
                return;
            }
            $sent++;
        }

        if ($this->fingerprintChanged() && trim($this->deviceGroup) !== '' && $this->deviceUserId !== null && $this->deviceUserId !== ''
            && auth()->user()?->can('attendance.device.manage')) {
            $this->saveEnrolment();
            if ($this->errorMessage !== '' && $this->enrolMessage === '') {
                return;
            }
            $sent++;
        }

        $staffId = $this->staffWorkCategoryId === null || $this->staffWorkCategoryId === ''
            ? null
            : (int) $this->staffWorkCategoryId;
        if ($staffId !== $employment->staff_work_category_id) {
            $this->saveStaffWorkCategory();
            if ($this->errorMessage !== '' && $this->staffWorkMessage === '') {
                return;
            }
            $sent++;
        }

        $flagsChanged = (bool) $employment->hrmis_active !== $this->hrmisActive
            || (bool) $employment->attendance_active !== $this->attendanceActive
            || (bool) $employment->payroll_active !== $this->payrollActive;
        if ($flagsChanged) {
            $this->saveModuleFlags();
            if ($this->errorMessage !== '' && $this->moduleFlagsMessage === '') {
                return;
            }
            $sent++;
        }

        if ($sent === 0) {
            $this->errorMessage = 'Nothing was changed.';

            return;
        }

        $this->message = $sent === 1
            ? 'Sent for approval.'
            : "Sent for approval ({$sent} changes).";
    }

    public function placeholder(array $params = []): string
    {
        return <<<'HTML'
        <section class="profile-section" data-edit-panel-loading>
            <h3 class="profile-section-title">Employment details</h3>
            <p class="bg-white px-3 py-4 text-sm text-slate-500">Loading employment details…</p>
        </section>
        HTML;
    }

    public function render(): View
    {
        $this->authorize('employee.update');

        $employment = $this->employment;
        $employment->loadMissing(['employeeCategory', 'staffWorkCategory']);
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $otProfile = app(TimeProfileService::class)->on($employment, $today);
        $otProfile?->loadMissing('shift');
        $currentShiftId = $otProfile?->shift_id;
        $companyId = (int) $employment->company_id;
        $categoryId = $employment->employee_category_id;
        $staffCategoryId = $employment->staff_work_category_id;

        return view($this->profileSheet
            ? 'corehr::livewire.partials.edit-employment-profile-sheet'
            : 'corehr::livewire.partials.edit-employment-step', [
                'employment' => $employment,
                'types' => EmploymentType::cases(),
                'otModes' => OtMode::cases(),
                'otProfile' => $otProfile,
                'shifts' => once(function () use ($currentShiftId) {
                    return Shift::query()
                        ->where(function ($query) use ($currentShiftId) {
                            $query->where('is_active', true);
                            if ($currentShiftId !== null) {
                                $query->orWhere('id', $currentShiftId);
                            }
                        })
                        ->orderBy('code')
                        ->get(['id', 'code', 'name']);
                }),
                'categoryTimeStatus' => $this->categoryTimeStatus(),
                'otModeClass' => $this->timeFieldClass($this->otMode, $this->categoryOtValue()),
                'lateDeductionClass' => $this->timeFieldClass($this->lateDeduction, $this->categoryLateValue()),
                'eveningLateClass' => $this->timeFieldClass($this->eveningLate, $this->categoryEarlyValue()),
                'employeeCategories' => once(function () use ($categoryId) {
                    return EmployeeCategory::query()
                        ->where(function ($query) use ($categoryId) {
                            $query->where('is_active', true);
                            if ($categoryId !== null) {
                                $query->orWhere('id', $categoryId);
                            }
                        })
                        ->orderBy('level')
                        ->orderBy('name')
                        ->get(['id', 'name']);
                }),
                'payGroups' => once(fn () => PayGroup::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])),
                'staffWorkCategories' => once(function () use ($staffCategoryId) {
                    return StaffWorkCategory::query()
                        ->where(function ($query) use ($staffCategoryId) {
                            $query->where('is_active', true);
                            if ($staffCategoryId !== null) {
                                $query->orWhere('id', $staffCategoryId);
                            }
                        })
                        ->orderBy('name')
                        ->get(['id', 'code', 'name']);
                }),
                'deviceGroups' => once(function () {
                    return DeviceGroup::query()
                        ->where('is_active', true)
                        ->orderBy('code')
                        ->get(['code', 'name'])
                        ->map(fn (DeviceGroup $group) => [
                            'id' => $group->code,
                            'label' => $group->code.' — '.$group->name,
                        ])
                        ->values()
                        ->all();
                }),
                ...once(fn () => $this->assignmentOptions($companyId)),
                'departments' => once(fn () => OrgUnitOptions::departments($companyId)),
                'sectionOptions' => once(function () use ($companyId) {
                    if ($this->departmentId === null || $this->departmentId === '') {
                        return [];
                    }

                    return OrgUnitOptions::sections((int) $this->departmentId, $companyId);
                }),
                'subsectionOptions' => once(function () use ($companyId) {
                    if ($this->sectionId === null || $this->sectionId === '') {
                        return [];
                    }

                    return OrgUnitOptions::subsections((int) $this->sectionId, $companyId);
                }),
            ]);
    }

    private function yesNo(?bool $value): string
    {
        return match ($value) {
            null => 'DEFAULT',
            true => 'YES',
            false => 'NO',
        };
    }

    private function categoryTimeStatus(): string
    {
        return $this->selectedCategory()?->timeRuleSummary() ?? '';
    }

    private function categoryOtValue(): string
    {
        $category = $this->selectedCategory();

        return match (true) {
            $category === null => OtMode::NONE->value,
            $category->early_ot && $category->evening_ot => OtMode::BOTH->value,
            (bool) $category->early_ot => OtMode::MORNING->value,
            (bool) $category->evening_ot => OtMode::EVENING->value,
            default => OtMode::NONE->value,
        };
    }

    private function categoryLateValue(): string
    {
        return ($this->selectedCategory()?->late_deduction ?? false) ? 'YES' : 'NO';
    }

    private function categoryEarlyValue(): string
    {
        return ($this->selectedCategory()?->evening_late ?? true) ? 'YES' : 'NO';
    }

    private function categoryBreakValue(): string
    {
        $shift = $this->shiftId ? Shift::query()->with('breaks')->find($this->shiftId) : null;

        return app(TimeProfileService::class)->categoryBreakAvailable($this->selectedCategory(), $shift) ? 'YES' : 'NO';
    }

    private function displayedOt(?EmploymentTimeProfile $profile): string
    {
        return $profile?->ot_mode instanceof OtMode ? $profile->ot_mode->value : $this->categoryOtValue();
    }

    private function displayedBreak(?EmploymentTimeProfile $profile): string
    {
        return $profile?->break_available === null
            ? $this->categoryBreakValue()
            : ($profile->break_available ? 'YES' : 'NO');
    }

    private function displayedLate(?EmploymentTimeProfile $profile): string
    {
        return $profile?->late_deduction === null
            ? $this->categoryLateValue()
            : ($profile->late_deduction ? 'YES' : 'NO');
    }

    private function displayedEarly(?EmploymentTimeProfile $profile): string
    {
        return $profile?->evening_late === null
            ? $this->categoryEarlyValue()
            : ($profile->evening_late ? 'YES' : 'NO');
    }

    public function timeFieldClass(string $value, string $categoryValue): string
    {
        return $value === $categoryValue
            ? 'time-field-category'
            : 'time-field-individual';
    }

    private function selectedCategory(): ?EmployeeCategory
    {
        if ($this->employeeCategoryId === null || $this->employeeCategoryId === '') {
            return null;
        }

        $categoryId = (int) $this->employeeCategoryId;

        return once(function () use ($categoryId) {
            return EmployeeCategory::query()->with('breaks')->find($categoryId);
        });
    }

    private function refreshMealPayRateAmounts(): void
    {
        $on = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $rates = app(PayRateService::class);
        $amounts = $rates->currentAmountsFor(
            (int) $this->employment->company_id,
            ['BREAKFAST', 'LUNCH', 'DINNER'],
            $on,
        );

        $this->breakfastAmount = $this->foodBreakfast
            ? $this->formatMealAmount($amounts['BREAKFAST'] ?? '')
            : '';
        $this->lunchAmount = $this->foodLunch
            ? $this->formatMealAmount($amounts['LUNCH'] ?? '')
            : '';
        $this->dinnerAmount = $this->foodDinner
            ? $this->formatMealAmount($amounts['DINNER'] ?? '')
            : '';

        if (! $this->foodBreakfast && ! $this->foodLunch && ! $this->foodDinner) {
            $this->mealsAmount = '';

            return;
        }

        $this->mealsAmount = $this->formatMealAmount($rates->mealsTotalForFlags(
            (int) $this->employment->company_id,
            $this->foodBreakfast,
            $this->foodLunch,
            $this->foodDinner,
            $on,
        ));
    }

    private function fingerprintChanged(): bool
    {
        $enrolment = BiometricEnrolment::query()
            ->where('employment_id', $this->employment->id)
            ->whereNull('valid_to')
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();

        if ($enrolment === null) {
            return $this->deviceUserId !== null && $this->deviceUserId !== '';
        }

        return trim($this->deviceGroup) !== (string) $enrolment->device_group
            || (int) $this->deviceUserId !== (int) $enrolment->device_user_id;
    }

    private function formatMealAmount(string $amount): string
    {
        $plain = str_replace(',', '', trim($amount));
        if ($plain === '' || ! is_numeric($plain)) {
            return '';
        }

        return number_format((float) $plain, 2, '.', ',');
    }
}
