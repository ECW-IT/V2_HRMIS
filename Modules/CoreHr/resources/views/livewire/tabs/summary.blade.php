@php
    $fullName = trim((string) ($person->full_name ?: implode(' ', array_filter([
        $person->first_name,
        $person->middle_name,
        $person->last_name,
    ]))));
    $dash = static fn ($value): string => ($value === null || $value === '') ? '—' : (string) $value;
    $yesNo = static fn (?bool $value, string $whenNull = 'Default'): string => $value === null ? $whenNull : ($value ? 'Yes' : 'No');

    $sheetRows = static function (array $fields): array {
        $pairs = [];
        foreach ($fields as $label => $value) {
            $pairs[] = ['label' => $label, 'value' => $value];
        }
        $chunks = array_chunk($pairs, 3);
        foreach ($chunks as &$chunk) {
            while (count($chunk) < 3) {
                $chunk[] = ['label' => '', 'value' => ''];
            }
        }
        unset($chunk);

        return $chunks;
    };
@endphp

<style>
    .emp-sheet { font-size: 0.8125rem; color: #111; }
    .emp-sheet .sheet-section { margin: 0 0 0.65rem; border: 1px solid #c5d0dc; overflow: hidden; border-radius: 2px; }
    .emp-sheet .sheet-title {
        background: #2A527A;
        color: #fff;
        font-weight: 700;
        font-size: 0.75rem;
        letter-spacing: 0.01em;
        padding: 0.4rem 0.55rem;
        margin: 0;
    }
    .emp-sheet table.sheet-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .emp-sheet table.sheet-grid td {
        border: 1px solid #c5d0dc;
        padding: 0.35rem 0.45rem;
        vertical-align: top;
        background: #fff;
        word-break: break-word;
    }
    .emp-sheet table.sheet-grid tr:nth-child(even) td { background: #f3f6f9; }
    .emp-sheet table.sheet-grid td.sheet-label {
        width: 10%;
        font-weight: 700;
        color: #333;
        background: #eef3f8;
    }
    .emp-sheet table.sheet-grid tr:nth-child(even) td.sheet-label { background: #e4ebf3; }
    .emp-sheet table.sheet-grid td.sheet-value { width: 15%; color: #111; }
    .emp-sheet table.sheet-list { width: 100%; border-collapse: collapse; }
    .emp-sheet table.sheet-list th {
        background: #2A527A;
        color: #fff;
        text-align: left;
        padding: 0.4rem 0.5rem;
        font-weight: 700;
        font-size: 0.75rem;
    }
    .emp-sheet table.sheet-list td {
        border: 1px solid #c5d0dc;
        padding: 0.35rem 0.5rem;
        background: #fff;
    }
    .emp-sheet table.sheet-list tr:nth-child(even) td { background: #f3f6f9; }
</style>

@php
    $personalRows = $sheetRows([
        'Full name' => $fullName !== '' ? $fullName : '—',
        'Calling name' => $dash($person->calling_name),
        'Name with initials' => $dash($person->name_with_initials),
        'Gender' => $person->gender ? ucfirst(strtolower($person->gender->value)) : '—',
        'NIC' => $person->nic_as_entered ?: $person->nic ?: '—',
        'Passport number' => $dash($person->passport_no),
        'Date of birth' => $person->date_of_birth?->format('Y-m-d') ?? '—',
        'Date of Join' => $employment->hire_date->format('Y-m-d'),
        'Date of appointment' => ($employment->appointment_date ?? $employment->hire_date)->format('Y-m-d'),
        'Marital status' => $person->marital_status ? ucfirst(strtolower($person->marital_status->value)) : '—',
        'Region' => $dash($person->region),
        'Nationality' => $dash($person->nationality),
        'Arrive work from' => $person->arrive_work_from?->label() ?? '—',
        'Driving licence no.' => $dash($person->driving_licence_no),
        
        'Mobile' => $mobile,
        'Landline no.' => $dash($person->landline_no),
        // 'Home no.' => $homeNo,
        'Office no.' => $dash($person->office_no),
        'Email' => $email,
        'Province' => $dash($person->province),
        'District' => $dash($person->electorate_district),
        'GN division' => $dash($person->gn_division),
        'Distance (km)' => $person->distance_km !== null ? (string) $person->distance_km : '—',
        'Permanent address' => $permanentAddress,
        'Temporary address' => $temporaryAddress,
    ]);

    

    $employmentRows = $sheetRows(array_filter([
        // 'Employee no.' => $employment->employee_no,
        // 'EPF' => $employment->epf_no ?: '—',
        'Fingerprint' => $enrolment?->device_user_id ?: '—',
        'Employment type' => ucfirst(strtolower($employment->type->value)),
        'Employee category' => $employment->employeeCategory?->name ?? '—',
        'Designation' => $assignment?->designation?->name ?? '—',
        'Department' => $departmentName,
        'Section' => $sectionName,
        'Subsection' => $subSectionName,
       
        'Employment Regulations' => $employment->staffWorkCategory
            ? $employment->staffWorkCategory->name.' ('.$employment->staffWorkCategory->code.')'
            : '—',
        // 'Location' => $assignment?->location?->name ?? '—',
        // 'Reports to' => $assignment?->manager
        //     ? $assignment->manager->person->name_with_initials.' ('.$assignment->manager->employee_no.')'
        //     : '—',
        ($employment->confirmed_on ? 'Made permanent on' : ($employment->confirmation_due_date ? 'Confirmation due' : null)) => ($employment->confirmed_on ?? $employment->confirmation_due_date)?->format('Y-m-d'),
    ], fn ($value, $label) => $label !== null && $label !== '', ARRAY_FILTER_USE_BOTH));

    $timeRows = $sheetRows([
        'Shift' => $profile?->shift ? ($profile->shift->code.' — '.$profile->shift->name) : '—',
        'OT mode' => $resolvedOtMode?->value ?? '—',
        'Late' => $yesNo($resolvedLateDeduction, '—'),
        'Early' => $yesNo($resolvedEveningLate, '—'),
        // 'Break available' => $yesNo($resolvedBreakAvailable, '—'),
        'Hostel available' => $employment->hostel_available ? 'Yes' : 'No',
        'Breakfast' => $employment->food_breakfast ? 'Yes' : 'No',
        'Lunch' => $employment->food_lunch ? 'Yes' : 'No',
        'Dinner' => $employment->food_dinner ? 'Yes' : 'No',
    ]);

    $epfRows = $sheetRows([
        
       
    ]);

    $fingerprintRows = $sheetRows([
      
    ]);

    $moduleRows = $sheetRows([
        'HRMIS active' => $employment->hrmis_active ? 'Yes' : 'No',
        'Attendance active' => $employment->attendance_active ? 'Yes' : 'No',
        'Payroll active' => $employment->payroll_active ? 'Yes' : 'No',
        'Attendance off from' => (! $employment->attendance_active && $employment->attendance_inactive_from)
            ? $employment->attendance_inactive_from->format('Y-m-d')
            : '—',
    ]);

    $salaryFields = [];
    if ($canViewCompensation) {
        $salaryFields['Basic salary'] = $compensation ? number_format((float) $compensation->basic_salary, 2, '.', ',') : '—';
        $salaryFields['OT rate mode'] = $compensation?->ot_rate_mode?->value ?? '—';
        $salaryFields['OT rate'] = $compensation?->ot_rate !== null
            ? number_format((float) $compensation->ot_rate, 2, '.', ',')
            : '—';
        $salaryFields['Super OT Rate'] = $compensation?->super_ot_rate !== null
            ? number_format((float) $compensation->super_ot_rate, 2, '.', ',')
            : '—';
        $salaryFields['Attendance Allowance'] = $compensation?->attendance_tier_code ?: '—';
        if ($earningFields === []) {
            $salaryFields['Earnings'] = '—';
        } else {
            foreach ($earningFields as $label => $amount) {
                $salaryFields[$label] = $amount;
            }
        }
        if ($deductionFields === []) {
            $salaryFields['Deductions'] = '—';
        } else {
            foreach ($deductionFields as $label => $amount) {
                $salaryFields[$label] = $amount;
            }
        }
    }
    if ($canViewBank) {
        if ($bank === null) {
            $salaryFields['Bank account'] = '—';
        } elseif ($bank->is_cash) {
            $salaryFields['Bank account'] = 'Cash';
            // $salaryFields['Effective from'] = $bank->effective_from->format('Y-m-d');
        } else {
            $salaryFields['Bank'] = $bank->bank?->name ?? '—';
            $salaryFields['Branch'] = $bank->branch?->name ?? '—';
            $salaryFields['Account no.'] = $bank->account_no ?: '—';
            $salaryFields['Account name'] = $bank->account_name ?: '—';
            // $salaryFields['Effective from'] = $bank->effective_from->format('Y-m-d');
        }
    }
    $salaryRows = $salaryFields === [] ? [] : $sheetRows($salaryFields);
@endphp

<div class="emp-sheet">
    @foreach ([
        'Personal details' => $personalRows,
        // 'Identification details' => $identificationRows,
        'Employment details' => $employmentRows,
        'General Details' => $timeRows,
        // 'EPF, hostel and meals' => $epfRows,
        'Module flags' => $moduleRows,
    ] as $title => $rows)
        <div class="sheet-section">
            <h3 class="sheet-title">{{ $title }}</h3>
            <table class="sheet-grid">
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td class="sheet-label">{{ $cell['label'] }}</td>
                            <td class="sheet-value">@include('corehr::partials.sheet-value', ['value' => $cell['value']])</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach

    @if($editable && auth()->user()?->can('employee.update'))
        <div class="sheet-section">
            <h3 class="sheet-title">Employment Regulations</h3>
            <div class="bg-white px-3 py-2">
                <div class="flex flex-wrap items-center gap-2">
                    <select wire:model="staffWorkCategoryId" class="rounded border border-gray-300 px-2 py-1 text-sm">
                        <option value="">None</option>
                        @foreach ($staffWorkCategories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }} ({{ $category->code }})</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="saveStaffWorkCategory" class="text-xs text-[var(--color-erp-accent)] hover:underline">Save</button>
                </div>
                @error('staffWorkCategoryId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                @if ($staffWorkMessage !== '')
                    <p class="mt-1 text-xs text-emerald-600">{{ $staffWorkMessage }}</p>
                @endif
            </div>
        </div>
    @endif

    @if($salaryRows !== [])
        <div class="sheet-section">
            <h3 class="sheet-title">Salary details</h3>
            <table class="sheet-grid">
                @foreach ($salaryRows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td class="sheet-label">{{ $cell['label'] }}</td>
                            <td class="sheet-value">@include('corehr::partials.sheet-value', ['value' => $cell['value']])</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    {{-- <div class="sheet-section">
        <h3 class="sheet-title">Readiness today</h3>
        @if($issues->isEmpty())
            <table class="sheet-grid">
                <tr>
                    <td class="sheet-label">Status</td>
                    <td class="sheet-value"><span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Ready</span></td>
                    <td class="sheet-label"></td>
                    <td class="sheet-value"></td>
                    <td class="sheet-label"></td>
                    <td class="sheet-value"></td>
                    <td class="sheet-label"></td>
                    <td class="sheet-value"></td>
                </tr>
            </table>
        @else
            <table class="sheet-list">
                <thead>
                    <tr>
                        <th style="width: 6rem;">Code</th>
                        <th>Issue</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($issues as $issue)
                        <tr>
                            <td>
                                <span @class([
                                    'rounded px-2 py-0.5 text-xs font-medium',
                                    'bg-red-100 text-red-700' => $issue->severity === \Modules\CoreHr\Readiness\Severity::BLOCKER,
                                    'bg-yellow-100 text-yellow-700' => $issue->severity !== \Modules\CoreHr\Readiness\Severity::BLOCKER,
                                ])>{{ $issue->code }}</span>
                            </td>
                            <td>{{ $issue->title }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div> --}}

    @if($employment->exit_date)
        <div class="sheet-section">
            <h3 class="sheet-title">Exit</h3>
            <table class="sheet-grid">
                @foreach ($sheetRows([
                    'Left on' => $employment->exit_date->format('Y-m-d'),
                    'Reason for leaving' => $employment->exit_reason
                        ? ucfirst(strtolower(str_replace('_', ' ', $employment->exit_reason->value)))
                        : '—',
                ]) as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td class="sheet-label">{{ $cell['label'] }}</td>
                            <td class="sheet-value">{{ $cell['value'] }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    @if($others->isNotEmpty())
        <div class="sheet-section">
            <h3 class="sheet-title">Other employments</h3>
            <table class="sheet-list">
                <thead>
                    <tr>
                        <th>Company</th>
                        <th>Employee no.</th>
                        <th>From</th>
                        <th>To</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($others as $other)
                        <tr>
                            <td>{{ $other->company->name }}</td>
                            <td class="font-mono text-xs">
                                <a href="{{ route('employees.show', $other) }}" class="text-blue-600 hover:underline">{{ $other->employee_no }}</a>
                            </td>
                            <td>{{ $other->hire_date->format('Y-m-d') }}</td>
                            <td>{{ $other->exit_date?->format('Y-m-d') ?? 'Present' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="sheet-section">
        <h3 class="sheet-title">Emergency contact details</h3>
        <table class="sheet-list">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Relation</th>
                    <th>Address</th>
                    <th>Contact no</th>
                </tr>
            </thead>
            <tbody>
                @forelse($emergencyContactRows as $contact)
                    <tr>
                        <td>{{ $contact['name'] }}</td>
                        <td>{{ $contact['relationship'] }}</td>
                        <td>{{ $contact['address'] }}</td>
                        <td>{{ $contact['phone'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">{{ $emergencyContacts }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Dependents</h3>
        <table class="sheet-list">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Relation</th>
                    <th>Date of birth</th>
                </tr>
            </thead>
            <tbody>
                @forelse($dependentRows as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['relationship'] }}</td>
                        <td>{{ $row['date_of_birth'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3">—</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Qualifications</h3>
        <table class="sheet-list">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Institute</th>
                    <th>Title</th>
                    <th>Year</th>
                </tr>
            </thead>
            <tbody>
                @forelse($qualificationRows as $row)
                    <tr>
                        <td>{{ $row['type'] }}</td>
                        <td>{{ $row['institute'] }}</td>
                        <td>{{ $row['title'] }}</td>
                        <td>{{ $row['year'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">—</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Experience</h3>
        <table class="sheet-list">
            <thead>
                <tr>
                    <th>Employer</th>
                    <th>Job title</th>
                    <th>From</th>
                    <th>To</th>
                </tr>
            </thead>
            <tbody>
                @forelse($experienceRows as $row)
                    <tr>
                        <td>{{ $row['employer'] }}</td>
                        <td>{{ $row['job_title'] }}</td>
                        <td>{{ $row['from_date'] }}</td>
                        <td>{{ $row['to_date'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">—</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>
