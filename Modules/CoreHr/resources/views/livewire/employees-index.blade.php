<div
    class="w-full px-4 py-4"
    x-data="{
        photoOpen: false,
        photoSrc: '',
        photoAlt: '',
        openPhoto(src, alt) {
            this.photoSrc = src || '';
            this.photoAlt = alt || '';
            this.photoOpen = true;
        },
        closePhoto() {
            this.photoOpen = false;
            this.photoSrc = '';
            this.photoAlt = '';
        }
    }"
    @keydown.escape.window="if (photoOpen) closePhoto()"
>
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
            {{-- @if($showExportDataActions)
                <button type="button" wire:click="openExportData"
                    class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    Export data
                </button>
                @if(auth()->user()?->can('employee.update') || auth()->user()?->can('compensation.manage') || auth()->user()?->can('employee.bank.manage') || auth()->user()?->can('attendance.device.manage'))
                    <button type="button" wire:click="openFieldUpload"
                        class="rounded border border-slate-300 bg-white px-4 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        Upload data
                    </button>
                @endif
            @endif --}}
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
                    <x-action-icon-button variant="close" wire:click="closeHireUpload" />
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
                    <x-action-icon-button variant="close" wire:click="closeFingerprintUpload" />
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
                    <x-action-icon-button variant="close" wire:click="closePayrollUpload" />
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

    @if($showExportData)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeExportData">
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-800">Export data</h3>
                    <x-action-icon-button variant="close" wire:click="closeExportData" />
                </div>
                <p class="mb-3 text-xs text-gray-600">
                    Select one or more fields. The file lists every active employee number with the current values.
                </p>
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="selectAllExportFields" class="rounded border px-2 py-0.5 text-xs">Select all</button>
                    <button type="button" wire:click="deselectAllExportFields" class="rounded border px-2 py-0.5 text-xs">Deselect all</button>
                </div>
                <div class="mb-3 min-h-0 flex-1 overflow-y-auto rounded border border-slate-200 p-3">
                    @foreach($exportFieldGroups as $group => $fields)
                        <div class="mb-3">
                            <div class="mb-1 text-xs font-semibold text-slate-600">{{ $group }}</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($fields as $field)
                                    <label class="flex cursor-pointer items-center gap-1.5 rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-700 hover:bg-slate-100">
                                        <input type="checkbox" wire:model.live="exportFieldKeys" value="{{ $field['key'] }}" class="rounded border">
                                        {{ $field['label'] }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeExportData"
                        class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="downloadExportData" wire:loading.attr="disabled" wire:target="downloadExportData"
                        @disabled($exportFieldKeys === [])
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Download
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($showFieldUpload)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeFieldUpload">
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col rounded bg-white p-4 shadow-lg">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-800">Upload data</h3>
                    <x-action-icon-button variant="close" wire:click="closeFieldUpload" />
                </div>
                <p class="mb-3 text-xs text-gray-600">
                    Select the same fields as the template. Edit those columns, then upload.
                    Empty cells are skipped. Changes apply immediately.
                </p>
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="selectAllUploadFields" class="rounded border px-2 py-0.5 text-xs">Select all</button>
                    <button type="button" wire:click="deselectAllUploadFields" class="rounded border px-2 py-0.5 text-xs">Deselect all</button>
                </div>
                <div class="mb-3 min-h-0 flex-1 overflow-y-auto rounded border border-slate-200 p-3">
                    @foreach($uploadFieldGroups as $group => $fields)
                        <div class="mb-3">
                            <div class="mb-1 text-xs font-semibold text-slate-600">{{ $group }}</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($fields as $field)
                                    <label class="flex cursor-pointer items-center gap-1.5 rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-700 hover:bg-slate-100">
                                        <input type="checkbox" wire:model.live="uploadFieldKeys" value="{{ $field['key'] }}" class="rounded border">
                                        {{ $field['label'] }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                @if($uploadFieldNeedsDate)
                    <div class="mb-3">
                        <label class="mb-1 block text-xs font-medium text-gray-600" for="fieldEffectiveFrom">Effective from</label>
                        <input id="fieldEffectiveFrom" type="date" wire:model="fieldEffectiveFrom"
                            class="w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
                        @error('fieldEffectiveFrom')
                            <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
                <div class="mb-3">
                    <input type="file" wire:model="fieldExcelFile" accept=".xlsx,.xls"
                        class="block w-full text-sm text-gray-700" />
                    @error('fieldExcelFile')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="fieldExcelFile" class="mt-1 text-xs text-gray-500">Uploading file…</div>
                </div>
                @if($fieldImportMessage !== '')
                    <div class="mb-3 rounded bg-green-50 px-3 py-2 text-sm text-green-700">{{ $fieldImportMessage }}</div>
                @endif
                @if($fieldImportErrors !== [])
                    <div class="mb-3 max-h-40 overflow-y-auto rounded bg-red-50 px-3 py-2 text-sm text-red-700">
                        <ul class="list-disc space-y-1 pl-4">
                            @foreach($fieldImportErrors as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeFieldUpload"
                        class="rounded border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                        Cancel
                    </button>
                    <button type="button" wire:click="uploadFieldData" wire:loading.attr="disabled" wire:target="uploadFieldData"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">
                        Upload
                    </button>
                </div>
            </div>
        </div>
    @endif

    <div class="relative overflow-x-auto rounded bg-white shadow" wire:loading.class="opacity-60">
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
                    <tr class="hover:bg-[var(--color-erp-row-hover)]">
                        <td class="px-3 py-1.5 text-center text-xs text-gray-600">{{ $loop->iteration }}</td>
                        <td class="px-3 py-1.5 text-center">
                            @php
                                $listPhotoUrl = $employee->photo_path
                                    ? route('persons.photo', $employee->person_id).'?v='.urlencode((string) $employee->photo_path)
                                    : '';
                            @endphp
                            <button
                                type="button"
                                class="inline-flex"
                                title="View profile"
                                @click="openPhoto(@js($listPhotoUrl), @js((string) ($employee->name_with_initials ?? '')))"
                            >
                                @if($employee->photo_path)
                                    <img wire:key="list-photo-{{ $employee->id }}-{{ $employee->photo_path }}"
                                        src="{{ $listPhotoUrl }}"
                                        alt="{{ $employee->name_with_initials }}"
                                        class="h-8 w-8 rounded-full object-cover ring-1 ring-gray-200" />
                                @else
                                    <span wire:key="list-photo-{{ $employee->id }}-none"
                                        class="flex h-8 w-8 items-center justify-center rounded-full bg-[var(--color-erp-accent-soft)] text-xs font-semibold text-[var(--color-erp-accent)]">
                                        {{ mb_strtoupper(mb_substr((string) $employee->first_name, 0, 1).mb_substr((string) $employee->last_name, 0, 1)) }}
                                    </span>
                                @endif
                            </button>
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
                            <td class="px-3 py-1.5">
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
                            <td class="px-3 py-1.5">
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
                            <td class="px-3 py-1.5">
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
                        <td class="px-3 py-1.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <x-action-icon-button
                                    variant="view"
                                    href="{{ route('employees.show', $employee) }}"
                                />
                                @can('employee.update')
                                    @unless($employee->isResigned())
                                        <x-action-icon-button
                                            variant="edit"
                                            href="{{ route('employees.edit', $employee) }}"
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

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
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

    <div
        x-show="photoOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-3"
        @click.self="closePhoto()"
        role="dialog"
        aria-modal="true"
        aria-label="Employee photo"
    >
        <div class="relative" style="width: min(70vw, 70vh); height: min(70vw, 70vh);">
            <button
                type="button"
                @click="closePhoto()"
                class="absolute right-0 top-0 z-10 inline-flex h-9 w-9 items-center justify-center rounded-bl-md rounded-tr-lg bg-red-600 text-white shadow hover:bg-red-700"
                aria-label="Close"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <div class="h-full w-full overflow-hidden rounded-lg border-4 border-black bg-black shadow-xl">
                <img
                    x-show="photoSrc !== ''"
                    :src="photoSrc"
                    :alt="photoAlt"
                    class="block h-full w-full object-cover object-center"
                />
                <div
                    x-show="photoSrc === ''"
                    class="flex h-full w-full items-center justify-center bg-[var(--color-erp-accent-soft)] text-5xl font-semibold text-[var(--color-erp-accent)]"
                    x-text="photoAlt ? photoAlt.charAt(0).toUpperCase() : '?'"
                ></div>
            </div>
        </div>
    </div>
</div>
