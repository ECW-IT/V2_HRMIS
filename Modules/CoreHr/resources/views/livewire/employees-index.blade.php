<div class="w-full px-4 py-4">
    @if(session('success'))
        <div class="mb-4 rounded bg-green-100 px-4 py-2 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded bg-red-100 px-4 py-2 text-sm text-red-700">{{ session('error') }}</div>
    @endif
    @if($listMessage !== '')
        <div class="mb-4 rounded bg-green-100 px-4 py-2 text-sm text-green-700">{{ $listMessage }}</div>
    @endif
    @if($listError !== '')
        <div class="mb-4 rounded bg-red-100 px-4 py-2 text-sm text-red-700">{{ $listError }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-end gap-3 rounded bg-white p-3 shadow">
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="filterEmployeeNo">Emp no</label>
            <input id="filterEmployeeNo" type="text" wire:model.live.debounce.400ms="filterEmployeeNo" placeholder="Employee no."
                class="w-36 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
        </div>
       
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="filterCallingName">Calling name</label>
            <input id="filterCallingName" type="text" wire:model.live.debounce.400ms="filterCallingName" placeholder="Calling name"
                class="w-40 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Department</label>
            <x-searchable-select
                model="departmentId"
                :value="$departmentId"
                :options="$departments"
                empty-label="All"
                aria-label="Department"
                search-placeholder="Search department"
                input-class="w-44 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500"
            />
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600">Designation</label>
            <x-searchable-select
                model="designationId"
                :value="$designationId"
                :options="$designations"
                empty-label="All"
                aria-label="Designation"
                search-placeholder="Search designation"
                input-class="w-44 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500"
            />
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="employeeCategoryId">Category</label>
            <select id="employeeCategoryId" wire:model.live="employeeCategoryId" class="w-40 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                <option value="">All</option>
                @foreach($employeeCategories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="type">confirmation Types</label>
            <select id="type" wire:model.live="type" class="w-32 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                <option value="">All</option>
                @foreach($types as $employmentType)
                    <option value="{{ $employmentType->value }}">{{ ucfirst(strtolower($employmentType->value)) }}</option>
                @endforeach
            </select>
        </div>
        {{-- <div>
            <label class="mb-1 block text-xs font-medium text-gray-600" for="status">Status</label>
            <select id="status" wire:model.live="status" class="w-32 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div> --}}
        @if($showPayrollActiveFilter)
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600" for="payrollActive">Payroll active</label>
                <select id="payrollActive" wire:model.live="payrollActive" class="w-36 rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                    <option value="">All</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </div>
        @endif

        <div class="ml-auto flex items-center gap-2">
            {{-- <button type="button" wire:click="export" wire:loading.attr="disabled" wire:target="export"
                class="rounded bg-green-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50">
                Export to Excel
            </button> --}}
            @if($showFingerprintActions)
                @can('attendance.device.manage')
                    {{-- <button type="button" wire:click="downloadFingerprintTemplate" wire:loading.attr="disabled" wire:target="downloadFingerprintTemplate"
                        class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50">
                        Fingerprint template
                    </button>
                    <button type="button" wire:click="openFingerprintUpload"
                        class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        Upload fingerprint Excel
                    </button> --}}
                @endcan
            @endif
            @can('compensation.manage')
                {{-- <button type="button" wire:click="downloadPayrollTemplate" wire:loading.attr="disabled" wire:target="downloadPayrollTemplate"
                    class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50">
                    Payroll template
                </button>
                <button type="button" wire:click="openPayrollUpload"
                    class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Upload payroll Excel
                </button> --}}
            @endcan
            @if($showHireButton)
                @can('employee.create')
                    {{-- <button type="button" wire:click="downloadHireTemplate" wire:loading.attr="disabled" wire:target="downloadHireTemplate"
                        class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50">
                        Download template
                    </button>
                    <button type="button" wire:click="openHireUpload"
                        class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        Upload Excel
                    </button> --}}
                    <a href="{{ route('employees.create') }}" class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700">
                        Add employee
                    </a>
                @endcan
            @endif
        </div>
    </div>

    @if($showHireUpload)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeHireUpload">
            <div class="w-full max-w-lg rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-800">Upload employee hires</h3>
                    <button type="button" wire:click="closeHireUpload" class="text-sm text-gray-500 hover:text-gray-800">Close</button>
                </div>
                <p class="mb-3 text-xs text-gray-600">
                    Use the hire template. Company comes from the header selector. Employee numbers are issued on save.
                    Skip the sample row. Photos and pay-component lines are not imported.
                </p>
                <div class="mb-3">
                    <input type="file" wire:model="hireExcelFile" accept=".xlsx,.xls"
                        class="block w-full text-sm text-gray-700" />
                    @error('hireExcelFile')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="hireExcelFile" class="mt-1 text-xs text-gray-500">Uploading file…</div>
                </div>
                @if($hireImportMessage !== '')
                    <div class="mb-3 rounded bg-green-50 px-3 py-2 text-sm text-green-700">{{ $hireImportMessage }}</div>
                @endif
                @if($hireImportErrors !== [])
                    <div class="mb-3 max-h-64 overflow-y-auto rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach($hireImportErrors as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeHireUpload"
                        class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="uploadHires" wire:loading.attr="disabled" wire:target="uploadHires"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Upload
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($showFingerprintUpload)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeFingerprintUpload">
            <div class="w-full max-w-lg rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-800">Upload fingerprint IDs</h3>
                    <button type="button" wire:click="closeFingerprintUpload" class="text-sm text-gray-500 hover:text-gray-800">Close</button>
                </div>
                <p class="mb-3 text-xs text-gray-600">
                    Use the fingerprint template. Company comes from the header selector.
                    Columns are employee number, device group, fingerprint ID, and an optional start date.
                    Skip the sample row. An ID already open for that employee is left unchanged.
                </p>
                <div class="mb-3">
                    <input type="file" wire:model="fingerprintExcelFile" accept=".xlsx,.xls"
                        class="block w-full text-sm text-gray-700" />
                    @error('fingerprintExcelFile')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="fingerprintExcelFile" class="mt-1 text-xs text-gray-500">Uploading file…</div>
                </div>
                @if($fingerprintImportMessage !== '')
                    <div class="mb-3 rounded bg-green-50 px-3 py-2 text-sm text-green-700">{{ $fingerprintImportMessage }}</div>
                @endif
                @if($fingerprintImportErrors !== [])
                    <div class="mb-3 max-h-64 overflow-y-auto rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach($fingerprintImportErrors as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeFingerprintUpload"
                        class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="uploadFingerprints" wire:loading.attr="disabled" wire:target="uploadFingerprints"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Upload
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($showPayrollUpload)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closePayrollUpload">
            <div class="w-full max-w-lg rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-800">Upload payroll components</h3>
                    <button type="button" wire:click="closePayrollUpload" class="text-sm text-gray-500 hover:text-gray-800">Close</button>
                </div>
                <p class="mb-3 text-xs text-gray-600">
                    Use the payroll template. First column is Emp no; other columns are component amounts.
                    Empty cells are skipped. Attendance allowance, meals deduction, sales bonus and over time hours
                    are ignored here (use attendance tier or pay entries). OT Rate updates fixed overtime rate
                    from the first day of the selected month.
                </p>
                <div class="mb-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600" for="payrollEffectiveFrom">Effective from</label>
                    <input id="payrollEffectiveFrom" type="date" wire:model="payrollEffectiveFrom"
                        class="w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
                    @error('payrollEffectiveFrom')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <div class="mb-3">
                    <input type="file" wire:model="payrollExcelFile" accept=".xlsx,.xls"
                        class="block w-full text-sm text-gray-700" />
                    @error('payrollExcelFile')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="payrollExcelFile" class="mt-1 text-xs text-gray-500">Uploading file…</div>
                </div>
                @if($payrollImportMessage !== '')
                    <div class="mb-3 rounded bg-green-50 px-3 py-2 text-sm text-green-700">{{ $payrollImportMessage }}</div>
                @endif
                @if($payrollImportWarnings !== [])
                    <div class="mb-3 max-h-40 overflow-y-auto rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach($payrollImportWarnings as $warning)
                                <li>{{ $warning }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if($payrollImportErrors !== [])
                    <div class="mb-3 max-h-64 overflow-y-auto rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach($payrollImportErrors as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closePayrollUpload"
                        class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="uploadPayrollComponents" wire:loading.attr="disabled" wire:target="uploadPayrollComponents"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Upload
                    </button>
                </div>
            </div>
        </div>
    @endif

    <div @if($editing) wire:ignore @endif class="relative overflow-x-auto rounded bg-white shadow" wire:loading.class="opacity-60">
        <div wire:loading.delay.shortest class="absolute inset-x-0 top-0 z-10 h-0.5 bg-blue-500"></div>
        <table class="w-full table-compact text-sm">
            <thead class="erp-thead border-b">
                <tr>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-600">NO</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-600">Profile</th>

                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">
                        <button type="button" wire:click="sort('employee_no')" class="hover:underline">
                            Employee no. @if($sortBy === 'employee_no'){{ $sortDir === 'asc' ? '▲' : '▼' }}@endif
                        </button>
                    </th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">EPF no</th>
                    
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Calling name</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Department</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Section</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Subsection</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">
                        <button type="button" wire:click="sort('hire_date')" class="hover:underline">
                            Join date @if($sortBy === 'hire_date'){{ $sortDir === 'asc' ? '▲' : '▼' }}@endif
                        </button>
                    </th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">
                        <button type="button" wire:click="sort('appointment_date')" class="hover:underline">
                            Appointment date @if($sortBy === 'appointment_date'){{ $sortDir === 'asc' ? '▲' : '▼' }}@endif
                        </button>
                    </th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Service period</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Designation</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Category</th>
                    @if($showModuleFlagActions)
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">HRMIS</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Attendance</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Payroll</th>
                    @endif
                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($employees as $employee)
                    <tr class="cursor-pointer hover:bg-[var(--color-erp-row-hover)]"
                        onclick="window.location='{{ route('employees.show', $employee) }}'">

                        <td class="px-3 py-1.5 text-center text-xs text-gray-600">{{ $loop->iteration }}</td>
                        <td class="px-3 py-1.5 text-center" onclick="event.stopPropagation()">
                            <a href="{{ route('employees.show', $employee) }}" class="inline-flex" title="View profile">
                                @if($employee->photo_path)
                                    <img wire:key="list-photo-{{ $employee->id }}-{{ $employee->photo_path }}"
                                        src="{{ route('persons.photo', $employee->person_id) }}?v={{ urlencode((string) $employee->photo_path) }}"
                                        alt="{{ $employee->name_with_initials }}"
                                        class="h-8 w-8 rounded-full object-cover ring-1 ring-gray-200" />
                                @else
                                    <span wire:key="list-photo-{{ $employee->id }}-none"
                                        class="flex h-8 w-8 items-center justify-center rounded-full bg-[var(--color-erp-accent-soft)] text-xs font-semibold text-[var(--color-erp-accent)]">
                                        {{ mb_strtoupper(mb_substr((string) $employee->first_name, 0, 1).mb_substr((string) $employee->last_name, 0, 1)) }}
                                    </span>
                                @endif
                            </a>
                        </td>
                        <td class="px-3 py-1.5 font-mono text-xs">
                            <a href="{{ route('employees.show', $employee) }}" class="text-blue-600 hover:underline">{{ $employee->employee_no }}</a>
                        </td>
                        <td class="px-3 py-1.5 font-mono text-xs text-gray-600">{{ $employee->epf_no ?: '—' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-700">{{ $employee->calling_name ?: '—' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $employee->department_name ?: '—' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $employee->section_name ?: '—' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $employee->subsection_name ?: '—' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $employee->hire_date->format('Y-m-d') }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ ($employee->appointment_date ?? $employee->hire_date)->format('Y-m-d') }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $this->servicePeriod($employee) }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $employee->designation_name ?: '—' }}</td>
                        <td class="px-3 py-1.5 text-xs text-gray-600">{{ $employee->category_name ?: '—' }}</td>
                        @if($showModuleFlagActions)
                            <td class="px-3 py-1.5" onclick="event.stopPropagation()">
                                @can('employee.update')
                                    <x-status-toggle
                                        :on="$employee->hrmis_active"
                                        :label="$employee->hrmis_active ? 'Turn HRMIS off' : 'Turn HRMIS on'"
                                        wire:click="toggleHrmisActive({{ $employee->id }})"
                                        wire:confirm="{{ $employee->hrmis_active ? 'Turn HRMIS off for this employee?' : 'Turn HRMIS on for this employee? They will move back to the active employees list.' }}"
                                    />
                                @else
                                    <x-status-toggle :on="$employee->hrmis_active" label="HRMIS status" disabled />
                                @endcan
                            </td>
                            <td class="px-3 py-1.5" onclick="event.stopPropagation()">
                                @can('employee.update')
                                    <x-status-toggle
                                        :on="$employee->attendance_active"
                                        :label="$employee->attendance_active ? 'Turn attendance off' : 'Turn attendance on'"
                                        wire:click="toggleAttendanceActive({{ $employee->id }})"
                                        wire:confirm="{{ $employee->attendance_active ? 'Turn attendance off for this employee? They will not be able to punch or have attendance entered.' : 'Turn attendance on for this employee?' }}"
                                    />
                                @else
                                    <x-status-toggle :on="$employee->attendance_active" label="Attendance status" disabled />
                                @endcan
                            </td>
                            <td class="px-3 py-1.5" onclick="event.stopPropagation()">
                                @can('employee.update')
                                    <x-status-toggle
                                        :on="$employee->payroll_active"
                                        :label="$employee->payroll_active ? 'Turn payroll off' : 'Turn payroll on'"
                                        wire:click="togglePayrollActive({{ $employee->id }})"
                                        wire:confirm="{{ $employee->payroll_active ? 'Turn payroll off for this employee? They will be excluded from payroll runs.' : 'Turn payroll on for this employee?' }}"
                                    />
                                @else
                                    <x-status-toggle :on="$employee->payroll_active" label="Payroll status" disabled />
                                @endcan
                            </td>
                        @endif
                        <td class="px-3 py-1.5 text-right whitespace-nowrap" onclick="event.stopPropagation()">
                            <div class="inline-flex items-center gap-1.5">
                                <x-action-icon-button
                                    variant="view"
                                    href="{{ route('employees.show', $employee) }}"
                                />
                                @can('employee.update')
                                    @unless($employee->isResigned())
                                        <x-action-icon-button
                                            variant="edit"
                                            wire:click="openEdit({{ $employee->id }})"
                                        />
                                    @endunless
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $showModuleFlagActions ? 17 : 14 }}" class="px-3 py-6 text-center text-sm text-gray-500">{{ $emptyMessage }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div @if($editing) wire:ignore @endif class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <label class="text-xs font-medium text-gray-600" for="perPage">Show rows</label>
            <select id="perPage" wire:model.live="perPage"
                class="rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
                @foreach($perPageOptions as $option)
                    <option value="{{ $option }}">{{ $option === 'all' ? 'All' : $option }}</option>
                @endforeach
            </select>
        </div>
        <div>
            {{ $employees->links() }}
        </div>
    </div>

    @if($editing)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-3 sm:p-4">
            <div
                class="emp-edit-form popup my-2 flex w-full max-w-6xl flex-col overflow-hidden bg-[#eef2f6] shadow-xl"
                x-data="{ panelsLoading: true }"
                x-init="
                    const sync = () => {
                        panelsLoading = !! $refs.panelRoot?.querySelector('[data-edit-panel-loading]');
                    };
                    sync();
                    const id = setInterval(sync, 120);
                    document.addEventListener('livewire:navigated', sync);
                    Livewire.hook('morphed', () => sync());
                    $watch('panelsLoading', value => { if (! value) clearInterval(id); });
                "
            >
                <div class="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 border-b border-slate-300 bg-white px-4 py-3">
                    <div class="min-w-0">
                        <h2 class="text-xl font-semibold text-slate-800">Profile</h2>
                        <p class="mt-0.5 text-sm text-slate-600">
                            <span class="font-mono font-medium text-slate-800">{{ $editing->employee_no }}</span>
                            <span class="text-slate-400">·</span>
                            {{ $editing->person->calling_name ?: $editing->person->name_with_initials }}
                        </p>
                        <p x-show="panelsLoading" x-cloak class="mt-1 text-xs text-slate-500">Loading form…</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button type="button" wire:click="saveEditForm" wire:loading.attr="disabled" wire:target="saveEditForm,confirmSaveForApproval"
                            x-bind:disabled="panelsLoading"
                            class="rounded bg-[var(--color-erp-accent)] px-5 py-2 text-sm font-medium text-white hover:bg-[var(--color-erp-cyan)] disabled:opacity-50">
                            Update
                        </button>
                        <button type="button" wire:click="closeEdit" class="rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Close</button>
                    </div>
                </div>

                @if($editSaveError !== '')
                    <div class="mx-4 mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $editSaveError }}</div>
                @endif
                @if($editSaveMessage !== '')
                    <div class="mx-4 mt-3 rounded border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-700">{{ $editSaveMessage }}</div>
                @endif

                <div x-ref="panelRoot" class="emp-edit-panel max-h-[78vh] space-y-3 overflow-y-auto p-4">
                    <livewire:corehr.tabs.personal
                        :employment="$editing"
                        :defer-related-saves="true"
                        :profile-sheet="true"
                        :key="'edit-personal-'.$editing->id"
                        lazy="on-load"
                    />

                    <livewire:corehr.tabs.edit-employment-step
                        :employment="$editing"
                        :unified-approval-save="true"
                        :profile-sheet="true"
                        :key="'edit-employment-'.$editing->id"
                        lazy="on-load"
                    />

                    @can('compensation.view')
                        <livewire:payroll.employee-compensation-panel
                            :employment="$editing"
                            :profile-sheet="true"
                            :key="'edit-pay-'.$editing->id"
                            lazy="on-load"
                        />
                    @else
                        <section class="profile-section">
                            <h3 class="profile-section-title">Salary details</h3>
                            <p class="bg-white px-3 py-2 text-sm text-amber-900">No permission to view compensation.</p>
                        </section>
                    @endcan

                    @can('employee.bank.view')
                        <section class="profile-section">
                            <h3 class="profile-section-title">Bank details</h3>
                            <div class="bg-white p-3">
                                <livewire:corehr.tabs.bank :employment="$editing" :key="'edit-bank-'.$editing->id" lazy="on-load" />
                            </div>
                        </section>
                    @endcan
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-300 bg-white px-4 py-3">
                    <button type="button" wire:click="closeEdit" class="rounded border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">Close</button>
                    <button type="button" wire:click="saveEditForm" wire:loading.attr="disabled" wire:target="saveEditForm,confirmSaveForApproval"
                        x-bind:disabled="panelsLoading"
                        class="rounded bg-[var(--color-erp-accent)] px-6 py-2 text-sm font-medium text-white hover:bg-[var(--color-erp-cyan)] disabled:opacity-50">
                        Update
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($editing && $showApprovalModal)
        <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" wire:click.self="closeApprovalModal">
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h3 class="text-base font-semibold text-slate-800">Send for approval</h3>
                <p class="mt-1 text-xs text-slate-500">Enter effective date and reason for this change.</p>

                <div class="mt-3 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Effective date <span class="text-red-500">*</span></label>
                        <input type="date" wire:model="approvalEffectiveDate"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalEffectiveDate') border-red-400 @enderror">
                        @error('approvalEffectiveDate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Reason <span class="text-red-500">*</span></label>
                        <textarea wire:model="approvalReason" rows="3" maxlength="255"
                            class="w-full rounded border px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500 @error('approvalReason') border-red-400 @enderror"
                            placeholder="Why is this change needed?"></textarea>
                        @error('approvalReason') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" wire:click="closeApprovalModal" class="rounded border px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="confirmSaveForApproval" wire:loading.attr="disabled" wire:target="confirmSaveForApproval"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Save for approval
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($editing && $showExitFromFlags)
        <div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-6" wire:key="exit-from-flags-dialog">
            <div class="popup mt-10 w-full max-w-2xl bg-white p-5 shadow-xl">
                @if($exitFromFlagsMessage !== '')
                    <p class="mb-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $exitFromFlagsMessage }}</p>
                @endif
                <livewire:corehr.actions.exit-employment :employment="$editing" :key="'list-exit-'.$editing->id" />
            </div>
        </div>
    @endif
</div>
