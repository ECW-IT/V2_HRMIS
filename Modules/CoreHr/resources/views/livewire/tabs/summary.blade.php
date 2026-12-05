<div class="space-y-4">
    <div class="rounded bg-white p-5 shadow">
        <h3 class="mb-4 border-b pb-2 text-sm font-semibold text-gray-700">Employment</h3>
        <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm md:grid-cols-2">
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Employee no.</dt>
                <dd class="font-mono text-xs text-gray-800">{{ $employment->employee_no }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Type</dt>
                <dd class="text-gray-800">{{ ucfirst(strtolower($employment->type->value)) }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Hire date / join date</dt>
                <dd class="text-gray-800">{{ $employment->hire_date->format('Y-m-d') }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Date of appointment</dt>
                <dd class="text-gray-800">{{ ($employment->appointment_date ?? $employment->hire_date)->format('Y-m-d') }}</dd>
            </div>
            @if($employment->confirmed_on)
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Made permanent on</dt>
                    <dd class="text-gray-800">{{ $employment->confirmed_on->format('Y-m-d') }}</dd>
                </div>
            @elseif($employment->confirmation_due_date)
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Confirmation due</dt>
                    <dd class="text-gray-800">{{ $employment->confirmation_due_date->format('Y-m-d') }}</dd>
                </div>
            @endif
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">EPF</dt>
                <dd class="text-gray-800">
                    @if($employment->epf_liable)
                        Liable · <span class="font-mono text-xs">{{ $employment->epf_no ?: '—' }}</span>
                    @else
                        Not liable
                    @endif
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">HRMIS active</dt>
                <dd class="text-gray-800">{{ $employment->hrmis_active ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Attendance active</dt>
                <dd class="text-gray-800">
                    {{ $employment->attendance_active ? 'Yes' : 'No' }}
                    @if (! $employment->attendance_active && $employment->attendance_inactive_from)
                        <span class="text-xs text-gray-500">(from {{ $employment->attendance_inactive_from->format('Y-m-d') }})</span>
                    @endif
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Payroll active</dt>
                <dd class="text-gray-800">{{ $employment->payroll_active ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Employee category</dt>
                <dd class="text-gray-800">{{ $employment->employeeCategory?->name ?? '—' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Office / shop category</dt>
                <dd class="text-gray-800">
                    @if($employment->staffWorkCategory)
                        {{ $employment->staffWorkCategory->name }} ({{ $employment->staffWorkCategory->code }})
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Department</dt>
                <dd class="text-gray-800">{{ $departmentName }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Section / subsection</dt>
                <dd class="text-gray-800">{{ $sectionName }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Designation</dt>
                <dd class="text-gray-800">{{ $assignment?->designation?->name ?? '—' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Location</dt>
                <dd class="text-gray-800">{{ $assignment?->location?->name ?? '—' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Reports to</dt>
                <dd class="text-gray-800">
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
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Shift</dt>
                <dd class="text-gray-800">
                    @if($profile?->shift)
                        {{ $profile->shift->code }} — {{ $profile->shift->name }}
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">OT mode</dt>
                <dd class="text-gray-800">{{ $profile?->ot_mode?->value ?? 'Default' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Late deduction</dt>
                <dd class="text-gray-800">
                    @if($profile === null || $profile->late_deduction === null)
                        Default
                    @else
                        {{ $profile->late_deduction ? 'Yes' : 'No' }}
                    @endif
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Break available</dt>
                <dd class="text-gray-800">
                    @if($profile === null || $profile->break_available === null)
                        Default
                    @else
                        {{ $profile->break_available ? 'Yes' : 'No' }}
                    @endif
                </dd>
            </div>
            @if($canViewCompensation)
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Basic salary</dt>
                    <dd class="text-gray-800">
                        {{ $compensation ? number_format((float) $compensation->basic_salary, 2, '.', ',') : '—' }}
                    </dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">OT rate mode</dt>
                    <dd class="text-gray-800">{{ $compensation?->ot_rate_mode?->value ?? '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Fixed OT rate</dt>
                    <dd class="text-gray-800">
                        @if($compensation?->ot_rate_mode?->value === 'FIXED' && $compensation->ot_rate !== null)
                            {{ number_format((float) $compensation->ot_rate, 2, '.', ',') }}
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Attendance tier</dt>
                    <dd class="text-gray-800">{{ $compensation?->attendance_tier_code ?: '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Earnings</dt>
                    <dd class="text-gray-800">{{ $earnings }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Deductions</dt>
                    <dd class="text-gray-800">{{ $deductions }}</dd>
                </div>
            @endif
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Hostel available</dt>
                <dd class="text-gray-800">{{ $employment->hostel_available ? 'Yes' : 'No' }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Meals</dt>
                <dd class="text-gray-800">{{ $meals }}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="w-44 shrink-0 text-xs text-gray-500">Fingerprint</dt>
                <dd class="text-gray-800">
                    @if($enrolment)
                        {{ $enrolment->device_group }} · ID {{ $enrolment->device_user_id }}
                    @elseif($employment->attendance_active)
                        Not enrolled
                    @else
                        Not enrolled (attendance inactive)
                    @endif
                </dd>
            </div>
            @if($employment->exit_date)
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Left on</dt>
                    <dd class="text-gray-800">{{ $employment->exit_date->format('Y-m-d') }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-44 shrink-0 text-xs text-gray-500">Reason for leaving</dt>
                    <dd class="text-gray-800">{{ $employment->exit_reason ? ucfirst(strtolower(str_replace('_', ' ', $employment->exit_reason->value))) : '—' }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="rounded bg-white p-5 shadow">
        <h3 class="mb-3 border-b pb-2 text-sm font-semibold text-gray-700">Readiness today</h3>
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
    </div>

    @if($others->isNotEmpty())
        <div class="rounded bg-white p-5 shadow">
            <h3 class="mb-3 border-b pb-2 text-sm font-semibold text-gray-700">Other employments</h3>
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
        </div>
    @endif
</div>
