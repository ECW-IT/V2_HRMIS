@php
    $input = 'w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500';
    $sectionSave = 'text-xs text-[var(--color-erp-accent)] hover:underline disabled:opacity-50';
@endphp

<div class="space-y-3">
    <p class="rounded bg-blue-50 px-3 py-2 text-xs text-blue-800">
        @if($unifiedApprovalSave)
            Employee number and hire date cannot be edited. Change fields, then use Save for approval at the top.
        @else
            Employee number and hire date cannot be edited here. Save each section separately — only that section is sent for approval.
        @endif
    </p>

    <div class="rounded border bg-white p-3">
        <div class="mb-2 flex items-center justify-between border-b pb-1.5">
            <h3 class="text-sm font-semibold text-gray-700">Employment</h3>
            @unless($unifiedApprovalSave)
                <button type="button" wire:click="saveEmploymentSection" wire:loading.attr="disabled" wire:target="saveEmploymentSection"
                    class="{{ $sectionSave }}">Save</button>
            @endunless
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <div class="rounded border bg-gray-50 px-3 py-2 text-sm text-gray-700">
                <span class="mb-1 block text-xs text-gray-500">Employee no.</span>
                <span class="font-mono text-xs">{{ $employment->employee_no }}</span>
            </div>
            <div class="rounded border bg-gray-50 px-3 py-2 text-sm text-gray-700">
                <span class="mb-1 block text-xs text-gray-500">Hire date / join date</span>
                {{ $employment->hire_date->format('Y-m-d') }}
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Date of appointment</label>
                <input type="date" wire:model="appointmentDate" class="{{ $input }} @error('appointmentDate') border-red-400 @enderror">
                @error('appointmentDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Type</label>
                <select wire:model.live="type" class="{{ $input }} @error('type') border-red-400 @enderror">
                    @foreach ($types as $employmentType)
                        <option value="{{ $employmentType->value }}">{{ ucfirst(strtolower($employmentType->value)) }}</option>
                    @endforeach
                </select>
                @error('type')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Employee category</label>
                <select wire:model.live="employeeCategoryId" class="{{ $input }} @error('employeeCategoryId') border-red-400 @enderror">
                    <option value="">None</option>
                    @foreach ($employeeCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('employeeCategoryId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                @if ($categoryTimeStatus !== '')
                    <p class="mt-1 text-xs text-gray-600">{{ $categoryTimeStatus }}</p>
                @endif
            </div>
        </div>
        @if ($employmentSectionMessage !== '')
            <p class="mt-2 text-xs text-emerald-600">{{ $employmentSectionMessage }}</p>
        @endif
        @if ($employmentSectionError !== '')
            <p class="mt-2 text-xs text-red-600">{{ $employmentSectionError }}</p>
        @endif
    </div>

    <div class="rounded border bg-white p-3">
        <div class="mb-2 flex items-center justify-between border-b pb-1.5">
            <h3 class="text-sm font-semibold text-gray-700">Assignment</h3>
            @unless($unifiedApprovalSave)
                <button type="button" wire:click="saveAssignmentSection" wire:loading.attr="disabled" wire:target="saveAssignmentSection"
                    class="{{ $sectionSave }}">Save</button>
            @endunless
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Effective from <span class="text-red-500">*</span></label>
                <input type="date" wire:model="effectiveFrom" class="{{ $input }} @error('effectiveFrom') border-red-400 @enderror">
                @error('effectiveFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Department / section <span class="text-red-500">*</span></label>
                <select wire:model="orgUnitId" class="{{ $input }} @error('orgUnitId') border-red-400 @enderror">
                    <option value="">— Select —</option>
                    <x-org-unit-options :units="$orgUnits" />
                </select>
                @error('orgUnitId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Designation @if($type !== 'INTERN')<span class="text-red-500">*</span>@endif</label>
                <x-searchable-select
                    model="designationId"
                    :value="$designationId"
                    :options="$designations"
                    empty-label="— Select —"
                    aria-label="Designation"
                    search-placeholder="Search designation"
                    :input-class="$input.($errors->has('designationId') ? ' border-red-400' : '')"
                />
                @error('designationId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Location <span class="text-red-500">*</span></label>
                <select wire:model="locationId" class="{{ $input }} @error('locationId') border-red-400 @enderror">
                    <option value="">— Select —</option>
                    @foreach ($locations as $location)
                        <option value="{{ $location->id }}">{{ $location->name }}</option>
                    @endforeach
                </select>
                @error('locationId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-gray-600">Reason <span class="text-red-500">*</span></label>
                <input type="text" wire:model="reason" maxlength="255" class="{{ $input }} @error('reason') border-red-400 @enderror">
                @error('reason')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
        </div>
        @if ($assignmentMessage !== '')
            <p class="mt-2 text-xs text-emerald-600">{{ $assignmentMessage }}</p>
        @endif
        @if ($assignmentError !== '')
            <p class="mt-2 text-xs text-red-600">{{ $assignmentError }}</p>
        @endif
    </div>

    <div class="rounded border bg-white p-3">
        <div class="mb-2 flex items-center justify-between border-b pb-1.5">
            <h3 class="text-sm font-semibold text-gray-700">Time profile</h3>
            @unless($unifiedApprovalSave)
                <button type="button" wire:click="saveTimeProfileSection" wire:loading.attr="disabled" wire:target="saveTimeProfileSection"
                    class="{{ $sectionSave }}">Save</button>
            @endunless
        </div>
        @if ($categoryTimeStatus !== '')
            <p class="mb-3 text-xs text-gray-600">{{ $categoryTimeStatus }}</p>
        @endif
        <div class="grid grid-cols-1 gap-3 md:grid-cols-5">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Effective from <span class="text-red-500">*</span></label>
                <input type="date" wire:model.live="shiftEffectiveFrom" class="{{ $input }} @error('shiftEffectiveFrom') border-red-400 @enderror">
                @error('shiftEffectiveFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Shift <span class="text-red-500">*</span></label>
                <select wire:model="shiftId" class="{{ $input }} @error('shiftId') border-red-400 @enderror">
                    <option value="">— Select —</option>
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}">{{ $shift->code }} — {{ $shift->name }}</option>
                    @endforeach
                </select>
                @error('shiftId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">OT mode <span class="text-red-500">*</span></label>
                <select wire:model="otMode" class="{{ $input }} @error('otMode') border-red-400 @enderror">
                    <option value="DEFAULT">Default</option>
                    @foreach ($otModes as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                    @endforeach
                </select>
                @error('otMode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Late <span class="text-red-500">*</span></label>
                <select wire:model="lateDeduction" class="{{ $input }} @error('lateDeduction') border-red-400 @enderror">
                    <option value="DEFAULT">Default</option>
                    <option value="YES">Yes</option>
                    <option value="NO">No</option>
                </select>
                @error('lateDeduction')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Early <span class="text-red-500">*</span></label>
                <select wire:model="eveningLate" class="{{ $input }} @error('eveningLate') border-red-400 @enderror">
                    <option value="DEFAULT">Default</option>
                    <option value="YES">Yes</option>
                    <option value="NO">No</option>
                </select>
                @error('eveningLate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Break available <span class="text-red-500">*</span></label>
                <select wire:model="breakAvailable" class="{{ $input }} @error('breakAvailable') border-red-400 @enderror">
                    <option value="DEFAULT">Default</option>
                    <option value="YES">Yes</option>
                    <option value="NO">No</option>
                </select>
                @error('breakAvailable')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
        </div>
        @if ($timeProfileMessage !== '')
            <p class="mt-2 text-xs text-emerald-600">{{ $timeProfileMessage }}</p>
        @endif
        @if ($timeProfileError !== '')
            <p class="mt-2 text-xs text-red-600">{{ $timeProfileError }}</p>
        @endif
    </div>

    <div class="rounded border bg-white p-3">
        <div class="mb-2 flex items-center justify-between border-b pb-1.5">
            <h3 class="text-sm font-semibold text-gray-700">EPF, confirmation, hostel and meals</h3>
            @unless($unifiedApprovalSave)
                <button type="button" wire:click="saveEmploymentDetailsSection" wire:loading.attr="disabled" wire:target="saveEmploymentDetailsSection"
                    class="{{ $sectionSave }}">Save</button>
            @endunless
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <div class="flex items-end">
                <label class="flex items-center gap-2 text-sm text-gray-700 {{ $type === 'INTERN' || $epfNoLocked ? 'opacity-60' : '' }}">
                    <input
                        type="checkbox"
                        wire:click.prevent="toggleEpfLiable"
                        @checked($epfLiable && $type !== 'INTERN')
                        @disabled($type === 'INTERN' || $epfNoLocked)
                        class="rounded border"
                    />
                    EPF liable
                </label>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">EPF no. @if($epfLiable && $type !== 'INTERN')<span class="text-red-500">*</span>@endif</label>
                @if ($type === 'INTERN')
                    <input
                        type="text"
                        value=""
                        disabled
                        tabindex="-1"
                        class="{{ $input }} cursor-not-allowed bg-gray-100"
                        placeholder="Not used for intern"
                    >
                @elseif ($epfNoLocked)
                    <input
                        type="text"
                        value="{{ $epfNo }}"
                        disabled
                        tabindex="-1"
                        class="{{ $input }} cursor-not-allowed bg-gray-100 font-mono"
                    >
                    <p class="mt-1 text-xs text-gray-500">EPF number is locked once issued</p>
                @else
                    <input
                        type="text"
                        wire:key="epf-no-field-{{ $employment->id }}"
                        wire:model.live="epfNo"
                        maxlength="20"
                        class="{{ $input }} @error('epfNo') border-red-400 @enderror"
                    >
                @endif
                @error('epfNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Pay group</label>
                <select wire:model="payGroupId" class="{{ $input }}">
                    <option value="">Use category pay group</option>
                    @foreach ($payGroups as $payGroup)
                        <option value="{{ $payGroup->id }}">{{ $payGroup->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-600">Confirmation due</label>
                <input type="date" wire:model="confirmationDueDate" class="{{ $input }} @error('confirmationDueDate') border-red-400 @enderror">
                @error('confirmationDueDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-3 flex flex-wrap gap-4 text-sm text-gray-700">
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model="hostelAvailable" class="rounded border" /> Hostel available
                </label>
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model.live="foodBreakfast" class="rounded border" /> Breakfast
                    @if ($foodBreakfast)
                        <span class="font-mono text-slate-800">{{ $breakfastAmount !== '' ? $breakfastAmount : 'No rate set' }}</span>
                    @endif
                </label>
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model.live="foodLunch" class="rounded border" /> Lunch
                    @if ($foodLunch)
                        <span class="font-mono text-slate-800">{{ $lunchAmount !== '' ? $lunchAmount : 'No rate set' }}</span>
                    @endif
                </label>
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model.live="foodDinner" class="rounded border" /> Dinner
                    @if ($foodDinner)
                        <span class="font-mono text-slate-800">{{ $dinnerAmount !== '' ? $dinnerAmount : 'No rate set' }}</span>
                    @endif
                </label>
                @if ($foodBreakfast || $foodLunch || $foodDinner)
                    <div class="flex items-center gap-2 font-semibold">
                        <span>Meals</span>
                        <span class="font-mono text-slate-800">{{ $mealsAmount !== '' ? $mealsAmount : 'No rate set' }}</span>
                    </div>
                @endif
            </div>
        </div>
        @if ($employmentDetailsMessage !== '')
            <p class="mt-2 text-xs text-emerald-600">{{ $employmentDetailsMessage }}</p>
        @endif
        @if ($employmentDetailsError !== '')
            <p class="mt-2 text-xs text-red-600">{{ $employmentDetailsError }}</p>
        @endif
    </div>

    @can('attendance.device.manage')
        <div class="rounded border bg-white p-3">
            <div class="mb-2 flex items-center justify-between border-b pb-1.5">
                <h3 class="text-sm font-semibold text-gray-700">Fingerprint</h3>
                @unless($unifiedApprovalSave)
                    <button type="button" wire:click="saveEnrolmentSection" wire:loading.attr="disabled" wire:target="saveEnrolmentSection"
                        class="{{ $sectionSave }}">Save</button>
                @endunless
            </div>
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Device group <span class="text-red-500">*</span></label>
                    <x-searchable-select
                        model="deviceGroup"
                        :value="$deviceGroup"
                        :options="$deviceGroups"
                        empty-label="Select"
                        aria-label="Device group"
                        search-placeholder="Search device group"
                        :input-class="$input.($errors->has('deviceGroup') ? ' border-red-400' : '')"
                    />
                    @error('deviceGroup')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Device user ID <span class="text-red-500">*</span></label>
                    <input type="number" wire:model="deviceUserId" min="1" class="{{ $input }} @error('deviceUserId') border-red-400 @enderror">
                    @error('deviceUserId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">From <span class="text-red-500">*</span></label>
                    <input type="date" wire:model="enrolFrom" class="{{ $input }} @error('enrolFrom') border-red-400 @enderror">
                    @error('enrolFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>
            @if ($enrolMessage !== '')
                <p class="mt-2 text-xs text-emerald-600">{{ $enrolMessage }}</p>
            @endif
            @if ($enrolError !== '')
                <p class="mt-2 text-xs text-red-600">{{ $enrolError }}</p>
            @endif
        </div>
    @endcan

    <div class="rounded border bg-white p-3">
        <div class="mb-2 flex items-center justify-between border-b pb-1.5">
            <h3 class="text-sm font-semibold text-gray-700">Employment Regulations</h3>
            @unless($unifiedApprovalSave)
                <button type="button" wire:click="saveStaffWorkCategorySection" wire:loading.attr="disabled" wire:target="saveStaffWorkCategorySection"
                    class="{{ $sectionSave }}">Save</button>
            @endunless
        </div>
        <div class="min-w-[14rem] max-w-md">
            <label class="mb-1 block text-xs font-medium text-gray-600">Employment Regulations</label>
            <select wire:model="staffWorkCategoryId" class="{{ $input }}">
                <option value="">None</option>
                @foreach ($staffWorkCategories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }} ({{ $category->code }})</option>
                @endforeach
            </select>
        </div>
        @if ($staffWorkMessage !== '')
            <p class="mt-2 text-xs text-emerald-600">{{ $staffWorkMessage }}</p>
        @endif
    </div>

    <div class="rounded border bg-white p-3">
        <div class="mb-2 flex items-center justify-between border-b pb-1.5">
            <h3 class="text-sm font-semibold text-gray-700">Module flags</h3>
            @unless($unifiedApprovalSave)
                <button type="button" wire:click="saveModuleFlagsSection" wire:loading.attr="disabled" wire:target="saveModuleFlagsSection"
                    class="{{ $sectionSave }}">Save</button>
            @endunless
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <label class="flex items-center gap-1.5 text-sm">
                <input type="checkbox" wire:model.live="hrmisActive" class="rounded border" @disabled($employment->isResigned()) /> HRMIS active
            </label>
            <label class="flex items-center gap-1.5 text-sm">
                <input type="checkbox" wire:model.live="attendanceActive" class="rounded border" @disabled($employment->isResigned()) /> Attendance active
            </label>
            <label class="flex items-center gap-1.5 text-sm">
                <input type="checkbox" wire:model="payrollActive" class="rounded border" /> Payroll active
            </label>
        </div>
        @if (! $attendanceActive && ! $employment->isResigned())
            <div class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Attendance off from <span class="text-red-500">*</span></label>
                    <input type="date" wire:model="attendanceInactiveFrom" class="{{ $input }} @error('attendanceInactiveFrom') border-red-400 @enderror">
                    @error('attendanceInactiveFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>
        @elseif (! $employment->attendance_active && $employment->attendance_inactive_from)
            <p class="mt-2 text-xs text-gray-600">Attendance off from {{ $employment->attendance_inactive_from->format('Y-m-d') }}</p>
        @endif
        @if ($moduleFlagsMessage !== '')
            <p class="mt-2 text-xs text-emerald-600">{{ $moduleFlagsMessage }}</p>
        @endif
        @if ($moduleFlagsError !== '')
            <p class="mt-2 text-xs text-red-600">{{ $moduleFlagsError }}</p>
        @endif
    </div>

    @if ($message !== '')
        <p class="text-xs text-emerald-600">{{ $message }}</p>
    @endif
    @if ($errorMessage !== '')
        <p class="text-xs text-red-600">{{ $errorMessage }}</p>
    @endif
</div>
