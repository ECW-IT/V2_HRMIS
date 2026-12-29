<?php

namespace Modules\CoreHr\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Enums\AttendanceMode;
use Modules\Attendance\Enums\OtMode;
use Modules\Attendance\Exceptions\DeviceUserIdInUse;
use Modules\Attendance\Models\DeviceGroup;
use Modules\Attendance\Models\Shift;
use Modules\Attendance\Services\EnrolmentService;
use Modules\Attendance\Services\TimeProfileService;
use Modules\CoreHr\Enums\ArriveWorkFrom;
use Modules\CoreHr\Enums\ContactType;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Enums\EmploymentType;
use Modules\CoreHr\Enums\Gender;
use Modules\CoreHr\Enums\MaritalStatus;
use Modules\CoreHr\Exceptions\InvalidNic;
use Modules\CoreHr\Livewire\Concerns\LoadsAssignmentOptions;
use Modules\CoreHr\Livewire\Concerns\LoadsBankOptions;
use Modules\CoreHr\Models\Bank;
use Modules\CoreHr\Models\BankBranch;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Models\GnDivision;
use Modules\CoreHr\Models\Person;
use Modules\CoreHr\Models\Region;
use Modules\CoreHr\Models\Relationship;
use Modules\CoreHr\Services\BankAccountService;
use Modules\CoreHr\Services\EmployeeNumberGenerator;
use Modules\CoreHr\Services\EmploymentService;
use Modules\CoreHr\Services\EpfNumberGenerator;
use Modules\CoreHr\Services\PersonService;
use Modules\CoreHr\Support\EmployeesNav;
use Modules\CoreHr\Support\Nic;
use Modules\CoreHr\Support\OrgUnitOptions;
use Modules\CoreHr\Support\SriLankaGeo;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Models\EmployeeCategory;
use Modules\Organisation\Models\Location;
use Modules\Organisation\Models\OrgUnit;
use Modules\Organisation\Models\StaffWorkCategory;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Enums\ComponentKind;
use Modules\Payroll\Enums\OtRateMode;
use Modules\Payroll\Models\AttendanceAllowanceTier;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Services\CompensationService;
use Modules\Payroll\Services\PayRateService;

class HireWizard extends Component
{
    use LoadsAssignmentOptions;
    use LoadsBankOptions;

    private const PHONE_REGEX = '/^0[0-9]{9}$/';

    /** Default biometric device group used on hire (not shown on the form). */
    public const DEFAULT_DEVICE_GROUP = 'D01';

    public int $step = 1;

    /** HIRE for a new employment of a new or existing person, REJOIN when the person left this company before. */
    public string $mode = 'HIRE';

    // Step 1: identify
    public string|int|null $companyId = null;

    public string $nic = '';

    public string $passportNo = '';

    public ?int $existingPersonId = null;

    public ?int $prefilledPersonId = null;

    public bool $identityLocked = false;

    /** True after a valid NIC/passport identity is resolved and the person is not already employed. */
    public bool $identityReady = false;

    public string $alreadyEmployedMessage = '';

    public ?int $alreadyEmployedId = null;

    /** @var list<array{company: string, employee_no: string, hire_date: string, exit_date: string, exit_reason: string}> */
    public array $pastEmployments = [];

    /** @var list<string> */
    public const NATIONALITIES = ['Sri Lankan', 'Nepalese', 'Indian'];

    // Step 2: personal
    public string $fullName = '';

    public string $nameWithInitials = '';

    public string $callingName = '';

    public string $dateOfBirth = '';

    public string $gender = '';

    public string $maritalStatus = '';

    public string $nationality = 'Sri Lankan';

    public string $drivingLicenceNo = '';

    public string $landlineNo = '';

    public string $officeNo = '';

    public string $region = '';

    public string $arriveWorkFrom = '';

    public string $province = '';

    public string $electorateDistrict = '';

    public string $gnDivision = '';

    public string $distanceKm = '';

    public string $mobile = '';

    public string $email = '';

    public string $addressLine1 = '';

    public string $city = '';

    /** Draft row shown after clicking + (committed rows live in $emergencyContacts). */
    public bool $showEmergencyForm = false;

    public string $emergencyName = '';

    public string $emergencyRelationship = '';

    public string $emergencyPhone = '';

    public string $emergencyAddress = '';

    /** @var list<array{name: string, relationship: string, phone: string, address: string}> */
    public array $emergencyContacts = [];

    /** @var list<array{name: string, relationship: string, date_of_birth: string}> */
    public array $dependents = [];

    /** @var list<array{type: string, institute: string, title: string, year: string}> */
    public array $qualifications = [];

    /** @var list<array{employer: string, job_title: string, from_date: string, to_date: string}> */
    public array $experiences = [];

    /** One open related draft at a time: dependent|qualification|experience|''. */
    public string $relatedFormKind = '';

    public string $relatedName = '';

    public string $relatedRelationship = '';

    public string $relatedDateOfBirth = '';

    public string $relatedType = '';

    public string $relatedInstitute = '';

    public string $relatedTitle = '';

    public string $relatedYear = '';

    public string $relatedEmployer = '';

    public string $relatedJobTitle = '';

    public string $relatedFromDate = '';

    public string $relatedToDate = '';

    // Step 3: employment
    public string $type = '';

    public string $hireDate = '';

    public string $appointmentDate = '';

    public string $confirmationDueDate = '';

    public bool $epfLiable = true;

    public bool $hrmisActive = true;

    public bool $attendanceActive = true;

    public bool $payrollActive = true;

    public string|int|null $employeeCategoryId = null;

    public string|int|null $staffWorkCategoryId = null;

    public string|int|null $departmentId = null;

    public string|int|null $sectionId = null;

    public string|int|null $subsectionId = null;

    public string|int|null $orgUnitId = null;

    public string|int|null $designationId = null;

    public string|int|null $locationId = null;

    public string|int|null $shiftId = null;

    public string $attendanceMode = 'PUNCH';

    public string $otMode = 'NONE';

    public string $lateDeduction = 'NO';

    public string $eveningLate = 'YES';

    public string $breakAvailable = 'YES';

    // Step 4: payroll, bank and fingerprint
    public string $basicSalary = '';

    public string $otRateMode = 'CALCULATED';

    public string $otRate = '';

    public string $superOtRate = '';

    public string $attendanceTierCode = '';

    public bool $isCash = false;

    public string|int|null $bankId = null;

    public string|int|null $bankBranchId = null;

    public string $accountNo = '';

    public string $accountName = '';

    public string $deviceGroup = '';

    public string|int|null $deviceUserId = null;

    /** @var list<array{code: string, amount: string}> */
    public array $earningComponents = [];

    /** @var list<array{code: string, amount: string}> */
    public array $deductionComponents = [];

    /** Draft row for the allowance/deduction + amount line. */
    public string $payDraftCode = '';

    public string $payDraftAmount = '';

    /** Main earning fields shown on the salary grid (synced into earningComponents). */
    public string $performanceAmount = '';

    public string $travelAmount = '';

    public bool $hostelAvailable = false;

    public bool $foodBreakfast = false;

    public bool $foodLunch = false;

    public bool $foodDinner = false;

    /** Read-only amount from company pay rates when Hostel is checked. */
    public string $hostelPaidAmount = '';

    /** Read-only amounts from company pay rates when meal options are checked. */
    public string $breakfastAmount = '';

    public string $lunchAmount = '';

    public string $dinnerAmount = '';

    /** Read-only total of ticked breakfast, lunch and dinner pay rates. */
    public string $mealsAmount = '';

    // Step 5: review
    public string $domainError = '';

    public function mount(): void
    {
        CompanyContext::ensureSoleSelected();
        $this->companyId = CompanyContext::id();
        $this->hireDate = CarbonImmutable::now(config('app.timezone'))->toDateString();
        $this->appointmentDate = $this->hireDate;
        $this->ensureDefaultDeviceGroup();
    }

    public function updatedType(): void
    {
        if ($this->type === EmploymentType::INTERN->value) {
            $this->epfLiable = false;
            $this->basicSalary = '0.00';
        } else {
            $this->epfLiable = ! $this->isInternDesignation();
            if ($this->basicSalary === '0.00') {
                $this->basicSalary = '';
            }
        }

        $this->setConfirmationDueDate();
    }

    public function updatedDesignationId(): void
    {
        $this->epfLiable = ! $this->isInternForEpf();
    }

    public function updatedEmployeeCategoryId(): void
    {
        if ($this->employeeCategoryId === null || $this->employeeCategoryId === '') {
            $this->otMode = OtMode::NONE->value;
            $this->lateDeduction = 'NO';
            $this->eveningLate = 'YES';
            $this->breakAvailable = 'YES';

            return;
        }

        $category = EmployeeCategory::query()->with('breaks')->find($this->employeeCategoryId);
        if ($category === null) {
            return;
        }

        $profiles = app(TimeProfileService::class);
        $this->otMode = $profiles->categoryOtMode($category)->value;
        $this->lateDeduction = $category->late_deduction ? 'YES' : 'NO';
        $this->eveningLate = $category->evening_late ? 'YES' : 'NO';
        $shift = $this->shiftId ? Shift::query()->with('breaks')->find($this->shiftId) : null;
        $this->breakAvailable = $profiles->categoryBreakAvailable($category, $shift) ? 'YES' : 'NO';
    }

    public function updatedAttendanceActive(): void
    {
        if (! $this->attendanceActive) {
            $this->deviceGroup = '';
            $this->deviceUserId = null;

            return;
        }

        $this->ensureDefaultDeviceGroup();
    }

    private function ensureDefaultDeviceGroup(): void
    {
        if (! $this->attendanceActive) {
            return;
        }

        $this->deviceGroup = self::DEFAULT_DEVICE_GROUP;
    }

    /** True when Type is INTERN or Designation is Intern (code or name). */
    public function isInternForEpf(): bool
    {
        return $this->type === EmploymentType::INTERN->value || $this->isInternDesignation();
    }

    private function isInternDesignation(): bool
    {
        if ($this->designationId === null || $this->designationId === '') {
            return false;
        }

        $designationId = (int) $this->designationId;

        return (bool) once(function () use ($designationId) {
            $designation = Designation::query()
                ->whereKey($designationId)
                ->first(['code', 'name', 'name_key']);

            if ($designation === null) {
                return false;
            }

            if (strtoupper((string) $designation->code) === 'INTERN') {
                return true;
            }

            return strtolower(trim((string) $designation->name)) === 'intern'
                || strtolower(trim((string) $designation->name_key)) === 'intern';
        });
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

    private function syncOrgUnitFromSectionTree(): void
    {
        $companyId = $this->companyId === null || $this->companyId === '' ? null : (int) $this->companyId;
        $departmentId = $this->departmentId === null || $this->departmentId === '' ? null : (int) $this->departmentId;
        $sectionId = $this->sectionId === null || $this->sectionId === '' ? null : (int) $this->sectionId;
        $subsectionId = $this->subsectionId === null || $this->subsectionId === '' ? null : (int) $this->subsectionId;

        if ($departmentId === null || $companyId === null) {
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

    public function updatedBasicSalary(): void
    {
        $this->basicSalary = $this->formatMoneyLive($this->basicSalary);
    }

    public function updatedOtRate(): void
    {
        $this->otRate = $this->formatMoneyLive($this->otRate);
    }

    public function updatedSuperOtRate(): void
    {
        $this->superOtRate = $this->formatMoneyLive($this->superOtRate);
    }

    public function updatedPayDraftAmount(): void
    {
        $this->payDraftAmount = $this->formatMoneyLive($this->payDraftAmount);
    }

    public function updatedPerformanceAmount(): void
    {
        $this->performanceAmount = $this->formatMoneyLive($this->performanceAmount);
        $this->syncMainEarningAmount('PERF', $this->performanceAmount);
    }

    public function updatedTravelAmount(): void
    {
        $this->travelAmount = $this->formatMoneyLive($this->travelAmount);
        $this->syncMainEarningAmount('TRAVEL', $this->travelAmount);
    }

    private function syncMainEarningAmount(string $code, string $amount): void
    {
        $plain = $this->plainMoney($amount);
        $rows = array_values(array_filter(
            $this->earningComponents,
            fn (array $row) => trim((string) ($row['code'] ?? '')) !== $code,
        ));

        if ($plain !== '' && is_numeric($plain) && (float) $plain > 0) {
            $rows[] = [
                'code' => $code,
                'amount' => $this->formatMoneyDisplay($plain),
            ];
        }

        $this->earningComponents = $rows;
    }

    public function updatedEarningComponents($value, ?string $key = null): void
    {
        if ($key === null || ! str_ends_with($key, '.amount')) {
            return;
        }

        $rows = $this->earningComponents;
        data_set($rows, $key, $this->formatMoneyLive((string) $value));
        $this->earningComponents = $rows;
    }

    public function updatedDeductionComponents($value, ?string $key = null): void
    {
        if ($key === null || ! str_ends_with($key, '.amount')) {
            return;
        }

        $rows = $this->deductionComponents;
        data_set($rows, $key, $this->formatMoneyLive((string) $value));
        $this->deductionComponents = $rows;
    }

    public function updatedHostelAvailable(): void
    {
        $this->hostelPaidAmount = $this->hostelAvailable
            ? $this->payRateDisplayAmount('HOSTEL')
            : '';
    }

    public function updatedFoodBreakfast(): void
    {
        $this->breakfastAmount = $this->foodBreakfast
            ? $this->payRateDisplayAmount('BREAKFAST')
            : '';
        $this->refreshMealsAmount();
    }

    public function updatedFoodLunch(): void
    {
        $this->lunchAmount = $this->foodLunch
            ? $this->payRateDisplayAmount('LUNCH')
            : '';
        $this->refreshMealsAmount();
    }

    public function updatedFoodDinner(): void
    {
        $this->dinnerAmount = $this->foodDinner
            ? $this->payRateDisplayAmount('DINNER')
            : '';
        $this->refreshMealsAmount();
    }

    public function updatedHireDate(): void
    {
        $this->appointmentDate = $this->hireDate;
        $this->setConfirmationDueDate();
        $this->refreshFacilityPayRateAmounts();
    }

    public function updatedFullName(): void
    {
        $this->nameWithInitials = $this->initialsFromFullName($this->fullName);
    }

    public function updatedNic(): void
    {
        $raw = trim($this->nic);
        $this->alreadyEmployedMessage = '';
        $this->alreadyEmployedId = null;
        $this->pastEmployments = [];
        $this->identityReady = false;

        if ($raw === '') {
            $this->resetErrorBag('nic');
            $this->identityLocked = false;

            return;
        }

        // Wait until a full NIC is typed: 12-digit, official 9+V/X, or legacy 10+V/X.
        if (! $this->nicLooksComplete($raw)) {
            $this->resetErrorBag('nic');

            return;
        }

        try {
            $normalised = Nic::normalise($raw);
        } catch (InvalidNic $e) {
            $this->addError('nic', $e->getMessage());
            $this->identityLocked = false;
            $this->existingPersonId = null;
            $this->prefilledPersonId = null;

            return;
        }

        $this->resetErrorBag('nic');
        $this->applyResolvedNic($normalised, advanceStep: false);
    }

    public function formIsLocked(): bool
    {
        return ! $this->identityReady || $this->alreadyEmployedId !== null;
    }

    public function personDetailsAreLocked(): bool
    {
        return $this->formIsLocked() || $this->existingPersonId !== null;
    }

    public function updatedProvince(): void
    {
        $allowed = SriLankaGeo::districtsForProvince($this->province);
        if ($this->electorateDistrict !== '' && ! in_array($this->electorateDistrict, $allowed, true)) {
            $this->electorateDistrict = '';
            $this->gnDivision = '';
        }
    }

    public function openAddEmergency(): void
    {
        $this->closeRelatedForm();
        $this->resetErrorBag([
            'emergencyName',
            'emergencyRelationship',
            'emergencyPhone',
            'emergencyAddress',
            'emergencyContacts',
        ]);
        $this->emergencyName = '';
        $this->emergencyRelationship = '';
        $this->emergencyPhone = '';
        $this->emergencyAddress = '';
        $this->showEmergencyForm = true;
    }

    public function closeEmergencyForm(): void
    {
        $this->showEmergencyForm = false;
        $this->emergencyName = '';
        $this->emergencyRelationship = '';
        $this->emergencyPhone = '';
        $this->emergencyAddress = '';
        $this->resetErrorBag([
            'emergencyName',
            'emergencyRelationship',
            'emergencyPhone',
            'emergencyAddress',
        ]);
    }

    public function addEmergencyContact(): void
    {
        $this->commitDraftEmergencyContact(requireComplete: true);
    }

    public function removeEmergencyContact(int $index): void
    {
        unset($this->emergencyContacts[$index]);
        $this->emergencyContacts = array_values($this->emergencyContacts);
        $this->resetErrorBag(['emergencyContacts']);
    }

    /**
     * Move the draft emergency row into the table.
     * When $requireComplete is false, an empty draft is ignored (used before Review).
     */
    private function commitDraftEmergencyContact(bool $requireComplete = false): void
    {
        $this->resetErrorBag([
            'emergencyName',
            'emergencyRelationship',
            'emergencyPhone',
            'emergencyAddress',
            'emergencyContacts',
        ]);

        $this->emergencyName = trim($this->emergencyName);
        $this->emergencyRelationship = trim($this->emergencyRelationship);
        $this->emergencyPhone = trim($this->emergencyPhone);
        $this->emergencyAddress = trim($this->emergencyAddress);

        $blank = $this->emergencyName === ''
            && $this->emergencyRelationship === ''
            && $this->emergencyPhone === ''
            && $this->emergencyAddress === '';

        if ($blank) {
            if ($requireComplete) {
                $this->showEmergencyForm = true;
                $this->validate([
                    'emergencyName' => ['required', 'string', 'max:150'],
                    'emergencyRelationship' => ['required', 'string', 'max:50', Rule::in(Relationship::activeNames())],
                    'emergencyPhone' => ['required', 'string', 'max:20', 'regex:'.self::PHONE_REGEX],
                ], [
                    'emergencyName.required' => 'Enter the emergency contact name.',
                    'emergencyRelationship.required' => 'Select the emergency contact relationship.',
                    'emergencyPhone.required' => 'Enter the emergency contact phone.',
                ]);
            }

            return;
        }

        $this->validate([
            'emergencyName' => ['required', 'string', 'max:150'],
            'emergencyRelationship' => ['required', 'string', 'max:50', Rule::in(Relationship::activeNames())],
            'emergencyPhone' => ['required', 'string', 'max:20', 'regex:'.self::PHONE_REGEX],
            'emergencyAddress' => ['nullable', 'string', 'max:255'],
        ], [
            'emergencyName.required' => 'Enter the emergency contact name.',
            'emergencyRelationship.required' => 'Select the emergency contact relationship.',
            'emergencyRelationship.in' => 'Select a valid relationship.',
            'emergencyPhone.required' => 'Enter the emergency contact phone.',
            'emergencyPhone.regex' => 'Enter a valid 10-digit phone number starting with 0.',
        ]);

        $this->emergencyContacts[] = [
            'name' => $this->emergencyName,
            'relationship' => $this->emergencyRelationship,
            'phone' => $this->emergencyPhone,
            'address' => $this->emergencyAddress,
        ];

        $this->closeEmergencyForm();
    }

    public function openAddDependent(): void
    {
        $this->openRelatedForm('dependent');
    }

    public function openAddQualification(): void
    {
        $this->openRelatedForm('qualification');
    }

    public function openAddExperience(): void
    {
        $this->openRelatedForm('experience');
    }

    public function closeRelatedForm(): void
    {
        $this->relatedFormKind = '';
        $this->relatedName = '';
        $this->relatedRelationship = '';
        $this->relatedDateOfBirth = '';
        $this->relatedType = '';
        $this->relatedInstitute = '';
        $this->relatedTitle = '';
        $this->relatedYear = '';
        $this->relatedEmployer = '';
        $this->relatedJobTitle = '';
        $this->relatedFromDate = '';
        $this->relatedToDate = '';
        $this->resetErrorBag([
            'relatedName',
            'relatedRelationship',
            'relatedDateOfBirth',
            'relatedType',
            'relatedInstitute',
            'relatedTitle',
            'relatedYear',
            'relatedEmployer',
            'relatedJobTitle',
            'relatedFromDate',
            'relatedToDate',
        ]);
    }

    public function addRelatedRow(): void
    {
        match ($this->relatedFormKind) {
            'dependent' => $this->commitDependent(),
            'qualification' => $this->commitQualification(),
            'experience' => $this->commitExperience(),
            default => null,
        };
    }

    public function removeDependent(int $index): void
    {
        unset($this->dependents[$index]);
        $this->dependents = array_values($this->dependents);
    }

    public function removeQualification(int $index): void
    {
        unset($this->qualifications[$index]);
        $this->qualifications = array_values($this->qualifications);
    }

    public function removeExperience(int $index): void
    {
        unset($this->experiences[$index]);
        $this->experiences = array_values($this->experiences);
    }

    private function openRelatedForm(string $kind): void
    {
        $this->closeRelatedForm();
        $this->closeEmergencyForm();
        $this->relatedFormKind = $kind;
    }

    private function commitDependent(): void
    {
        $this->relatedName = trim($this->relatedName);
        $this->relatedRelationship = trim($this->relatedRelationship);
        $this->relatedDateOfBirth = trim($this->relatedDateOfBirth);

        $validated = $this->validate([
            'relatedName' => ['required', 'string', 'max:150'],
            'relatedRelationship' => ['required', 'string', 'max:50', Rule::in(Relationship::activeNames())],
            'relatedDateOfBirth' => $this->relatedDateOfBirth === '' ? ['nullable'] : ['date'],
        ], [
            'relatedName.required' => 'Enter the dependent name.',
            'relatedRelationship.required' => 'Select the dependent relationship.',
        ]);

        $this->dependents[] = [
            'name' => $validated['relatedName'],
            'relationship' => $validated['relatedRelationship'],
            'date_of_birth' => $this->relatedDateOfBirth,
        ];
        $this->closeRelatedForm();
    }

    private function commitQualification(): void
    {
        $this->relatedType = trim($this->relatedType);
        $this->relatedInstitute = trim($this->relatedInstitute);
        $this->relatedTitle = trim($this->relatedTitle);
        $this->relatedYear = trim($this->relatedYear);

        $validated = $this->validate([
            'relatedType' => ['required', 'string', 'max:50'],
            'relatedInstitute' => ['required', 'string', 'max:150'],
            'relatedTitle' => ['required', 'string', 'max:150'],
            'relatedYear' => $this->relatedYear === '' ? ['nullable'] : ['integer', 'min:1900', 'max:2100'],
        ], [
            'relatedType.required' => 'Enter the qualification type.',
            'relatedInstitute.required' => 'Enter the institute.',
            'relatedTitle.required' => 'Enter the title.',
        ]);

        $this->qualifications[] = [
            'type' => $validated['relatedType'],
            'institute' => $validated['relatedInstitute'],
            'title' => $validated['relatedTitle'],
            'year' => $this->relatedYear,
        ];
        $this->closeRelatedForm();
    }

    private function commitExperience(): void
    {
        $this->relatedEmployer = trim($this->relatedEmployer);
        $this->relatedJobTitle = trim($this->relatedJobTitle);
        $this->relatedFromDate = trim($this->relatedFromDate);
        $this->relatedToDate = trim($this->relatedToDate);

        $validated = $this->validate([
            'relatedEmployer' => ['required', 'string', 'max:150'],
            'relatedJobTitle' => ['required', 'string', 'max:150'],
            'relatedFromDate' => ['required', 'date'],
            'relatedToDate' => $this->relatedToDate === ''
                ? ['nullable']
                : ['date', 'after_or_equal:relatedFromDate'],
        ], [
            'relatedEmployer.required' => 'Enter the employer.',
            'relatedJobTitle.required' => 'Enter the job title.',
            'relatedFromDate.required' => 'Enter the from date.',
        ]);

        $this->experiences[] = [
            'employer' => $validated['relatedEmployer'],
            'job_title' => $validated['relatedJobTitle'],
            'from_date' => $validated['relatedFromDate'],
            'to_date' => $this->relatedToDate,
        ];
        $this->closeRelatedForm();
    }

    public function addEarningComponent(): void
    {
        $this->earningComponents[] = ['code' => '', 'amount' => ''];
    }

    public function removeEarningComponent(int $index): void
    {
        $this->earningComponents = $this->removeComponentRow($this->earningComponents, $index);
    }

    public function addDeductionComponent(): void
    {
        $this->deductionComponents[] = ['code' => '', 'amount' => ''];
    }

    public function removeDeductionComponent(int $index): void
    {
        $this->deductionComponents = $this->removeComponentRow($this->deductionComponents, $index);
    }

    public function addPayComponentDraft(): void
    {
        $this->payDraftCode = trim($this->payDraftCode);
        $plain = $this->plainMoney($this->payDraftAmount);
        $this->payDraftAmount = $plain;

        $codes = $this->attachablePayComponentCodes();
        $this->validate([
            'payDraftCode' => ['required', 'string', Rule::in($codes)],
            'payDraftAmount' => ['required', 'numeric', 'gt:0'],
        ], [
            'payDraftCode.required' => 'Select an allowance or deduction.',
            'payDraftCode.in' => 'Select a valid allowance or deduction.',
            'payDraftAmount.required' => 'Enter the amount.',
            'payDraftAmount.numeric' => 'Enter a valid amount.',
            'payDraftAmount.gt' => 'Amount must be greater than zero.',
        ]);

        $component = PayComponent::query()->where('code', $this->payDraftCode)->first();
        if ($component === null) {
            $this->addError('payDraftCode', 'Select a valid allowance or deduction.');

            return;
        }

        foreach (array_merge($this->earningComponents, $this->deductionComponents) as $row) {
            if (trim((string) ($row['code'] ?? '')) === $this->payDraftCode) {
                $this->addError('payDraftCode', 'Each pay component can only be added once.');

                return;
            }
        }

        $row = ['code' => $this->payDraftCode, 'amount' => $this->formatMoneyDisplay($plain)];

        if ($component->kind === ComponentKind::EARNING) {
            $this->earningComponents[] = $row;
        } else {
            $this->deductionComponents[] = $row;
        }

        $this->payDraftCode = '';
        $this->payDraftAmount = '';
        $this->resetErrorBag(['payDraftCode', 'payDraftAmount']);
    }

    public function removePaySummaryItem(string $kind, int $index): void
    {
        if ($kind === 'earning') {
            $this->removeEarningComponent($index);
        } elseif ($kind === 'deduction') {
            $this->removeDeductionComponent($index);
        }
    }

    /**
     * @param  list<array{code: string, amount: string}>  $rows
     * @return list<array{code: string, amount: string}>
     */
    private function removeComponentRow(array $rows, int $index): array
    {
        unset($rows[$index]);

        return array_values($rows);
    }

    public function updatedElectorateDistrict(): void
    {
        $suggestions = GnDivision::namesForDistrictName($this->electorateDistrict);
        if ($this->gnDivision !== '' && $suggestions !== [] && ! in_array($this->gnDivision, $suggestions, true)) {
            $this->gnDivision = '';
        }
    }

    public function next(): void
    {
        $this->authorize('employee.create');
        $this->domainError = '';

        match ($this->step) {
            1 => $this->completeIdentify(),
            2 => $this->completePersonal(),
            3 => $this->completeEmployment(),
            4 => $this->completeBank(),
            default => null,
        };
    }

    public function back(): void
    {
        $this->domainError = '';
        $this->resetErrorBag();
        $this->step = max(1, $this->step - 1);
    }

    public function lookupIdentity(): void
    {
        $this->authorize('employee.create');
        $this->domainError = '';
        $this->completeIdentify();
    }

    public function goToReview(): void
    {
        $this->authorize('employee.create');
        $this->domainError = '';

        $this->completeIdentify();
        if ($this->alreadyEmployedMessage !== '' || $this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->attendanceMode = AttendanceMode::PUNCH->value;
        $this->ensureDefaultLocation();
        if (trim($this->accountName) === '') {
            $this->accountName = $this->nameWithInitials;
        }

        $this->commitDraftEmergencyContact();

        foreach ([2, 3, 4] as $step) {
            $this->validateStep($step);
        }

        $this->step = 5;
    }

    public function hire(
        PersonService $persons,
        EmploymentService $employments,
        BankAccountService $banks,
        EnrolmentService $enrolments,
        TimeProfileService $timeProfiles,
        CompensationService $compensation,
    ): void {
        $this->authorize('employee.create');
        $this->domainError = '';

        $this->completeIdentify();
        if ($this->alreadyEmployedMessage !== '' || $this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->attendanceMode = AttendanceMode::PUNCH->value;
        $this->ensureDefaultLocation();
        if (trim($this->accountName) === '') {
            $this->accountName = $this->nameWithInitials;
        }

        $this->commitDraftEmergencyContact();

        foreach ([2, 3, 4] as $step) {
            $this->validateStep($step);
        }

        try {
            $employment = DB::transaction(function () use ($persons, $employments, $banks, $enrolments, $timeProfiles, $compensation) {
                $personData = $this->personData();

                if ($this->existingPersonId !== null) {
                    $person = $persons->update(Person::query()->findOrFail($this->existingPersonId), $personData);
                } else {
                    $person = $persons->create($personData + [
                        'nic' => trim($this->nic) !== '' ? trim($this->nic) : null,
                        'passport_no' => trim($this->passportNo) !== '' ? trim($this->passportNo) : null,
                    ]);
                }

                foreach ($this->filledEmergencyContacts() as $contact) {
                    $person->emergencyContacts()->create([
                        'name' => $contact['name'],
                        'relationship' => $contact['relationship'],
                        'phone' => $contact['phone'],
                        'address' => $contact['address'] !== '' ? $contact['address'] : null,
                    ]);
                }

                foreach ($this->dependents as $row) {
                    $person->dependents()->create([
                        'name' => $row['name'],
                        'relationship' => $row['relationship'],
                        'date_of_birth' => ($row['date_of_birth'] ?? '') !== '' ? $row['date_of_birth'] : null,
                    ]);
                }

                foreach ($this->qualifications as $row) {
                    $person->qualifications()->create([
                        'type' => $row['type'],
                        'institute' => $row['institute'],
                        'title' => $row['title'],
                        'year' => ($row['year'] ?? '') !== '' ? (int) $row['year'] : null,
                    ]);
                }

                foreach ($this->experiences as $row) {
                    $person->experience()->create([
                        'employer' => $row['employer'],
                        'job_title' => $row['job_title'],
                        'from_date' => $row['from_date'],
                        'to_date' => ($row['to_date'] ?? '') !== '' ? $row['to_date'] : null,
                    ]);
                }

                $company = Company::query()->findOrFail((int) $this->companyId);
                $employmentData = $this->employmentData();
                $assignment = $this->assignmentData();

                $employment = $this->mode === 'REJOIN'
                    ? $employments->rejoin($person, $company, $employmentData, $assignment)
                    : $employments->hire($person, $company, $employmentData, $assignment);

                $banks->set($employment, $this->bankData());

                $compensation->set($employment, $this->hireDate, $this->compensationData());

                foreach ($this->filledPayComponents() as $row) {
                    $compensation->addComponent($employment, $row['code'], $row['amount'], $this->hireDate);
                }

                $timeProfiles->set($employment, [
                    'effective_from' => $this->hireDate,
                    'shift_id' => (int) $this->shiftId,
                    'attendance_mode' => AttendanceMode::PUNCH->value,
                    'ot_mode' => $this->otMode,
                    'late_deduction' => $this->lateDeduction,
                    'evening_late' => $this->eveningLate,
                    'break_available' => $this->breakAvailable,
                ]);

                $deviceUserId = $this->deviceUserId === null || $this->deviceUserId === '' ? null : (int) $this->deviceUserId;
                if ($this->attendanceActive && trim($this->deviceGroup) !== '' && $deviceUserId !== null) {
                    $enrolments->enrol($employment, trim($this->deviceGroup), $deviceUserId, $this->hireDate);
                }

                return $employment;
            });
        } catch (DomainException|\InvalidArgumentException $e) {
            $this->failWith($e->getMessage());

            return;
        } catch (UniqueConstraintViolationException) {
            $this->failWith('This person already has an active employment.');

            return;
        }

        session()->flash('success', "Hired as {$employment->employee_no}.");
        $this->redirect(route('employees.show', $employment));
    }

    private function completeIdentify(): void
    {
        $this->companyId = CompanyContext::id();
        $permitted = CompanyContext::permittedIds();

        $this->validate([
            'companyId' => ['required', 'integer', Rule::in($permitted)],
            'nic' => ['required', 'string', 'max:20'],
            'passportNo' => ['nullable', 'string', 'max:20'],
        ], [
            'companyId.required' => 'Select a company in the header first.',
            'companyId.in' => 'Select a company in the header first.',
            'nic.required' => 'Enter the NIC number.',
        ]);

        $nic = trim($this->nic);

        $this->alreadyEmployedMessage = '';
        $this->alreadyEmployedId = null;
        $this->pastEmployments = [];

        try {
            $normalised = Nic::normalise($nic);
        } catch (InvalidNic $e) {
            $this->addError('nic', $e->getMessage());

            return;
        }

        $this->applyResolvedNic($normalised, advanceStep: true);
    }

    private function nicLooksComplete(string $raw): bool
    {
        return (bool) preg_match('/^(\d{9}[VX]|\d{10}[VX]|\d{12})$/i', $raw);
    }

    private function applyResolvedNic(string $normalised, bool $advanceStep): void
    {
        $this->alreadyEmployedMessage = '';
        $this->alreadyEmployedId = null;
        $this->pastEmployments = [];

        $person = app(PersonService::class)->findByNic($normalised);

        if ($person === null) {
            $this->startNewPerson($normalised);
            if ($advanceStep) {
                $this->step = 2;
            }

            return;
        }

        $active = Employment::query()
            ->with('company')
            ->where('person_id', $person->id)
            ->where('status', '!=', EmploymentStatus::EXITED)
            ->first();

        if ($active !== null) {
            $this->dateOfBirth = Nic::dateOfBirth($normalised)->toDateString();
            $this->gender = Nic::gender($normalised)->value;
            $this->identityLocked = true;
            $this->identityReady = false;
            $this->existingPersonId = null;
            $this->prefilledPersonId = null;
            $this->mode = 'HIRE';
            $this->alreadyEmployedId = $active->id;
            $this->alreadyEmployedMessage = "This person is already employed ({$active->employee_no}, {$active->company->name}).";

            return;
        }

        $this->applyExistingPerson($person, $advanceStep);
    }

    private function applyExistingPerson(Person $person, bool $advanceStep): void
    {
        $past = Employment::query()
            ->with('company')
            ->where('person_id', $person->id)
            ->orderByDesc('exit_date')
            ->get();

        $this->pastEmployments = $past->map(fn (Employment $e) => [
            'company' => $e->company->name,
            'employee_no' => $e->employee_no,
            'hire_date' => $e->hire_date->toDateString(),
            'exit_date' => $e->exit_date?->toDateString() ?? '',
            'exit_reason' => $e->exit_reason ? ucfirst(strtolower(str_replace('_', ' ', $e->exit_reason->value))) : '',
        ])->all();

        $this->mode = $past->contains(fn (Employment $e) => (int) $e->company_id === (int) $this->companyId) ? 'REJOIN' : 'HIRE';
        $this->existingPersonId = $person->id;
        $this->identityReady = true;

        if ($this->prefilledPersonId !== $person->id) {
            $this->fillFromPerson($person);
            $this->prefilledPersonId = $person->id;
        }

        if ($advanceStep) {
            $this->step = 2;
        }
    }

    private function startNewPerson(?string $normalisedNic): void
    {
        if ($this->prefilledPersonId !== null) {
            // The earlier lookup matched somebody else; their details must not stay in the form.
            $this->reset([
                'fullName', 'nameWithInitials', 'callingName', 'maritalStatus',
                'drivingLicenceNo', 'landlineNo', 'officeNo', 'region', 'arriveWorkFrom',
                'province', 'electorateDistrict', 'gnDivision', 'distanceKm',
                'mobile', 'email', 'addressLine1', 'city',
            ]);
            $this->nationality = 'Sri Lankan';
        }

        $this->existingPersonId = null;
        $this->prefilledPersonId = null;
        $this->mode = 'HIRE';
        $this->identityReady = true;

        if ($normalisedNic !== null) {
            $this->dateOfBirth = Nic::dateOfBirth($normalisedNic)->toDateString();
            $this->gender = Nic::gender($normalisedNic)->value;
            $this->identityLocked = true;
        } else {
            $this->identityLocked = false;
        }
    }

    private function fillFromPerson(Person $person): void
    {
        $person->load(['contacts', 'addresses']);

        $this->fullName = trim((string) ($person->full_name ?: implode(' ', array_filter([
            $person->first_name,
            $person->middle_name,
            $person->last_name,
        ]))));
        $this->nameWithInitials = $person->name_with_initials;
        $this->callingName = (string) $person->calling_name;
        $this->dateOfBirth = $person->date_of_birth->toDateString();
        $this->gender = $person->gender->value;
        $this->maritalStatus = $person->marital_status?->value ?? '';
        $this->nationality = (string) ($person->nationality ?: 'Sri Lankan');
        $this->drivingLicenceNo = (string) $person->driving_licence_no;
        $this->landlineNo = (string) $person->landline_no;
        $this->officeNo = (string) $person->office_no;
        $this->region = (string) $person->region;
        $this->arriveWorkFrom = $person->arrive_work_from?->value ?? '';
        $this->province = (string) $person->province;
        $this->electorateDistrict = (string) $person->electorate_district;
        $this->gnDivision = (string) $person->gn_division;
        $this->distanceKm = $person->distance_km !== null ? (string) $person->distance_km : '';
        $this->identityLocked = $person->nic !== null;

        $mobile = $person->contacts->where('type', ContactType::MOBILE)->sortByDesc('is_primary')->first();
        $email = $person->contacts->where('type', ContactType::EMAIL)->sortByDesc('is_primary')->first();
        $this->mobile = (string) $mobile?->value;
        $this->email = (string) $email?->value;

        $address = $person->addresses->first(fn ($a) => $a->type->value === 'PERMANENT');
        $this->addressLine1 = (string) $address?->line1;
        $this->city = (string) $address?->city;
    }

    private function completePersonal(): void
    {
        $this->validateStep(2);
        $this->attendanceMode = AttendanceMode::PUNCH->value;
        $this->ensureDefaultLocation();
        $this->step = 3;
    }

    private function completeEmployment(): void
    {
        $this->attendanceMode = AttendanceMode::PUNCH->value;
        $this->ensureDefaultLocation();
        $this->validateStep(3);
        $this->step = 4;

        if (trim($this->accountName) === '') {
            $this->accountName = $this->nameWithInitials;
        }
    }

    private function completeBank(): void
    {
        $this->validateStep(4);
        $this->step = 5;
    }

    /** Validates one step. A failure sends the wizard back to that step. */
    private function validateStep(int $step): void
    {
        try {
            if ($step === 4) {
                $this->normalizeMoneyFields();
            }

            $this->validate($this->rulesFor($step), $this->messagesFor($step));
            if ($step === 4) {
                $this->assertUniquePayComponentCodes();
                $this->assertFingerprintAvailable();
                $this->reformatMoneyFields();
            }
        } catch (ValidationException $e) {
            if ($step === 4) {
                $this->reformatMoneyFields();
            }
            $this->step = $step;

            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function rulesFor(int $step): array
    {
        return match ($step) {
            2 => array_merge([
                'fullName' => ['required', 'string', 'max:150'],
                'nameWithInitials' => ['required', 'string', 'max:150'],
                'callingName' => ['required', 'string', 'max:100'],
                'dateOfBirth' => ['required', 'date_format:Y-m-d'],
                'gender' => ['required', Rule::enum(Gender::class)],
                'maritalStatus' => ['required', Rule::enum(MaritalStatus::class)],
                'nationality' => ['required', 'string', 'max:50', Rule::in(self::NATIONALITIES)],
                'drivingLicenceNo' => ['nullable', 'string', 'max:50'],
                'landlineNo' => ['nullable', 'string', 'max:20', 'regex:'.self::PHONE_REGEX],
                'officeNo' => ['nullable', 'string', 'max:20', 'regex:'.self::PHONE_REGEX],
                'region' => ['required', 'string', 'max:50', Rule::in(Region::activeNames())],
                'arriveWorkFrom' => ['required', Rule::enum(ArriveWorkFrom::class)],
                'province' => ['required', 'string', 'max:50', Rule::in(SriLankaGeo::provinces())],
                'electorateDistrict' => ['required', 'string', 'max:50', Rule::in(SriLankaGeo::districts())],
                'gnDivision' => $this->gnDivisionRules(),
                'distanceKm' => ['required', 'numeric', 'min:0'],
                'mobile' => ['required', 'string', 'regex:'.self::PHONE_REGEX],
                'email' => ['nullable', 'email', 'max:150'],
                'addressLine1' => ['required', 'string', 'max:150'],
                'city' => ['required', 'string', 'max:80'],
                'emergencyContacts' => ['required', 'array', 'min:1'],
            ], $this->emergencyContactRules()),
            3 => [
                'type' => ['required', Rule::enum(EmploymentType::class)->only(EmploymentType::hireOptions())],
                'hireDate' => ['required', 'date_format:Y-m-d'],
                'appointmentDate' => ['required', 'date_format:Y-m-d'],
                'confirmationDueDate' => ['nullable', 'date_format:Y-m-d'],
                'hrmisActive' => ['boolean'],
                'attendanceActive' => ['boolean'],
                'payrollActive' => ['boolean'],
                'employeeCategoryId' => [
                    'required',
                    'integer',
                    Rule::exists('employee_categories', 'id')->where('is_active', true),
                ],
                'staffWorkCategoryId' => [
                    'nullable',
                    'integer',
                    Rule::exists('staff_work_categories', 'id')->where('is_active', true),
                ],
                'departmentId' => [
                    'required',
                    'integer',
                    Rule::exists('org_units', 'id')
                        ->where('company_id', (int) $this->companyId)
                        ->where('type', 'DEPARTMENT')
                        ->where('is_active', true),
                ],
                'sectionId' => [
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $departmentId = $this->departmentId === null || $this->departmentId === '' ? null : (int) $this->departmentId;
                        if ($departmentId === null) {
                            return;
                        }

                        $companyId = (int) $this->companyId;
                        $sections = OrgUnitOptions::sections($departmentId, $companyId);
                        if ($sections === []) {
                            return;
                        }

                        if ($value === null || $value === '') {
                            $fail('Select the section.');

                            return;
                        }

                        $allowed = array_column($sections, 'id');
                        if (! in_array((int) $value, $allowed, true)) {
                            $fail('Select a section under the department.');
                        }
                    },
                ],
                'subsectionId' => [
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $sectionId = $this->sectionId === null || $this->sectionId === '' ? null : (int) $this->sectionId;
                        if ($sectionId === null) {
                            return;
                        }

                        $companyId = (int) $this->companyId;
                        $subsections = OrgUnitOptions::subsections($sectionId, $companyId);
                        if ($subsections === []) {
                            return;
                        }

                        if ($value === null || $value === '') {
                            $fail('Select the subsection.');

                            return;
                        }

                        $allowed = array_column($subsections, 'id');
                        if (! in_array((int) $value, $allowed, true)) {
                            $fail('Select a subsection under the section.');
                        }
                    },
                ],
                'orgUnitId' => [
                    'required',
                    'integer',
                    Rule::exists('org_units', 'id')->where('company_id', (int) $this->companyId)->where('is_active', true),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $departmentId = $this->departmentId === null || $this->departmentId === '' ? null : (int) $this->departmentId;
                        $orgUnitId = (int) $value;
                        if ($departmentId === null) {
                            return;
                        }

                        $companyId = (int) $this->companyId;
                        $sections = OrgUnitOptions::sections($departmentId, $companyId);
                        if ($sections === []) {
                            if ($orgUnitId !== $departmentId) {
                                $fail('Select the department when it has no sections.');
                            }

                            return;
                        }

                        $sectionId = $this->sectionId === null || $this->sectionId === '' ? null : (int) $this->sectionId;
                        if ($sectionId === null) {
                            $fail('Select the section.');

                            return;
                        }

                        $subsections = OrgUnitOptions::subsections($sectionId, $companyId);
                        if ($subsections === []) {
                            if ($orgUnitId !== $sectionId) {
                                $fail('Select the section under the department.');
                            }

                            return;
                        }

                        $subsectionId = $this->subsectionId === null || $this->subsectionId === '' ? null : (int) $this->subsectionId;
                        if ($subsectionId === null || $orgUnitId !== $subsectionId) {
                            $fail('Select the subsection under the section.');
                        }
                    },
                ],
                'designationId' => $this->type === EmploymentType::INTERN->value
                    ? ['nullable', 'integer', Rule::exists('designations', 'id')]
                    : ['required', 'integer', Rule::exists('designations', 'id')],
                'locationId' => ['required', 'integer', Rule::exists('locations', 'id')],
                'shiftId' => ['required', 'integer', Rule::exists('shifts', 'id')->where('is_active', true)],
                'otMode' => ['required', 'in:NONE,MORNING,EVENING,BOTH'],
                'lateDeduction' => ['required', 'in:YES,NO'],
                'eveningLate' => ['required', 'in:YES,NO'],
                'breakAvailable' => ['required', 'in:DEFAULT,YES,NO'],
            ],
            4 => [
                'basicSalary' => ['required', 'string', 'max:25'],
                'otRateMode' => ['required', Rule::enum(OtRateMode::class)],
                'otRate' => [
                    $this->otRateMode === OtRateMode::FIXED->value ? 'required' : 'nullable',
                    'string',
                    'max:25',
                ],
                'superOtRate' => ['nullable', 'string', 'max:25'],
                'attendanceTierCode' => ['nullable', 'string', 'max:10'],
                'isCash' => ['boolean'],
                'bankId' => [$this->isCash ? 'nullable' : 'required', 'integer'],
                'bankBranchId' => [$this->isCash ? 'nullable' : 'required', 'integer'],
                'accountNo' => [$this->isCash ? 'nullable' : 'required', 'string', 'max:30'],
                'accountName' => ['nullable', 'string', 'max:150'],
                'deviceGroup' => [
                    'nullable',
                    'string',
                    'max:20',
                    'required_with:deviceUserId',
                    Rule::exists('device_groups', 'code')->where('is_active', true),
                ],
                'deviceUserId' => [
                    'nullable',
                    'integer',
                    'min:1',
                ],
                'hostelAvailable' => ['boolean'],
                'foodBreakfast' => ['boolean'],
                'foodLunch' => ['boolean'],
                'foodDinner' => ['boolean'],
                'hostelPaidAmount' => $this->hostelAvailable
                    ? ['required', 'string']
                    : ['nullable', 'string', 'max:25'],
                'breakfastAmount' => $this->foodBreakfast
                    ? ['required', 'string']
                    : ['nullable', 'string', 'max:25'],
                'lunchAmount' => $this->foodLunch
                    ? ['required', 'string']
                    : ['nullable', 'string', 'max:25'],
                'dinnerAmount' => $this->foodDinner
                    ? ['required', 'string']
                    : ['nullable', 'string', 'max:25'],
            ] + $this->payComponentRules(),
            default => [],
        };
    }

    /** @return array<string, string> */
    private function messagesFor(int $step): array
    {
        return match ($step) {
            2 => [
                'mobile.regex' => 'Enter a valid 10-digit phone number starting with 0.',
                'landlineNo.regex' => 'Enter a valid 10-digit phone number starting with 0.',
                'officeNo.regex' => 'Enter a valid 10-digit phone number starting with 0.',
                'callingName.required' => 'Enter the calling name.',
                'maritalStatus.required' => 'Select the marital status.',
                'nationality.required' => 'Select the nationality.',
                'region.required' => 'Select the region.',
                'arriveWorkFrom.required' => 'Select where the employee arrives to work from.',
                'province.required' => 'Select the province.',
                'electorateDistrict.required' => 'Select the district.',
                'gnDivision.required' => 'Enter or select the GN division.',
                'distanceKm.required' => 'Enter the distance in kilometres.',
                'distanceKm.numeric' => 'Enter a valid distance.',
                'distanceKm.min' => 'Distance cannot be negative.',
                'emergencyContacts.required' => 'Add at least one emergency contact.',
                'emergencyContacts.min' => 'Add at least one emergency contact.',
                'emergencyContacts.*.name.required' => 'Enter the emergency contact name.',
                'emergencyContacts.*.relationship.required' => 'Select the emergency contact relationship.',
                'emergencyContacts.*.phone.required' => 'Enter the emergency contact phone.',
                'emergencyContacts.*.phone.regex' => 'Enter a valid 10-digit phone number starting with 0.',
            ],
            3 => [
                'employeeCategoryId.required' => 'Select the employee category.',
                'departmentId.required' => 'Select the department.',
                'orgUnitId.required' => 'Select the section or subsection.',
                'sectionId.required' => 'Select the section.',
                'subsectionId.required' => 'Select the subsection.',
            ],
            4 => [
                'deviceGroup.exists' => 'Select an active device group.',
                'basicSalary.required' => 'Enter the basic salary.',
                'otRate.required' => 'Enter the fixed OT rate.',
                'deviceGroup.required_with' => 'Select the device group as well.',
                'earningComponents.*.code.required' => 'Select the earning and amount together.',
                'earningComponents.*.code.in' => 'Select a valid earning component.',
                'earningComponents.*.amount.required' => 'Select the earning and amount together.',
                'earningComponents.*.amount.numeric' => 'Enter a valid amount.',
                'earningComponents.*.amount.gt' => 'Amount must be greater than zero.',
                'deductionComponents.*.code.required' => 'Select the deduction and amount together.',
                'deductionComponents.*.code.in' => 'Select a valid deduction component.',
                'deductionComponents.*.amount.required' => 'Select the deduction and amount together.',
                'deductionComponents.*.amount.numeric' => 'Enter a valid amount.',
                'deductionComponents.*.amount.gt' => 'Amount must be greater than zero.',
                'hostelPaidAmount.required' => 'No hostel pay rate is set for this company. Add one under Payroll → Pay rates.',
                'breakfastAmount.required' => 'No breakfast pay rate is set for this company. Add one under Payroll → Pay rates.',
                'lunchAmount.required' => 'No lunch pay rate is set for this company. Add one under Payroll → Pay rates.',
                'dinnerAmount.required' => 'No dinner pay rate is set for this company. Add one under Payroll → Pay rates.',
            ],
            default => [],
        };
    }

    /** @return list<mixed> */
    private function gnDivisionRules(): array
    {
        $rules = ['required', 'string', 'max:100'];
        $suggestions = GnDivision::namesForDistrictName($this->electorateDistrict);
        if ($suggestions !== []) {
            $rules[] = Rule::in($suggestions);
        }

        return $rules;
    }

    /** @return array<string, list<mixed>> */
    private function emergencyContactRules(): array
    {
        $relationshipNames = Relationship::activeNames();
        $rules = [];

        foreach (array_keys($this->emergencyContacts) as $index) {
            $rules["emergencyContacts.{$index}.name"] = ['required', 'string', 'max:150'];
            $rules["emergencyContacts.{$index}.relationship"] = ['required', 'string', 'max:50', Rule::in($relationshipNames)];
            $rules["emergencyContacts.{$index}.phone"] = ['required', 'string', 'max:20', 'regex:'.self::PHONE_REGEX];
            $rules["emergencyContacts.{$index}.address"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    /** @return array<string, list<mixed>> */
    private function payComponentRules(): array
    {
        return $this->payComponentListRules('earningComponents', $this->earningComponents, ComponentKind::EARNING)
            + $this->payComponentListRules('deductionComponents', $this->deductionComponents, ComponentKind::DEDUCTION);
    }

    /**
     * @param  list<array{code: string, amount: string}>  $rows
     * @return array<string, list<mixed>>
     */
    private function payComponentListRules(string $field, array $rows, ComponentKind $kind): array
    {
        $attachable = $this->attachablePayComponentCodes($kind);
        $rules = [];

        foreach ($rows as $index => $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $amount = trim((string) ($row['amount'] ?? ''));

            if ($code === '' && $amount === '') {
                $rules["{$field}.{$index}.code"] = ['nullable', 'string'];
                $rules["{$field}.{$index}.amount"] = ['nullable', 'string'];

                continue;
            }

            $rules["{$field}.{$index}.code"] = [
                'required',
                'string',
                Rule::in($attachable),
            ];
            $rules["{$field}.{$index}.amount"] = [
                'required',
                'numeric',
                'gt:0',
            ];
        }

        return $rules;
    }

    private function assertUniquePayComponentCodes(): void
    {
        $seen = [];

        foreach (['earningComponents' => $this->earningComponents, 'deductionComponents' => $this->deductionComponents] as $field => $rows) {
            foreach ($rows as $index => $row) {
                $code = trim((string) ($row['code'] ?? ''));
                if ($code === '') {
                    continue;
                }

                if (isset($seen[$code])) {
                    throw ValidationException::withMessages([
                        "{$field}.{$index}.code" => 'Each pay component can only be added once.',
                    ]);
                }

                $seen[$code] = true;
            }
        }

        foreach ([
            'HOSTEL' => ['hostelAvailable', 'hostelPaidAmount', 'Hostel'],
            'BREAKFAST' => ['foodBreakfast', 'breakfastAmount', 'Breakfast'],
            'LUNCH' => ['foodLunch', 'lunchAmount', 'Lunch'],
            'DINNER' => ['foodDinner', 'dinnerAmount', 'Dinner'],
        ] as $code => [$flag, $amountField, $label]) {
            if ($this->{$flag} && isset($seen[$code])) {
                throw ValidationException::withMessages([
                    $amountField => $label.' is already selected as a deduction. Remove it there or clear the '.$label.' option.',
                ]);
            }
        }
    }

    /** @return list<string> */
    private function attachablePayComponentCodes(?ComponentKind $kind = null): array
    {
        return PayComponent::query()
            ->where('is_active', true)
            ->whereIn('method', [
                CalcMethod::FIXED->value,
                CalcMethod::PROPORTIONAL->value,
                CalcMethod::QUANTITY_RATE->value,
                CalcMethod::NIGHT_UNITS->value,
            ])
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind->value))
            ->orderBy('display_order')
            ->orderBy('code')
            ->pluck('code')
            ->all();
    }

    /** @return array<string, mixed> */
    private function personData(): array
    {
        [$firstName, $lastName] = $this->splitFullName($this->fullName);

        $data = [
            'title' => null,
            'full_name' => trim($this->fullName),
            'first_name' => $firstName,
            'middle_name' => null,
            'last_name' => $lastName,
            'name_with_initials' => $this->nameWithInitials,
            'calling_name' => $this->callingName,
            'date_of_birth' => $this->dateOfBirth,
            'gender' => $this->gender,
            'marital_status' => $this->maritalStatus,
            'nationality' => $this->nationality,
            'driving_licence_no' => $this->drivingLicenceNo !== '' ? $this->drivingLicenceNo : null,
            'landline_no' => $this->landlineNo !== '' ? $this->landlineNo : null,
            'office_no' => $this->officeNo !== '' ? $this->officeNo : null,
            'region' => $this->region,
            'arrive_work_from' => $this->arriveWorkFrom,
            'province' => $this->province,
            'electorate' => null,
            'polling_division' => null,
            'gn_division' => $this->gnDivision,
            'electorate_district' => $this->electorateDistrict,
            'distance_km' => $this->distanceKm !== '' ? $this->distanceKm : null,
        ];

        $data['addresses'] = [[
            'type' => 'PERMANENT',
            'line1' => $this->addressLine1,
            'line2' => null,
            'city' => $this->city,
            'district' => null,
            'postal_code' => null,
        ]];

        $contacts = [];
        $known = $this->existingPersonId !== null
            ? Person::query()->findOrFail($this->existingPersonId)->contacts()->get()
            : collect();

        $wanted = [[ContactType::MOBILE, trim($this->mobile), true]];
        if (trim($this->email) !== '') {
            $wanted[] = [ContactType::EMAIL, trim($this->email), true];
        }

        foreach ($wanted as [$type, $value, $primary]) {
            $exists = $known->contains(fn ($c) => $c->type === $type && $c->value === $value);
            if (! $exists) {
                $contacts[] = ['type' => $type->value, 'value' => $value, 'is_primary' => $primary];
            }
        }

        if ($contacts !== []) {
            $data['contacts'] = $contacts;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function employmentData(): array
    {
        return [
            'type' => $this->type,
            'hire_date' => $this->hireDate,
            'appointment_date' => $this->appointmentDate !== '' ? $this->appointmentDate : $this->hireDate,
            'epf_liable' => ! $this->isInternForEpf(),
            'epf_no' => null,
            'hrmis_active' => $this->hrmisActive,
            'attendance_active' => $this->attendanceActive,
            'payroll_active' => $this->payrollActive,
            'hostel_available' => $this->hostelAvailable,
            'food_breakfast' => $this->foodBreakfast,
            'food_lunch' => $this->foodLunch,
            'food_dinner' => $this->foodDinner,
            'confirmation_due_date' => $this->type === EmploymentType::PROBATION->value && $this->confirmationDueDate !== ''
                ? $this->confirmationDueDate
                : null,
            'employee_category_id' => $this->employeeCategoryId === null || $this->employeeCategoryId === ''
                ? null
                : (int) $this->employeeCategoryId,
            'staff_work_category_id' => $this->staffWorkCategoryId === null || $this->staffWorkCategoryId === ''
                ? null
                : (int) $this->staffWorkCategoryId,
        ];
    }

    /** @return array<string, int|null> */
    private function assignmentData(): array
    {
        return [
            'org_unit_id' => (int) $this->orgUnitId,
            'designation_id' => $this->designationId === null || $this->designationId === ''
                ? null
                : (int) $this->designationId,
            'location_id' => (int) $this->locationId,
            'manager_employment_id' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function bankData(): array
    {
        if ($this->isCash) {
            return ['effective_from' => $this->hireDate, 'is_cash' => true];
        }

        return [
            'effective_from' => $this->hireDate,
            'is_cash' => false,
            'bank_id' => (int) $this->bankId,
            'bank_branch_id' => (int) $this->bankBranchId,
            'account_no' => $this->accountNo,
            'account_name' => trim($this->accountName) !== '' ? $this->accountName : $this->nameWithInitials,
        ];
    }

    /** @return array<string, mixed> */
    private function compensationData(): array
    {
        $this->normalizeMoneyFields();

        return [
            'basic_salary' => $this->type === EmploymentType::INTERN->value ? '0.00' : $this->plainMoney($this->basicSalary),
            'ot_rate_mode' => $this->otRateMode,
            'ot_rate' => $this->plainMoney($this->otRate) !== '' ? $this->plainMoney($this->otRate) : null,
            'super_ot_rate' => $this->plainMoney($this->superOtRate) !== '' ? $this->plainMoney($this->superOtRate) : null,
            'attendance_tier_code' => trim($this->attendanceTierCode) !== '' ? trim($this->attendanceTierCode) : null,
            'change_reason' => 'Hire',
        ];
    }

    private function assertFingerprintAvailable(): void
    {
        if (! $this->attendanceActive) {
            return;
        }

        $group = trim($this->deviceGroup);
        $deviceUserId = $this->deviceUserId === null || $this->deviceUserId === '' ? null : (int) $this->deviceUserId;
        if ($group === '' || $deviceUserId === null) {
            return;
        }

        try {
            app(EnrolmentService::class)->assertAvailable($group, $deviceUserId, $this->hireDate);
        } catch (DeviceUserIdInUse $e) {
            throw ValidationException::withMessages([
                'deviceUserId' => $e->getMessage(),
            ]);
        }
    }

    private function normalizeMoneyFields(): void
    {
        $this->basicSalary = $this->plainMoney($this->basicSalary);
        $this->otRate = $this->plainMoney($this->otRate);
        $this->superOtRate = $this->plainMoney($this->superOtRate);
        $this->hostelPaidAmount = $this->plainMoney($this->hostelPaidAmount);
        $this->earningComponents = $this->plainMoneyRows($this->earningComponents);
        $this->deductionComponents = $this->plainMoneyRows($this->deductionComponents);
    }

    private function reformatMoneyFields(): void
    {
        $this->basicSalary = $this->formatMoneyDisplay($this->basicSalary);
        $this->otRate = $this->formatMoneyDisplay($this->otRate);
        $this->superOtRate = $this->formatMoneyDisplay($this->superOtRate);
        $this->hostelPaidAmount = $this->formatMoneyDisplay($this->hostelPaidAmount);
        $this->earningComponents = $this->formatMoneyRows($this->earningComponents);
        $this->deductionComponents = $this->formatMoneyRows($this->deductionComponents);
    }

    private function plainMoney(string $value): string
    {
        return str_replace(',', '', trim($value));
    }

    /** Fixed two-decimal display for review / after validate. */
    private function formatMoneyDisplay(string $value): string
    {
        $plain = $this->plainMoney($value);
        if ($plain === '' || ! is_numeric($plain)) {
            return $plain;
        }

        return number_format((float) $plain, 2, '.', ',');
    }

    /** Thousand commas while typing; keeps a trailing decimal point and up to two fraction digits. */
    private function formatMoneyLive(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        $plain = $this->plainMoney($trimmed);
        if ($plain === '.') {
            return '0.';
        }

        if (! preg_match('/^\d*\.?\d{0,2}$/', $plain)) {
            $plain = preg_replace('/[^\d.]/', '', $plain) ?? '';
            $parts = explode('.', $plain, 2);
            $plain = $parts[0];
            if (isset($parts[1])) {
                $plain .= '.'.substr($parts[1], 0, 2);
            }
        }

        if ($plain === '' || $plain === '.') {
            return $plain === '.' ? '0.' : '';
        }

        $hasDot = str_contains($plain, '.');
        [$whole, $fraction] = array_pad(explode('.', $plain, 2), 2, null);
        $wholeDigits = preg_replace('/\D/', '', (string) $whole) ?? '';
        if ($wholeDigits === '') {
            $wholeDigits = '0';
        }

        $formatted = number_format((int) $wholeDigits, 0, '.', ',');
        if ($hasDot) {
            $formatted .= '.'.substr((string) ($fraction ?? ''), 0, 2);
        }

        return $formatted;
    }

    /**
     * @param  list<array{code: string, amount: string}>  $rows
     * @return list<array{code: string, amount: string}>
     */
    private function plainMoneyRows(array $rows): array
    {
        return array_map(function (array $row) {
            $row['amount'] = $this->plainMoney((string) ($row['amount'] ?? ''));

            return $row;
        }, $rows);
    }

    /**
     * @param  list<array{code: string, amount: string}>  $rows
     * @return list<array{code: string, amount: string}>
     */
    private function formatMoneyRows(array $rows): array
    {
        return array_map(function (array $row) {
            $row['amount'] = $this->formatMoneyDisplay((string) ($row['amount'] ?? ''));

            return $row;
        }, $rows);
    }

    private function setConfirmationDueDate(): void
    {
        if ($this->type !== EmploymentType::PROBATION->value) {
            $this->confirmationDueDate = '';

            return;
        }

        try {
            $this->confirmationDueDate = CarbonImmutable::createFromFormat('Y-m-d', $this->hireDate)->addMonths(6)->toDateString();
        } catch (\Throwable) {
            $this->confirmationDueDate = '';
        }
    }

    /** Shows a service error at the top of the review step, and on the field when it is obvious. */
    private function failWith(string $message): void
    {
        $this->domainError = $message;
        $this->step = 5;

        $field = match (true) {
            str_contains($message, 'Device user ID') => 'deviceUserId',
            str_contains($message, 'Hire date') => 'hireDate',
            str_contains($message, 'Basic salary') || str_contains($message, 'intern must have a basic salary') => 'basicSalary',
            str_contains($message, 'Super OT rate') => 'superOtRate',
            str_contains($message, 'OT rate') => 'otRate',
            str_contains($message, 'attendance tier') => 'attendanceTierCode',
            default => null,
        };

        if ($field !== null) {
            $this->addError($field, $message);
        }
    }

    public function render(): View
    {
        $layout = [
            'moduleName' => 'Employees',
            'title' => 'Add employee',
            'moduleNav' => EmployeesNav::items('hire'),
        ];

        if ($this->step === 5) {
            return view('corehr::livewire.hire-wizard', [
                'formLocked' => $this->formIsLocked(),
                'personLocked' => $this->personDetailsAreLocked(),
                'review' => $this->reviewData(),
            ])->layout('components.layouts.module', $layout);
        }

        $companyId = $this->companyId === null || $this->companyId === '' ? null : (int) $this->companyId;
        [$earnings, $deductions] = $this->attachablePayComponentsByKind();
        $salaryPanel = $this->salaryPanel();

        return view('corehr::livewire.hire-wizard', [
            ...$this->assignmentOptions($companyId),
            ...$this->bankOptions(),
            'types' => EmploymentType::hireOptions(),
            'genders' => Gender::cases(),
            'maritalStatuses' => MaritalStatus::cases(),
            'nationalities' => self::NATIONALITIES,
            'provinces' => SriLankaGeo::provinces(),
            'electorateDistricts' => $this->province !== ''
                ? SriLankaGeo::districtsForProvince($this->province)
                : SriLankaGeo::districts(),
            'gnDivisionSuggestions' => GnDivision::namesForDistrictName($this->electorateDistrict),
            'relationships' => once(fn () => Relationship::activeNames()),
            'regions' => once(fn () => Region::activeNames()),
            'arriveWorkFromOptions' => ArriveWorkFrom::cases(),
            'employeeCategories' => once(fn () => EmployeeCategory::query()->where('is_active', true)->orderBy('level')->orderBy('name')->get(['id', 'name', 'code'])),
            'staffWorkCategories' => once(fn () => StaffWorkCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code'])),
            'shifts' => once(fn () => Shift::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])),
            'otModes' => OtMode::cases(),
            'categoryTimeStatus' => $this->categoryTimeStatus(),
            'otRateModes' => OtRateMode::cases(),
            'departments' => $companyId === null ? [] : OrgUnitOptions::departments($companyId),
            'sectionOptions' => $companyId === null || $this->departmentId === null || $this->departmentId === ''
                ? []
                : OrgUnitOptions::sections((int) $this->departmentId, $companyId),
            'subsectionOptions' => $companyId === null || $this->sectionId === null || $this->sectionId === ''
                ? []
                : OrgUnitOptions::subsections((int) $this->sectionId, $companyId),
            'attendanceTiers' => $this->attendanceTierOptions(),
            'attachableEarningComponents' => $earnings,
            'attachableDeductionComponents' => $deductions,
            'payComponentOptions' => $earnings
                ->map(fn (PayComponent $c) => ['id' => $c->code, 'label' => $c->name])
                ->concat($deductions->map(fn (PayComponent $c) => [
                    'id' => $c->code,
                    'label' => $c->code.' — '.$c->name,
                ]))
                ->values()
                ->all(),
            'salarySummaryRows' => $salaryPanel['rows'],
            'deviceGroups' => once(fn () => DeviceGroup::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn (DeviceGroup $group) => [
                    'id' => $group->code,
                    'label' => $group->code.' — '.$group->name,
                ])
                ->values()
                ->all()),
            'employeeNoPreview' => $this->employeeNoPreview(),
            'epfNoPreview' => $this->epfNoPreview(),
            'totalSalaryPreview' => $salaryPanel['total'],
            'isInternForEpf' => $this->isInternForEpf(),
            'plannedResignDate' => $this->plannedResignDate(),
            'formLocked' => $this->formIsLocked(),
            'personLocked' => $this->personDetailsAreLocked(),
            'review' => [],
        ])->layout('components.layouts.module', $layout);
    }

    public function employeeNoPreview(): string
    {
        $company = $this->selectedCompany();
        if ($company === null) {
            return '—';
        }

        return app(EmployeeNumberGenerator::class)->peek($company);
    }

    /** Basic salary plus earnings and attendance tier base amount. */
    public function totalSalaryPreview(): string
    {
        return $this->salaryPanel()['total'];
    }

    /**
     * Salary summary rows + total in one pass (one tier lookup, one component-name query).
     *
     * @return array{rows: list<array{label: string, amount: string, removable: bool, kind: string|null, index: int|null}>, total: string}
     */
    private function salaryPanel(): array
    {
        $rows = [];
        $total = '0.00';

        $basic = $this->plainMoney($this->basicSalary);
        if ($basic !== '' && is_numeric($basic)) {
            $total = bcadd($total, $basic, 2);
        }
        $rows[] = [
            'label' => 'Basic Salary',
            'amount' => $basic !== '' && is_numeric($basic) ? $this->formatMoneyDisplay($basic) : '0.00',
            'removable' => false,
            'kind' => null,
            'index' => null,
        ];

        $otPlain = $this->plainMoney($this->otRate);
        $rows[] = [
            'label' => 'OT Rate',
            'amount' => $this->otRateMode === OtRateMode::FIXED->value && $otPlain !== '' && is_numeric($otPlain)
                ? $this->formatMoneyDisplay($otPlain)
                : ($this->otRateMode === OtRateMode::CALCULATED->value ? 'Calculated' : '0.00'),
            'removable' => false,
            'kind' => null,
            'index' => null,
        ];

        $superOtPlain = $this->plainMoney($this->superOtRate);
        $rows[] = [
            'label' => 'Super OT Rate',
            'amount' => $superOtPlain !== '' && is_numeric($superOtPlain)
                ? $this->formatMoneyDisplay($superOtPlain)
                : '0.00',
            'removable' => false,
            'kind' => null,
            'index' => null,
        ];

        $tierAmountPlain = $this->attendanceTierBaseAmount();
        $rows[] = [
            'label' => 'Attendance Allowance',
            'amount' => $this->formatMoneyDisplay($tierAmountPlain),
            'removable' => false,
            'kind' => null,
            'index' => null,
        ];
        $total = bcadd($total, $tierAmountPlain, 2);

        $codes = collect($this->earningComponents)->pluck('code')
            ->merge(collect($this->deductionComponents)->pluck('code'))
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $names = $codes === []
            ? collect()
            : PayComponent::query()->whereIn('code', $codes)->pluck('name', 'code');

        foreach ($this->earningComponents as $index => $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $amount = $this->plainMoney((string) ($row['amount'] ?? ''));
            if ($amount !== '' && is_numeric($amount)) {
                $total = bcadd($total, $amount, 2);
            }
            $rows[] = [
                'label' => (string) ($names[$code] ?? $code),
                'amount' => $amount !== '' && is_numeric($amount) ? $this->formatMoneyDisplay($amount) : '0.00',
                'removable' => ! in_array($code, ['PERF', 'TRAVEL'], true),
                'kind' => 'earning',
                'index' => $index,
            ];
        }

        foreach ($this->deductionComponents as $index => $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $amount = $this->plainMoney((string) ($row['amount'] ?? ''));
            $rows[] = [
                'label' => (string) ($names[$code] ?? $code),
                'amount' => $amount !== '' && is_numeric($amount) ? $this->formatMoneyDisplay($amount) : '0.00',
                'removable' => true,
                'kind' => 'deduction',
                'index' => $index,
            ];
        }

        return [
            'rows' => $rows,
            'total' => $this->formatMoneyDisplay($total),
        ];
    }

    /** @return list<array{code: string, label: string}> */
    private function attendanceTierOptions(): array
    {
        $on = $this->hireDate !== '' ? $this->hireDate : CarbonImmutable::now(config('app.timezone'))->toDateString();

        return once(function () use ($on) {
            return AttendanceAllowanceTier::query()
                ->whereDate('effective_from', '<=', $on)
                ->where(function ($q) use ($on) {
                    $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on);
                })
                ->orderBy('code')
                ->orderByDesc('effective_from')
                ->get(['code', 'base_amount', 'effective_from'])
                ->unique('code')
                ->values()
                ->map(fn (AttendanceAllowanceTier $tier) => [
                    'code' => $tier->code,
                    'label' => $tier->code.' — '.number_format((float) $tier->base_amount, 0, '.', ','),
                    'base_amount' => (string) $tier->base_amount,
                ])
                ->all();
        });
    }

    private function attendanceTierBaseAmount(): string
    {
        $tierCode = trim($this->attendanceTierCode);
        if ($tierCode === '') {
            return '0.00';
        }

        foreach ($this->attendanceTierOptions() as $tier) {
            if ($tier['code'] === $tierCode && is_numeric($tier['base_amount'] ?? null)) {
                return number_format((float) $tier['base_amount'], 2, '.', '');
            }
        }

        return '0.00';
    }

    private function selectedCompany(): ?Company
    {
        if ($this->companyId === null || $this->companyId === '') {
            return null;
        }

        $companyId = (int) $this->companyId;

        return once(fn () => Company::query()->find($companyId));
    }

    public function epfNoPreview(): string
    {
        if ($this->isInternForEpf()) {
            return '0';
        }

        $company = $this->selectedCompany();
        if ($company === null) {
            return '—';
        }

        return app(EpfNumberGenerator::class)->peek($company);
    }

    public function plannedResignDate(): string
    {
        if ($this->dateOfBirth === '') {
            return '—';
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $this->dateOfBirth)
                ->addYears(60)
                ->toDateString();
        } catch (\Throwable) {
            return '—';
        }
    }

    /** @return array{0: string, 1: string} */
    private function splitFullName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return ['', ''];
        }

        if (count($parts) === 1) {
            return [$parts[0], $parts[0]];
        }

        return [$parts[0], implode(' ', array_slice($parts, 1))];
    }

    private function initialsFromFullName(string $fullName): string
    {
        $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return '';
        }

        if (count($parts) === 1) {
            return $parts[0];
        }

        $last = array_pop($parts);
        $initials = [];
        foreach ($parts as $part) {
            $initials[] = mb_strtoupper(mb_substr($part, 0, 1)).'.';
        }

        return implode(' ', $initials).' '.$last;
    }

    private function ensureDefaultLocation(): void
    {
        if ($this->locationId === null || $this->locationId === '') {
            $this->locationId = Location::query()->where('is_active', true)->orderBy('name')->value('id');
        }
    }

    /**
     * Review sections mirror the hire form sheet titles and field order.
     *
     * @return array<string, array<string, string>>
     */
    private function reviewData(): array
    {
        $dash = fn (string $value) => trim($value) !== '' ? trim($value) : '—';
        $names = $this->reviewLookupNames();

        return [
            'Identity' => [
                'Company' => $names['company'],
                'Mode' => $this->mode === 'REJOIN' ? 'Rejoin' : 'New hire',
                'NIC' => $dash($this->nic),
                'Passport no.' => $dash($this->passportNo),
            ],
            'Personal details' => [
                'Full name' => $dash($this->fullName),
                'Name with initials' => $dash($this->nameWithInitials),
                'Calling name' => $dash($this->callingName),
                'Date of birth' => $dash($this->dateOfBirth),
                'Planned resign date' => $this->plannedResignDate(),
                'Gender' => $this->gender !== '' ? ucfirst(strtolower($this->gender)) : '—',
                'Marital status' => $this->maritalStatus !== ''
                    ? ucfirst(strtolower($this->maritalStatus))
                    : '—',
                'Nationality' => $dash($this->nationality),
                'Driving licence no.' => $dash($this->drivingLicenceNo),
                'Landline no.' => $dash($this->landlineNo),
                'Office no.' => $dash($this->officeNo),
                'Region' => $dash($this->region),
                'Arrive work from' => $this->arriveWorkFrom !== ''
                    ? (ArriveWorkFrom::tryFrom($this->arriveWorkFrom)?->label() ?? $this->arriveWorkFrom)
                    : '—',
                'Mobile' => $dash($this->mobile),
                'Email' => $dash($this->email),
                'Permanent address' => $dash(implode(', ', array_filter([$this->addressLine1, $this->city]))),
                'Province' => $dash($this->province),
                'Electorate district' => $dash($this->electorateDistrict),
                'GN division' => $dash($this->gnDivision),
                'Distance (km)' => $dash($this->distanceKm),
            ],
            'Employment details' => [
                'Employee no.' => $this->employeeNoPreview(),
                'Type' => $this->type !== '' ? ucfirst(strtolower($this->type)) : '—',
                'Hire date' => $dash($this->hireDate),
                'Date of appointment' => $dash($this->appointmentDate),
                'Confirmation due' => $dash($this->confirmationDueDate),
                'EPF' => $this->employmentData()['epf_liable'] ? 'Liable · '.$this->epfNoPreview() : 'Not liable',
                'HRMIS active' => $this->hrmisActive ? 'Yes' : 'No',
                'Attendance active' => $this->attendanceActive ? 'Yes' : 'No',
                'Payroll active' => $this->payrollActive ? 'Yes' : 'No',
                'Employee category' => $names['employee_category'],
                'Employment Regulations' => $names['staff_work_category'],
                'Department' => $names['department'],
                'Section' => $names['section'],
                'Subsection' => $names['subsection'],
                'Designation' => $names['designation'],
            ],
            'Salary details' => [
                'Basic salary' => $this->basicSalary !== '' ? $this->formatMoneyDisplay($this->basicSalary) : '—',
                'Total salary' => $this->totalSalaryPreview(),
                'OT rate mode' => $dash($this->otRateMode),
                'Fixed OT rate' => $this->otRateMode === OtRateMode::FIXED->value && $this->otRate !== ''
                    ? $this->formatMoneyDisplay($this->otRate)
                    : '—',
                'Super OT Rate' => $this->superOtRate !== '' ? $this->formatMoneyDisplay($this->superOtRate) : '—',
                'Attendance tier' => $dash($this->attendanceTierCode),
                'Earnings' => $this->payComponentsSummary($this->earningComponents),
                'Deductions' => $this->payComponentsSummary($this->deductionComponents),
                'Hostel' => $this->hostelAvailable
                    ? ($this->hostelPaidAmount !== '' ? 'Yes · '.\App\Support\MoneyDisplay::format($this->hostelPaidAmount) : 'Yes')
                    : 'No',
                'Breakfast' => $this->foodBreakfast
                    ? ($this->breakfastAmount !== '' ? \App\Support\MoneyDisplay::format($this->breakfastAmount) : 'Yes')
                    : 'No',
                'Lunch' => $this->foodLunch
                    ? ($this->lunchAmount !== '' ? \App\Support\MoneyDisplay::format($this->lunchAmount) : 'Yes')
                    : 'No',
                'Dinner' => $this->foodDinner
                    ? ($this->dinnerAmount !== '' ? \App\Support\MoneyDisplay::format($this->dinnerAmount) : 'Yes')
                    : 'No',
                'Meals' => ($this->foodBreakfast || $this->foodLunch || $this->foodDinner)
                    ? ($this->mealsAmount !== '' ? \App\Support\MoneyDisplay::format($this->mealsAmount) : '—')
                    : 'No',
                'Paid in cash' => $this->isCash ? 'Yes' : 'No',
                'Bank' => $this->isCash ? '—' : $names['bank'],
                'Branch' => $this->isCash ? '—' : $names['branch'],
                'Account number' => $this->isCash ? '—' : $dash($this->accountNo),
                'Fingerprint ID' => $this->attendanceActive
                    && trim($this->deviceGroup) !== ''
                    && $this->deviceUserId !== null
                    && $this->deviceUserId !== ''
                    ? trim($this->deviceGroup).' · ID '.$this->deviceUserId
                    : ($this->attendanceActive ? 'Not set' : 'Not enrolled (attendance inactive)'),
            ],
            'Emergency contact details' => [
                'Emergency contacts' => $this->emergencyContactsSummary(),
            ],
            'Dependents' => [
                'Dependents' => $this->listSummary(
                    $this->dependents,
                    static fn (array $row): string => trim($row['name'].' · '.$row['relationship']
                        .(($row['date_of_birth'] ?? '') !== '' ? ' · '.$row['date_of_birth'] : '')),
                ),
            ],
            'Qualifications' => [
                'Qualifications' => $this->listSummary(
                    $this->qualifications,
                    static fn (array $row): string => trim($row['type'].' · '.$row['title'].' · '.$row['institute']
                        .(($row['year'] ?? '') !== '' ? ' · '.$row['year'] : '')),
                ),
            ],
            'Experience' => [
                'Experience' => $this->listSummary(
                    $this->experiences,
                    static fn (array $row): string => trim($row['employer'].' · '.$row['job_title'].' · '.$row['from_date']
                        .'–'.(($row['to_date'] ?? '') !== '' ? $row['to_date'] : 'Present')),
                ),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): string  $format
     */
    private function listSummary(array $rows, callable $format): string
    {
        if ($rows === []) {
            return '—';
        }

        return implode("\n", array_map($format, $rows));
    }

    /** @return array{company: string, employee_category: string, staff_work_category: string, department: string, section: string, subsection: string, designation: string, bank: string, branch: string} */
    private function reviewLookupNames(): array
    {
        $id = static fn (mixed $value): ?int => $value === null || $value === '' ? null : (int) $value;

        $companyId = $id($this->companyId);
        $categoryId = $id($this->employeeCategoryId);
        $staffId = $id($this->staffWorkCategoryId);
        $departmentId = $id($this->departmentId);
        $sectionId = $id($this->sectionId);
        $subsectionId = $id($this->subsectionId);
        $designationId = $id($this->designationId);
        $bankId = ! $this->isCash ? $id($this->bankId) : null;
        $branchId = ! $this->isCash ? $id($this->bankBranchId) : null;

        $orgIds = array_values(array_filter([$departmentId, $sectionId, $subsectionId]));
        $orgNames = $orgIds === []
            ? collect()
            : OrgUnit::query()->whereIn('id', $orgIds)->pluck('name', 'id');

        return [
            'company' => $companyId === null
                ? '—'
                : (Company::query()->whereKey($companyId)->value('name') ?? '—'),
            'employee_category' => $categoryId === null
                ? '—'
                : (EmployeeCategory::query()->whereKey($categoryId)->value('name') ?? '—'),
            'staff_work_category' => $staffId === null
                ? '—'
                : (StaffWorkCategory::query()->whereKey($staffId)->value('name') ?? '—'),
            'department' => $departmentId === null ? '—' : (string) ($orgNames[$departmentId] ?? '—'),
            'section' => $sectionId === null ? '—' : (string) ($orgNames[$sectionId] ?? '—'),
            'subsection' => $subsectionId === null ? '—' : (string) ($orgNames[$subsectionId] ?? '—'),
            'designation' => $designationId === null
                ? '—'
                : (Designation::query()->whereKey($designationId)->value('name') ?? '—'),
            'bank' => $bankId === null
                ? '—'
                : (Bank::query()->whereKey($bankId)->value('name') ?? '—'),
            'branch' => $branchId === null
                ? '—'
                : (BankBranch::query()->whereKey($branchId)->value('name') ?? '—'),
        ];
    }

    /** @return list<array{name: string, relationship: string, phone: string, address: string}> */
    private function filledEmergencyContacts(): array
    {
        $filled = [];

        foreach ($this->emergencyContacts as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $relationship = trim((string) ($row['relationship'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $address = trim((string) ($row['address'] ?? ''));

            if ($name === '' && $relationship === '' && $phone === '') {
                continue;
            }

            $filled[] = [
                'name' => $name,
                'relationship' => $relationship,
                'phone' => $phone,
                'address' => $address,
            ];
        }

        return $filled;
    }

    /** @return list<array{code: string, amount: string}> */
    private function filledPayComponents(): array
    {
        $filled = array_merge(
            $this->filledPayComponentRows($this->earningComponents),
            $this->filledPayComponentRows($this->deductionComponents),
        );

        return $filled;
    }

    private function mealsSummary(): string
    {
        $meals = array_values(array_filter([
            $this->foodBreakfast
                ? 'Breakfast'.($this->breakfastAmount !== '' ? ' · '.$this->breakfastAmount : '')
                : null,
            $this->foodLunch
                ? 'Lunch'.($this->lunchAmount !== '' ? ' · '.$this->lunchAmount : '')
                : null,
            $this->foodDinner
                ? 'Dinner'.($this->dinnerAmount !== '' ? ' · '.$this->dinnerAmount : '')
                : null,
        ]));

        return $meals === [] ? 'None' : implode(', ', $meals);
    }

    private function refreshFacilityPayRateAmounts(): void
    {
        $amounts = $this->facilityPayRateAmounts(array_keys(PayRateService::FLAG_CODES));

        if ($this->hostelAvailable) {
            $this->hostelPaidAmount = $amounts['HOSTEL'] ?? '';
        }
        if ($this->foodBreakfast) {
            $this->breakfastAmount = $amounts['BREAKFAST'] ?? '';
        }
        if ($this->foodLunch) {
            $this->lunchAmount = $amounts['LUNCH'] ?? '';
        }
        if ($this->foodDinner) {
            $this->dinnerAmount = $amounts['DINNER'] ?? '';
        }
        $this->refreshMealsAmount();
    }

    private function refreshMealsAmount(): void
    {
        if (! $this->foodBreakfast && ! $this->foodLunch && ! $this->foodDinner) {
            $this->mealsAmount = '';

            return;
        }

        $companyId = $this->companyId === null || $this->companyId === '' ? null : (int) $this->companyId;
        if ($companyId === null) {
            $this->mealsAmount = '';

            return;
        }

        $on = trim($this->hireDate) !== '' ? $this->hireDate : now(config('app.timezone'))->toDateString();
        $total = app(PayRateService::class)->mealsTotalForFlags(
            $companyId,
            $this->foodBreakfast,
            $this->foodLunch,
            $this->foodDinner,
            $on,
        );
        $this->mealsAmount = $this->formatMoneyDisplay($total);
    }

    private function payRateDisplayAmount(string $componentCode): string
    {
        return $this->facilityPayRateAmounts([$componentCode])[$componentCode] ?? '';
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, string> code => display amount
     */
    private function facilityPayRateAmounts(array $codes): array
    {
        $companyId = $this->companyId === null || $this->companyId === '' ? null : (int) $this->companyId;
        if ($companyId === null || $codes === []) {
            return [];
        }

        $on = trim($this->hireDate) !== '' ? $this->hireDate : now(config('app.timezone'))->toDateString();
        $raw = app(PayRateService::class)->currentAmountsFor($companyId, $codes, $on);

        $display = [];
        foreach ($raw as $code => $amount) {
            $display[$code] = $this->formatMoneyDisplay((string) $amount);
        }

        return $display;
    }

    /**
     * @param  list<array{code: string, amount: string}>  $rows
     * @return list<array{code: string, amount: string}>
     */
    private function filledPayComponentRows(array $rows): array
    {
        $filled = [];

        foreach ($rows as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $amount = trim((string) ($row['amount'] ?? ''));

            if ($code === '' && $amount === '') {
                continue;
            }

            $plain = $this->plainMoney($amount);

            $filled[] = [
                'code' => $code,
                'amount' => $plain !== '' && is_numeric($plain)
                    ? number_format((float) $plain, 2, '.', '')
                    : $plain,
            ];
        }

        return $filled;
    }

    /** @return Collection<int, PayComponent> */
    private function attachablePayComponents(ComponentKind $kind)
    {
        [$earnings, $deductions] = $this->attachablePayComponentsByKind();

        return $kind === ComponentKind::EARNING ? $earnings : $deductions;
    }

    /**
     * One query for both attachable earnings and deductions (cached for the request).
     *
     * @return array{0: Collection<int, PayComponent>, 1: Collection<int, PayComponent>}
     */
    private function attachablePayComponentsByKind(): array
    {
        return once(function () {
            $rows = PayComponent::query()
                ->where('is_active', true)
                ->whereIn('kind', [ComponentKind::EARNING->value, ComponentKind::DEDUCTION->value])
                ->whereIn('method', [
                    CalcMethod::FIXED->value,
                    CalcMethod::PROPORTIONAL->value,
                    CalcMethod::QUANTITY_RATE->value,
                    CalcMethod::NIGHT_UNITS->value,
                ])
                ->orderBy('display_order')
                ->orderBy('code')
                ->get(['code', 'name', 'kind']);

            $mainCodes = ['PERF', 'TRAVEL'];

            return [
                $rows->where('kind', ComponentKind::EARNING)
                    ->reject(fn (PayComponent $component) => in_array($component->code, $mainCodes, true))
                    ->values(),
                $rows->where('kind', ComponentKind::DEDUCTION)->values(),
            ];
        });
    }

    private function emergencyContactsSummary(): string
    {
        $filled = $this->filledEmergencyContacts();
        if ($filled === []) {
            return '—';
        }

        return implode('; ', array_map(
            fn (array $row) => "{$row['name']} ({$row['relationship']}) {$row['phone']}",
            $filled,
        ));
    }

    /**
     * @param  list<array{code: string, amount: string}>  $rows
     */
    private function payComponentsSummary(array $rows): string
    {
        $filled = $this->filledPayComponentRows($rows);
        if ($filled === []) {
            return '—';
        }

        $names = PayComponent::query()
            ->whereIn('code', array_column($filled, 'code'))
            ->pluck('name', 'code');

        return implode('; ', array_map(
            fn (array $row) => ($names[$row['code']] ?? $row['code']).' '.$this->formatMoneyDisplay($row['amount']),
            $filled,
        ));
    }

    private function categoryTimeStatus(): string
    {
        if ($this->employeeCategoryId === null || $this->employeeCategoryId === '') {
            return '';
        }

        $category = EmployeeCategory::query()->with('breaks')->find($this->employeeCategoryId);

        return $category?->timeRuleSummary() ?? '';
    }
}
