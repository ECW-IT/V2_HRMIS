@php
    $fullName = trim((string) ($person->full_name ?: implode(' ', array_filter([
        $person->first_name,
        $person->middle_name,
        $person->last_name,
    ]))));
    $grid = 'grid grid-cols-1 gap-y-2 text-sm md:grid-cols-3';
    $cell = 'flex gap-2 px-3 py-1.5 md:border-r md:border-gray-200 md:[&:nth-child(3n)]:border-r-0';
    $cellWide = 'flex gap-2 px-3 py-1.5 md:col-span-3';
    $dt = 'w-40 shrink-0 text-xs text-gray-500';
    $dd = 'text-gray-800';
@endphp

<div class="space-y-6">
    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Personal details</h3>
        <dl class="{{ $grid }}">
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">NIC</dt>
                <dd class="font-mono text-xs {{ $dd }}">{{ $person->nic_as_entered ?: $person->nic ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Date of birth</dt>
                <dd class="{{ $dd }}">{{ $person->date_of_birth?->format('Y-m-d') ?? '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Gender</dt>
                <dd class="{{ $dd }}">{{ $person->gender ? ucfirst(strtolower($person->gender->value)) : '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Full name</dt>
                <dd class="{{ $dd }}">{{ $fullName !== '' ? $fullName : '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Name with initials</dt>
                <dd class="{{ $dd }}">{{ $person->name_with_initials ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Calling name</dt>
                <dd class="{{ $dd }}">{{ $person->calling_name ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Marital status</dt>
                <dd class="{{ $dd }}">{{ $person->marital_status ? ucfirst(strtolower($person->marital_status->value)) : '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Nationality</dt>
                <dd class="{{ $dd }}">{{ $person->nationality ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Region</dt>
                <dd class="{{ $dd }}">{{ $person->region ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Arrive work from</dt>
                <dd class="{{ $dd }}">{{ $person->arrive_work_from?->label() ?? '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Driving licence no.</dt>
                <dd class="{{ $dd }}">{{ $person->driving_licence_no ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Landline no.</dt>
                <dd class="{{ $dd }}">{{ $person->landline_no ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Office no.</dt>
                <dd class="{{ $dd }}">{{ $person->office_no ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Mobile</dt>
                <dd class="{{ $dd }}">{{ $mobile }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Email</dt>
                <dd class="{{ $dd }}">{{ $email }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Province</dt>
                <dd class="{{ $dd }}">{{ $person->province ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Electorate district</dt>
                <dd class="{{ $dd }}">{{ $person->electorate_district ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">GN division</dt>
                <dd class="{{ $dd }}">{{ $person->gn_division ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Distance (km)</dt>
                <dd class="{{ $dd }}">{{ $person->distance_km !== null ? $person->distance_km : '—' }}</dd>
            </div>
                <div class="{{ $cellWide }}">
                <dt class="{{ $dt }}">Permanent address</dt>
                <dd class="{{ $dd }}">{{ $permanentAddress }}</dd>
            </div>
            <div class="{{ $cellWide }}">
                <dt class="{{ $dt }}">Emergency contacts</dt>
                <dd class="{{ $dd }}">{{ $emergencyContacts }}</dd>
            </div>
            <div class="{{ $cellWide }}">
                <dt class="{{ $dt }}">Dependents</dt>
                <dd class="{{ $dd }}">{{ $dependents }}</dd>
            </div>
            <div class="{{ $cellWide }}">
                <dt class="{{ $dt }}">Qualifications</dt>
                <dd class="{{ $dd }}">{{ $qualifications }}</dd>
            </div>
            <div class="{{ $cellWide }}">
                <dt class="{{ $dt }}">Experience</dt>
                <dd class="{{ $dd }}">{{ $experience }}</dd>
            </div>
        </dl>
    </section>

    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Employment</h3>
        <dl class="{{ $grid }}">
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Employee no.</dt>
                <dd class="font-mono text-xs {{ $dd }}">{{ $employment->employee_no }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Hire date / join date</dt>
                <dd class="{{ $dd }}">{{ $employment->hire_date->format('Y-m-d') }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Date of appointment</dt>
                <dd class="{{ $dd }}">{{ ($employment->appointment_date ?? $employment->hire_date)->format('Y-m-d') }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Type</dt>
                <dd class="{{ $dd }}">{{ ucfirst(strtolower($employment->type->value)) }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Employee category</dt>
                <dd class="{{ $dd }}">{{ $employment->employeeCategory?->name ?? '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Office / shop category</dt>
                <dd class="{{ $dd }}">
                    @if($employment->staffWorkCategory)
                        {{ $employment->staffWorkCategory->name }} ({{ $employment->staffWorkCategory->code }})
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Department</dt>
                <dd class="{{ $dd }}">{{ $departmentName }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Section</dt>
                <dd class="{{ $dd }}">{{ $sectionName }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Subsection</dt>
                <dd class="{{ $dd }}">{{ $subSectionName }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Designation</dt>
                <dd class="{{ $dd }}">{{ $assignment?->designation?->name ?? '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Location</dt>
                <dd class="{{ $dd }}">{{ $assignment?->location?->name ?? '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Reports to</dt>
                <dd class="{{ $dd }}">
                    @if($assignment?->manager)
                        <a href="{{ route('employees.show', $assignment->manager) }}" class="text-blue-600 hover:underline">
                            {{ $assignment->manager->person->name_with_initials }}
                        </a>
                        <span class="font-mono text-xs text-gray-500">{{ $assignment->manager->employee_no }}</span>
                    @else
                        —
                    @endif
                </dd>
            </div>
        </dl>
    </section>

    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Time profile</h3>
        <dl class="{{ $grid }}">
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Shift</dt>
                <dd class="{{ $dd }}">
                    @if($profile?->shift)
                        {{ $profile->shift->code }} — {{ $profile->shift->name }}
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">OT mode</dt>
                <dd class="{{ $dd }}">{{ $profile?->ot_mode?->value ?? 'Default' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Late deduction</dt>
                <dd class="{{ $dd }}">
                    @if($profile === null || $profile->late_deduction === null)
                        Default
                    @else
                        {{ $profile->late_deduction ? 'Yes' : 'No' }}
                    @endif
                </dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Break available</dt>
                <dd class="{{ $dd }}">
                    @if($profile === null || $profile->break_available === null)
                        Default
                    @else
                        {{ $profile->break_available ? 'Yes' : 'No' }}
                    @endif
                </dd>
            </div>
        </dl>
    </section>

    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">EPF, hostel and meals</h3>
        <dl class="{{ $grid }}">
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">EPF</dt>
                <dd class="{{ $dd }}">
                    @if($employment->epf_liable)
                        Liable · <span class="font-mono text-xs">{{ $employment->epf_no ?: '—' }}</span>
                    @else
                        Not liable
                    @endif
                </dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Hostel available</dt>
                <dd class="{{ $dd }}">{{ $employment->hostel_available ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Breakfast</dt>
                <dd class="{{ $dd }}">{{ $employment->food_breakfast ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Lunch</dt>
                <dd class="{{ $dd }}">{{ $employment->food_lunch ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Dinner</dt>
                <dd class="{{ $dd }}">{{ $employment->food_dinner ? 'Yes' : 'No' }}</dd>
            </div>
            @if($employment->confirmation_due_date || $employment->confirmed_on)
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">{{ $employment->confirmed_on ? 'Made permanent on' : 'Confirmation due' }}</dt>
                    <dd class="{{ $dd }}">{{ ($employment->confirmed_on ?? $employment->confirmation_due_date)?->format('Y-m-d') }}</dd>
                </div>
            @endif
        </dl>
    </section>

    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Fingerprint</h3>
        <dl class="{{ $grid }}">
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Device group</dt>
                <dd class="{{ $dd }}">{{ $enrolment?->device_group ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">Device user ID</dt>
                <dd class="{{ $dd }}">{{ $enrolment?->device_user_id ?: '—' }}</dd>
            </div>
            <div class="{{ $cell }}">
                <dt class="{{ $dt }}">From</dt>
                <dd class="{{ $dd }}">{{ $enrolment?->valid_from?->format('Y-m-d') ?? '—' }}</dd>
            </div>
        </dl>
    </section>

    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Module flags</h3>
        <div class="flex flex-wrap gap-6 text-sm text-gray-800">
            <label class="flex items-center gap-2">
                <input type="checkbox" class="rounded border" @checked($employment->hrmis_active) disabled />
                HRMIS active
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" class="rounded border" @checked($employment->attendance_active) disabled />
                Attendance active
            </label>
            <label class="flex items-center gap-2">
                <input type="checkbox" class="rounded border" @checked($employment->payroll_active) disabled />
                Payroll active
            </label>
        </div>
        @if (! $employment->attendance_active && $employment->attendance_inactive_from)
            <p class="mt-2 text-xs text-gray-600">Attendance off from {{ $employment->attendance_inactive_from->format('Y-m-d') }}</p>
        @endif
    </section>

    @if($canViewCompensation)
        <section>
            <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Pay</h3>
            <dl class="{{ $grid }}">
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Basic salary</dt>
                    <dd class="{{ $dd }}">{{ $compensation ? number_format((float) $compensation->basic_salary, 2, '.', ',') : '—' }}</dd>
                </div>
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">OT rate mode</dt>
                    <dd class="{{ $dd }}">{{ $compensation?->ot_rate_mode?->value ?? '—' }}</dd>
                </div>
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Fixed OT rate</dt>
                    <dd class="{{ $dd }}">
                        @if($compensation?->ot_rate_mode?->value === 'FIXED' && $compensation->ot_rate !== null)
                            {{ number_format((float) $compensation->ot_rate, 2, '.', ',') }}
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Attendance tier</dt>
                    <dd class="{{ $dd }}">{{ $compensation?->attendance_tier_code ?: '—' }}</dd>
                </div>
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Earnings</dt>
                    <dd class="{{ $dd }}">{{ $earnings }}</dd>
                </div>
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Deductions</dt>
                    <dd class="{{ $dd }}">{{ $deductions }}</dd>
                </div>
            </dl>
        </section>
    @endif

    @if($canViewBank)
        <section>
            <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Bank details</h3>
            <dl class="{{ $grid }}">
                @if($bank === null)
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Account</dt>
                        <dd class="{{ $dd }}">—</dd>
                    </div>
                @elseif($bank->is_cash)
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Payment</dt>
                        <dd class="{{ $dd }}">Cash</dd>
                    </div>
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Effective from</dt>
                        <dd class="{{ $dd }}">{{ $bank->effective_from->format('Y-m-d') }}</dd>
                    </div>
                @else
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Bank</dt>
                        <dd class="{{ $dd }}">{{ $bank->bank?->name ?? '—' }}</dd>
                    </div>
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Branch</dt>
                        <dd class="{{ $dd }}">{{ $bank->branch?->name ?? '—' }}</dd>
                    </div>
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Account no.</dt>
                        <dd class="font-mono text-xs {{ $dd }}">{{ $bank->account_no ?: '—' }}</dd>
                    </div>
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Account name</dt>
                        <dd class="{{ $dd }}">{{ $bank->account_name ?: '—' }}</dd>
                    </div>
                    <div class="{{ $cell }}">
                        <dt class="{{ $dt }}">Effective from</dt>
                        <dd class="{{ $dd }}">{{ $bank->effective_from->format('Y-m-d') }}</dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif

    @if($employment->exit_date)
        <section>
            <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Exit</h3>
            <dl class="{{ $grid }}">
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Left on</dt>
                    <dd class="{{ $dd }}">{{ $employment->exit_date->format('Y-m-d') }}</dd>
                </div>
                <div class="{{ $cell }}">
                    <dt class="{{ $dt }}">Reason for leaving</dt>
                    <dd class="{{ $dd }}">{{ $employment->exit_reason ? ucfirst(strtolower(str_replace('_', ' ', $employment->exit_reason->value))) : '—' }}</dd>
                </div>
            </dl>
        </section>
    @endif

    <section>
        <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Readiness today</h3>
        @if($issues->isEmpty())
            <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">Ready</span>
        @else
            <ul class="space-y-1 text-sm">
                @foreach($issues as $issue)
                    <li class="flex items-center gap-2">
                        <span @class([
                            'rounded px-2 py-0.5 text-xs font-medium',
                            'bg-red-100 text-red-700' => $issue->severity === \Modules\CoreHr\Readiness\Severity::BLOCKER,
                            'bg-yellow-100 text-yellow-700' => $issue->severity !== \Modules\CoreHr\Readiness\Severity::BLOCKER,
                        ])>{{ $issue->code }}</span>
                        <span class="text-gray-700">{{ $issue->title }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($others->isNotEmpty())
        <section>
            <h3 class="mb-3 border-b pb-1.5 text-sm font-semibold text-gray-700">Other employments</h3>
            <table class="w-full table-compact text-sm">
                <thead class="erp-thead border-b">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Company</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Employee no.</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">From</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">To</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach($others as $other)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-1.5 text-xs text-gray-600">{{ $other->company->name }}</td>
                            <td class="px-3 py-1.5 font-mono text-xs">
                                <a href="{{ route('employees.show', $other) }}" class="text-blue-600 hover:underline">{{ $other->employee_no }}</a>
                            </td>
                            <td class="px-3 py-1.5 text-xs text-gray-600">{{ $other->hire_date->format('Y-m-d') }}</td>
                            <td class="px-3 py-1.5 text-xs text-gray-600">{{ $other->exit_date?->format('Y-m-d') ?? 'Present' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</div>

