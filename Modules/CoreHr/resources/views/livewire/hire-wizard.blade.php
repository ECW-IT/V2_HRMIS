@php
    $input = 'w-full rounded border border-slate-300 bg-white px-2 py-1 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500';
    $personInput = $input.($personLocked ? ' bg-gray-100' : '');
    $nicDerivedInput = $input.(($personLocked || $identityLocked) ? ' bg-gray-100' : '');
@endphp

{{-- Single root element required: Livewire binds to the first HTML node. A leading <style> left the form outside the component. --}}
<div class="hire-sheet w-full max-w-none px-3 py-3 sm:px-4">
    <style>
        .hire-sheet { font-size: 0.8125rem; color: #111; }
        /* overflow:visible so searchable-select / district panels are not clipped */
        .hire-sheet .sheet-section { margin: 0 0 0.65rem; border: 1px solid #c5d0dc; overflow: visible; border-radius: 2px; background: #fff; position: relative; z-index: 1; }
        .hire-sheet .sheet-section:focus-within { z-index: 20; }
        .hire-sheet .sheet-title { background: #2A527A; color: #fff; font-weight: 700; font-size: 0.75rem; padding: 0.4rem 0.55rem; margin: 0; }
        .hire-sheet .sheet-body { padding: 0.75rem; }
        .hire-sheet .sheet-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0.65rem 0.75rem; }
        @media (max-width: 1400px) { .hire-sheet .sheet-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (max-width: 1024px) { .hire-sheet .sheet-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 768px) { .hire-sheet .sheet-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .hire-sheet .sheet-grid { grid-template-columns: 1fr; } }
        .hire-sheet .sheet-field label { display: block; margin-bottom: 0.2rem; font-size: 0.7rem; font-weight: 700; color: #334155; }
        .hire-sheet .sheet-span-2 { grid-column: span 2; }
        .hire-sheet .sheet-span-4 { grid-column: 1 / -1; }
        .hire-sheet .sheet-row-start { grid-column-start: 1; }
        .hire-sheet fieldset.hire-locked { opacity: 0.72; }
        .hire-sheet fieldset.hire-locked input,
        .hire-sheet fieldset.hire-locked select,
        .hire-sheet fieldset.hire-locked button:not([data-allow-when-locked]) {
            background-color: #f3f4f6 !important;
            cursor: not-allowed;
        }
    </style>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-semibold text-slate-800">{{ $step === 5 ? 'Review employee' : 'Add Employee' }}</h2>
        <p class="text-xs text-slate-500">
            {{ $step === 5 ? 'Check the details, then submit.' : 'Fill all details, then open the review page.' }}
        </p>
    </div>

    @error('companyId')
        <div class="mb-3 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $message }}</div>
    @enderror

    @if($domainError !== '')
        <div class="mb-3 rounded border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $domainError }}</div>
    @endif

    @if($step < 5)
    <div class="sheet-section">
        <h3 class="sheet-title">Identity</h3>
        <div class="sheet-body">
            <div class="sheet-grid">
                <div class="sheet-field">
                    <label>NIC <span class="text-red-500">*</span></label>
                    <input wire:model.live.debounce.400ms="nic" type="text" maxlength="12" inputmode="text" autocomplete="off"
                        class="{{ $input }} font-mono uppercase @error('nic') border-red-400 @enderror"
                        placeholder="NIC" />
                    @error('nic')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Passport no</label>
                    <input wire:model="passportNo" type="text" maxlength="20" class="{{ $input }} @error('passportNo') border-red-400 @enderror" />
                    @error('passportNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                {{-- <div class="sheet-field flex items-end">
                    <button type="button" wire:click="lookupIdentity" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">
                        Look up
                    </button>
                </div> --}}
            </div>

            @if($alreadyEmployedMessage !== '')
                <div class="mt-3 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    {{ $alreadyEmployedMessage }}
                    @if($alreadyEmployedId)
                        <a href="{{ route('employees.show', $alreadyEmployedId) }}" class="font-medium text-blue-700 underline">Open profile</a>
                    @endif
                </div>
            @elseif($formLocked)
                {{-- <p class="mt-3 text-xs text-slate-500">Enter a valid NIC (or passport + Look up) to unlock the rest of the form.</p> --}}
            @endif
        </div>
    </div>

    <fieldset @disabled($formLocked) class="min-w-0 border-0 p-0 m-0 {{ $formLocked ? 'hire-locked' : '' }}">
    <div class="sheet-section">
        <h3 class="sheet-title">Personal details</h3>
        <div class="sheet-body">

            @if($mode === 'REJOIN')
                <p class="mb-3 rounded bg-blue-50 px-3 py-2 text-xs text-blue-800">This person worked here before. They will be rejoined with a new employee number. Personal details are locked.</p>
            @elseif($existingPersonId)
                <p class="mb-3 rounded bg-blue-50 px-3 py-2 text-xs text-blue-800">This person is already in the system. Their details are filled in and locked below.</p>
            @endif

            @if(count($pastEmployments) > 0)
                <div class="mb-4 overflow-x-auto rounded border">
                    <p class="border-b bg-gray-50 px-3 py-1.5 text-xs font-semibold text-gray-600">Past employments</p>
                    <table class="min-w-full text-xs">
                        <thead class="erp-thead text-left">
                            <tr>
                                <th class="px-3 py-1.5">Company</th>
                                <th class="px-3 py-1.5">Employee no.</th>
                                <th class="px-3 py-1.5">Hired</th>
                                <th class="px-3 py-1.5">Left</th>
                                <th class="px-3 py-1.5">Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pastEmployments as $past)
                                <tr class="border-t">
                                    <td class="px-3 py-1.5">{{ $past['company'] }}</td>
                                    <td class="px-3 py-1.5 font-mono">{{ $past['employee_no'] }}</td>
                                    <td class="px-3 py-1.5">{{ $past['hire_date'] }}</td>
                                    <td class="px-3 py-1.5">{{ $past['exit_date'] }}</td>
                                    <td class="px-3 py-1.5">{{ $past['exit_reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="sheet-grid">
                <div class="sheet-field sheet-span-2">
                    <label>Full name <span class="text-red-500">*</span></label>
                    <input wire:model.live.debounce.400ms="fullName" type="text" maxlength="150" @readonly($personLocked)
                        class="{{ $personInput }} @error('fullName') border-red-400 @enderror" />
                    @error('fullName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Name with initials <span class="text-red-500">*</span></label>
                    <input wire:model="nameWithInitials" type="text" maxlength="150" disabled
                        class="{{ $input }} cursor-not-allowed bg-gray-100 @error('nameWithInitials') border-red-400 @enderror" />
                    @error('nameWithInitials')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Calling name <span class="text-red-500">*</span></label>
                    <input wire:model="callingName" type="text" maxlength="100" @readonly($personLocked)
                        class="{{ $personInput }} @error('callingName') border-red-400 @enderror" />
                    @error('callingName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Date of birth <span class="text-red-500">*</span></label>
                    <input wire:model.live="dateOfBirth" type="date" @readonly($personLocked || $identityLocked)
                        class="{{ $nicDerivedInput }} @error('dateOfBirth') border-red-400 @enderror" />
                    @error('dateOfBirth')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Planned resign date</label>
                    <input type="text" value="{{ $plannedResignDate }}" readonly class="{{ $input }} bg-gray-100" />
                </div>
                <div class="sheet-field">
                    <label>Gender <span class="text-red-500">*</span></label>
                    <select wire:model="gender" @disabled($personLocked || $identityLocked) class="{{ $nicDerivedInput }} @error('gender') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($genders as $option)
                            <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                        @endforeach
                    </select>
                    @error('gender')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Marital status <span class="text-red-500">*</span></label>
                    <select wire:model="maritalStatus" @disabled($personLocked) class="{{ $personInput }} @error('maritalStatus') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($maritalStatuses as $option)
                            <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                        @endforeach
                    </select>
                    @error('maritalStatus')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Nationality <span class="text-red-500">*</span></label>
                    <select wire:model="nationality" @disabled($personLocked) class="{{ $personInput }} @error('nationality') border-red-400 @enderror">
                        @foreach($nationalities as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('nationality')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Region <span class="text-red-500">*</span></label>
                    <select wire:model="region" @disabled($personLocked) class="{{ $personInput }} @error('region') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($regions as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('region')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Arrive from <span class="text-red-500">*</span></label>
                    <select wire:model="arriveWorkFrom" @disabled($personLocked) class="{{ $personInput }} @error('arriveWorkFrom') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($arriveWorkFromOptions as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    @error('arriveWorkFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Driving licence no.</label>
                    <input wire:model="drivingLicenceNo" type="text" maxlength="50" @readonly($personLocked)
                        class="{{ $personInput }} @error('drivingLicenceNo') border-red-400 @enderror" />
                    @error('drivingLicenceNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Mobile <span class="text-red-500">*</span></label>
                    <input wire:model="mobile" type="text" maxlength="10" @readonly($personLocked)
                        class="{{ $personInput }} @error('mobile') border-red-400 @enderror" />
                    @error('mobile')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Landline no.</label>
                    <input wire:model="landlineNo" type="text" maxlength="10" @readonly($personLocked)
                        class="{{ $personInput }} @error('landlineNo') border-red-400 @enderror" />
                    @error('landlineNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Office no.</label>
                    <input wire:model="officeNo" type="text" maxlength="10" @readonly($personLocked)
                        class="{{ $personInput }} @error('officeNo') border-red-400 @enderror" />
                    @error('officeNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Email</label>
                    <input wire:model="email" type="email" maxlength="150" @readonly($personLocked)
                        class="{{ $personInput }} @error('email') border-red-400 @enderror" />
                    @error('email')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field sheet-span-2">
                    <label>Address <span class="text-red-500">*</span></label>
                    <input wire:model="addressLine1" type="text" maxlength="150" @readonly($personLocked)
                        class="{{ $personInput }} @error('addressLine1') border-red-400 @enderror" />
                    @error('addressLine1')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>City <span class="text-red-500">*</span></label>
                    <input wire:model="city" type="text" maxlength="80" @readonly($personLocked)
                        class="{{ $personInput }} @error('city') border-red-400 @enderror" />
                    @error('city')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Province <span class="text-red-500">*</span></label>
                    <select wire:model.live="province" @disabled($personLocked) class="{{ $personInput }} @error('province') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($provinces as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('province')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field relative z-30">
                    <label>District <span class="text-red-500">*</span></label>
                    <x-searchable-select
                        model="electorateDistrict"
                        :value="$electorateDistrict"
                        :options="collect($electorateDistricts)->map(fn ($name) => ['id' => $name, 'label' => $name])->values()"
                        empty-label="Select district"
                        search-placeholder="Search district"
                        aria-label="District"
                        :disabled="$personLocked || $province === ''"
                        :input-class="$personInput.($errors->has('electorateDistrict') ? ' border-red-400' : '')"
                    />
                    @if($province === '' && ! $personLocked)
                    @endif
                    @error('electorateDistrict')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>GN division <span class="text-red-500">*</span></label>
                    <x-gn-division-picker
                        :suggestions="$gnDivisionSuggestions"
                        :value="$gnDivision"
                        :district="$electorateDistrict"
                        :input-class="$personInput.($errors->has('gnDivision') ? ' border-red-400' : '')"
                    />
                    @error('gnDivision')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Distance (km) <span class="text-red-500">*</span></label>
                    <input wire:model="distanceKm" type="number" min="0" step="0.1" @readonly($personLocked)
                        class="{{ $personInput }} @error('distanceKm') border-red-400 @enderror" />
                    @error('distanceKm')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Employment details</h3>
        <div class="sheet-body">
            <div class="sheet-grid">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Employee no.</label>
                    <input type="text" value="{{ $employeeNoPreview }}" readonly class="{{ $input }} bg-gray-100 font-mono" />
                    {{-- <p class="mt-1 text-xs text-gray-500">Issued when you save.</p> --}}
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Employment type <span class="text-red-500">*</span></label>
                    <select wire:model.live="type" class="{{ $input }} @error('type') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($types as $option)
                            <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                        @endforeach
                    </select>
                    @error('type')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Date of Join<span class="text-red-500">*</span></label>
                    <input wire:model.live="hireDate" type="date" class="{{ $input }} @error('hireDate') border-red-400 @enderror" />
                    @error('hireDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Date of appointment <span class="text-red-500">*</span></label>
                    <input wire:model="appointmentDate" type="date" class="{{ $input }} @error('appointmentDate') border-red-400 @enderror" />
                    @error('appointmentDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                @if($type === 'PROBATION')
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Confirmation due</label>
                        <input wire:model="confirmationDueDate" type="date" class="{{ $input }} @error('confirmationDueDate') border-red-400 @enderror" />
                        @error('confirmationDueDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">EPF no.</label>
                    <input type="text" value="{{ $epfNoPreview }}" readonly class="{{ $input }} bg-gray-100 font-mono" />
                    <p class="mt-1 text-xs text-gray-500">
                        {{ $isInternForEpf ? 'Not issued for intern.' : 'Issued when you save.' }}
                    </p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">
                        Employee category <span class="text-red-500">*</span>
                    </label>
                    <select wire:model.live="employeeCategoryId" class="{{ $input }} @error('employeeCategoryId') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($employeeCategories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }} </option>
                        @endforeach
                    </select>
                    @error('employeeCategoryId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @if ($categoryTimeStatus !== '')
                        {{-- <p class="mt-1 text-xs text-gray-600">{{ $categoryTimeStatus }}</p> --}}
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Employment Regulations</label>
                    <select wire:model="staffWorkCategoryId" class="{{ $input }} @error('staffWorkCategoryId') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($staffWorkCategories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }} ({{ $category->code }})</option>
                        @endforeach
                    </select>
                    @error('staffWorkCategoryId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                
                
                
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Department <span class="text-red-500">*</span></label>
                    <x-searchable-select
                        model="departmentId"
                        :value="$departmentId"
                        :options="$departments"
                        empty-label="Select"
                        aria-label="Department"
                        search-placeholder="Search department"
                        :input-class="$input.($errors->has('departmentId') ? ' border-red-400' : '')"
                    />
                    @error('departmentId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Section @if(count($sectionOptions) > 0)<span class="text-red-500">*</span>@endif</label>
                    @if($departmentId === null || $departmentId === '')
                        <select disabled class="{{ $input }} bg-gray-100">
                            <option value="">Select a department first</option>
                        </select>
                    @elseif(count($sectionOptions) === 0)
                        <input type="text" readonly value="No sections — using department" class="{{ $input }} bg-gray-100" />
                        @error('orgUnitId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @else
                        <x-searchable-select
                            model="sectionId"
                            :value="$sectionId"
                            :options="collect($sectionOptions)->map(fn ($unit) => ['id' => $unit['id'], 'label' => $unit['label']])->values()"
                            empty-label="Select"
                            aria-label="Section"
                            search-placeholder="Search section"
                            :input-class="$input.($errors->has('sectionId') || $errors->has('orgUnitId') ? ' border-red-400' : '')"
                        />
                        @error('sectionId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        @error('orgUnitId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Subsection @if(count($subsectionOptions) > 0)<span class="text-red-500">*</span>@endif</label>
                    @if($sectionId === null || $sectionId === '')
                        <select disabled class="{{ $input }} bg-gray-100">
                            <option value="">Select a section first</option>
                        </select>
                    @elseif(count($subsectionOptions) === 0)
                        <input type="text" readonly value="No subsections — using section" class="{{ $input }} bg-gray-100" />
                    @else
                        <x-searchable-select
                            model="subsectionId"
                            :value="$subsectionId"
                            :options="collect($subsectionOptions)->map(fn ($unit) => ['id' => $unit['id'], 'label' => $unit['label']])->values()"
                            empty-label="Select"
                            aria-label="Subsection"
                            search-placeholder="Search subsection"
                            :input-class="$input.($errors->has('subsectionId') ? ' border-red-400' : '')"
                        />
                        @error('subsectionId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Designation @if($type !== 'INTERN')<span class="text-red-500">*</span>@endif</label>
                    <x-searchable-select
                        model="designationId"
                        :value="$designationId"
                        :options="$designations"
                        empty-label="Select"
                        aria-label="Designation"
                        search-placeholder="Search designation"
                        :input-class="$input.($errors->has('designationId') ? ' border-red-400' : '')"
                    />
                    @error('designationId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Shift <span class="text-red-500">*</span></label>
                    <select wire:model="shiftId" class="{{ $input }} @error('shiftId') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($shifts as $shift)
                            <option value="{{ $shift->id }}">{{ $shift->code }} — {{ $shift->name }}</option>
                        @endforeach
                    </select>
                    @error('shiftId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">OT mode <span class="text-red-500">*</span></label>
                    <select wire:model="otMode" class="{{ $input }} @error('otMode') border-red-400 @enderror">
                        @foreach($otModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                        @endforeach
                    </select>
                    @error('otMode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @if ($categoryTimeStatus !== '')
                        {{-- <p class="mt-1 text-xs text-gray-600">{{ $categoryTimeStatus }}</p> --}}
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Late</label>
                    <select wire:model="lateDeduction" class="{{ $input }} @error('lateDeduction') border-red-400 @enderror">
                        <option value="YES">Yes</option>
                        <option value="NO">No</option>
                    </select>
                    @error('lateDeduction')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Early</label>
                    <select wire:model="eveningLate" class="{{ $input }} @error('eveningLate') border-red-400 @enderror">
                        <option value="YES">Yes</option>
                        <option value="NO">No</option>
                    </select>
                    @error('eveningLate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                {{-- <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Break available</label>
                    <select wire:model="breakAvailable" class="{{ $input }} @error('breakAvailable') border-red-400 @enderror">
                        <option value="DEFAULT">Default</option>
                        <option value="YES">Yes</option>
                        <option value="NO">No</option>
                    </select>
                    @error('breakAvailable')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div> --}}
                <div class="md:col-span-3 flex flex-wrap gap-4">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input wire:model.live="hrmisActive" type="checkbox" class="rounded border" /> HRMIS active
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input wire:model.live="attendanceActive" type="checkbox" class="rounded border" /> Attendance active
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input wire:model.live="payrollActive" type="checkbox" class="rounded border" /> Payroll active
                    </label>
                </div>
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Salary details</h3>
        <div class="sheet-body space-y-4">
            <div class="sheet-grid">
                <div class="sheet-field">
                    <label>Basic salary <span class="text-red-500">*</span></label>
                    <input wire:model.live.debounce.400ms="basicSalary" type="text" maxlength="25" inputmode="decimal" @readonly($type === 'INTERN')
                        class="{{ $input }} {{ $type === 'INTERN' ? 'bg-gray-100' : '' }} @error('basicSalary') border-red-400 @enderror" />
                    @if($type === 'INTERN')
                    @endif
                    @error('basicSalary')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>OT rate mode <span class="text-red-500">*</span></label>
                    <select wire:model.live.debounce.200ms="otRateMode" class="{{ $input }} @error('otRateMode') border-red-400 @enderror">
                        @foreach($otRateModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                        @endforeach
                    </select>
                    @error('otRateMode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Fixed OT rate @if($otRateMode === 'FIXED')<span class="text-red-500">*</span>@endif</label>
                    <input wire:model.live.debounce.400ms="otRate" type="text" maxlength="25" inputmode="decimal"
                        @readonly($otRateMode !== 'FIXED')
                        class="{{ $input }} {{ $otRateMode !== 'FIXED' ? 'bg-gray-100' : '' }} @error('otRate') border-red-400 @enderror" />
                    @error('otRate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Super OT Rate</label>
                    <input wire:model.live.debounce.400ms="superOtRate" type="text" maxlength="25" inputmode="decimal"
                        class="{{ $input }} @error('superOtRate') border-red-400 @enderror" />
                    @error('superOtRate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Attendance Allowance</label>
                    <select wire:model.live="attendanceTierCode" class="{{ $input }} @error('attendanceTierCode') border-red-400 @enderror">
                        <option value="">None</option>
                        @foreach($attendanceTiers as $tier)
                            <option value="{{ $tier['code'] }}">{{ $tier['label'] }}</option>
                        @endforeach
                    </select>
                    @error('attendanceTierCode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Performance allowance</label>
                    <input wire:model.live.debounce.400ms="performanceAmount" type="text" maxlength="25" inputmode="decimal"
                        class="{{ $input }} @error('performanceAmount') border-red-400 @enderror" />
                    @error('performanceAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Travel allowance</label>
                    <input wire:model.live.debounce.400ms="travelAmount" type="text" maxlength="25" inputmode="decimal"
                        class="{{ $input }} @error('travelAmount') border-red-400 @enderror" />
                    @error('travelAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field sheet-span-2">
                    <label>Allowance / deduction</label>
                    <div class="flex items-end gap-2">
                        <div class="min-w-0 flex-1">
                            <x-searchable-select
                                model="payDraftCode"
                                :value="$payDraftCode"
                                :options="$payComponentOptions"
                                empty-label="Select"
                                aria-label="Allowance or deduction"
                                search-placeholder="Search allowance or deduction"
                                :input-class="$input.($errors->has('payDraftCode') ? ' border-red-400' : '')"
                            />
                            @error('payDraftCode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="w-36 shrink-0">
                            <label class="mb-1 block text-[0.7rem] font-bold text-slate-600">Amount</label>
                            <input wire:model.live.debounce.400ms="payDraftAmount" type="text" maxlength="25" inputmode="decimal"
                                class="{{ $input }} @error('payDraftAmount') border-red-400 @enderror" />
                            @error('payDraftAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <button type="button"
                            wire:click="addPayComponentDraft"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:opacity-90"
                            title="Add allowance or deduction">+</button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-0 overflow-hidden rounded border border-slate-300 md:grid-cols-2">
                <div class="border-b border-slate-200 p-3 md:border-b-0 md:border-r">
                    <div class="space-y-2">
                        @foreach($salarySummaryRows as $row)
                            <div class="flex items-center justify-between gap-3 text-sm" wire:key="salary-summary-{{ $row['kind'] ?? 'base' }}-{{ $row['index'] ?? $row['label'] }}">
                                <div class="flex min-w-0 items-center gap-2">
                                    @if($row['removable'])
                                        <button type="button"
                                            wire:click="removePaySummaryItem('{{ $row['kind'] }}', {{ $row['index'] }})"
                                            class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded border border-red-300 text-xs text-red-600 hover:bg-red-50"
                                            title="Remove">×</button>
                                    @endif
                                    <span class="truncate font-medium text-slate-800">{{ $row['label'] }}</span>
                                </div>
                                <span class="shrink-0 font-mono text-slate-700">{{ \App\Support\MoneyDisplay::format($row['amount']) }}</span>
                            </div>
                        @endforeach
                        <div class="mt-2 flex items-center justify-between border-t border-slate-200 pt-2 text-sm font-semibold">
                            <span>Total salary</span>
                            <span class="font-mono">{{ \App\Support\MoneyDisplay::format($totalSalaryPreview) }}</span>
                        </div>
                    </div>
                </div>
                <div class="space-y-3 p-3">
                    <div class="space-y-2">
                        <label class="flex flex-wrap items-center gap-2 text-sm text-gray-700">
                            <span class="w-20">Hostel</span>
                            <input wire:model.live="hostelAvailable" type="checkbox" class="rounded border" />
                            @if($hostelAvailable)
                                <span class="font-mono text-slate-800">{{ $hostelPaidAmount !== '' ? \App\Support\MoneyDisplay::format($hostelPaidAmount) : 'No rate set' }}</span>
                            @endif
                        </label>
                        @error('hostelPaidAmount')<p class="text-xs text-red-500">{{ $message }}</p>@enderror

                        <label class="flex flex-wrap items-center gap-2 text-sm text-gray-700">
                            <span class="w-20">Breakfast</span>
                            <input wire:model.live="foodBreakfast" type="checkbox" class="rounded border" />
                            @if($foodBreakfast)
                                <span class="font-mono text-slate-800">{{ $breakfastAmount !== '' ? \App\Support\MoneyDisplay::format($breakfastAmount) : 'No rate set' }}</span>
                            @endif
                        </label>
                        @error('breakfastAmount')<p class="text-xs text-red-500">{{ $message }}</p>@enderror

                        <label class="flex flex-wrap items-center gap-2 text-sm text-gray-700">
                            <span class="w-20">Lunch</span>
                            <input wire:model.live="foodLunch" type="checkbox" class="rounded border" />
                            @if($foodLunch)
                                <span class="font-mono text-slate-800">{{ $lunchAmount !== '' ? \App\Support\MoneyDisplay::format($lunchAmount) : 'No rate set' }}</span>
                            @endif
                        </label>
                        @error('lunchAmount')<p class="text-xs text-red-500">{{ $message }}</p>@enderror

                        <label class="flex flex-wrap items-center gap-2 text-sm text-gray-700">
                            <span class="w-20">Dinner</span>
                            <input wire:model.live="foodDinner" type="checkbox" class="rounded border" />
                            @if($foodDinner)
                                <span class="font-mono text-slate-800">{{ $dinnerAmount !== '' ? \App\Support\MoneyDisplay::format($dinnerAmount) : 'No rate set' }}</span>
                            @endif
                        </label>
                        @error('dinnerAmount')<p class="text-xs text-red-500">{{ $message }}</p>@enderror

                        @if($foodBreakfast || $foodLunch || $foodDinner)
                            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-2 text-sm font-semibold text-gray-700">
                                <span class="w-20">Meals</span>
                                <span class="font-mono text-slate-800">{{ $mealsAmount !== '' ? \App\Support\MoneyDisplay::format($mealsAmount) : 'No rate set' }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">hhtails</h4>
            <label class="mb-4 flex items-center gap-2 text-sm text-gray-700">
                <input wire:model.live="isCash" type="checkbox" class="rounded border" /> Paid in cash (no bank account)
            </label>

            @unless($isCash)
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Bank <span class="text-red-500">*</span></label>
                        <select wire:model.live="bankId" class="{{ $input }} @error('bankId') border-red-400 @enderror">
                            <option value="">Select</option>
                            @foreach($banks as $bank)
                                <option value="{{ $bank->id }}">{{ $bank->name }}</option>
                            @endforeach
                        </select>
                        @error('bankId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Branch <span class="text-red-500">*</span></label>
                        <select wire:model="bankBranchId" class="{{ $input }} @error('bankBranchId') border-red-400 @enderror">
                            <option value="">Select</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        @error('bankBranchId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Account number <span class="text-red-500">*</span></label>
                        <input wire:model="accountNo" type="text" maxlength="30" class="{{ $input }} @error('accountNo') border-red-400 @enderror" />
                        @error('accountNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endunless

            @if($attendanceActive)
                <h4 class="mb-2 mt-6 text-xs font-semibold uppercase tracking-wide text-gray-500">Fingerprint device</h4>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Fingerprint ID</label>
                        <input wire:model="deviceUserId" type="number" min="1" class="{{ $input }} @error('deviceUserId') border-red-400 @enderror" />
                        @error('deviceUserId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        @error('deviceGroup')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="sheet-section" wire:key="hire-emergency-section">
        <h3 class="sheet-title">Emergency contact details</h3>
        <div class="sheet-body space-y-3">
            {{-- <p class="text-xs text-slate-500">At least one contact is required. Click + to add.</p> --}}
            @error('emergencyContacts')<p class="text-xs text-red-500">{{ $message }}</p>@enderror

            <div class="overflow-x-auto rounded border border-slate-200">
                <table class="w-full table-compact text-sm">
                    <thead class="erp-thead border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Name</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Relationship</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Phone</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Address</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($emergencyContacts as $index => $contact)
                            <tr class="border-t" wire:key="emergency-row-{{ $index }}-{{ $contact['phone'] }}">
                                <td class="px-3 py-2 text-gray-700">{{ $contact['name'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $contact['relationship'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $contact['phone'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ ($contact['address'] ?? '') !== '' ? $contact['address'] : '—' }}</td>
                                <td class="px-3 py-2 text-right">
                                    <x-action-icon-button variant="remove" label="Remove emergency contact" wire:click="removeEmergencyContact({{ $index }})" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-3 text-center text-sm text-gray-500">No emergency contacts added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex justify-end">
                <button type="button"
                    wire:click="openAddEmergency"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:opacity-90"
                    title="Add emergency contact">+</button>
            </div>

            @if($showEmergencyForm)
                <div class="rounded border border-slate-200 bg-slate-50 p-3" wire:key="hire-emergency-form">
                    <div class="sheet-grid">
                        <div class="sheet-field">
                            <label>Name <span class="text-red-500">*</span></label>
                            <input wire:model="emergencyName" type="text" maxlength="150" class="{{ $input }} @error('emergencyName') border-red-400 @enderror" />
                            @error('emergencyName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Relationship <span class="text-red-500">*</span></label>
                            <select wire:model="emergencyRelationship" class="{{ $input }} @error('emergencyRelationship') border-red-400 @enderror">
                                <option value="">Select</option>
                                @foreach($relationships as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @error('emergencyRelationship')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Phone <span class="text-red-500">*</span></label>
                            <input wire:model="emergencyPhone" type="text" maxlength="10" inputmode="tel" class="{{ $input }} @error('emergencyPhone') border-red-400 @enderror" />
                            @error('emergencyPhone')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Address</label>
                            <input wire:model="emergencyAddress" type="text" maxlength="255" class="{{ $input }} @error('emergencyAddress') border-red-400 @enderror" />
                            @error('emergencyAddress')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" wire:click="closeEmergencyForm" class="rounded border px-3 py-1.5 text-sm text-gray-700 hover:bg-white">Cancel</button>
                        <button type="button"
                            wire:click="addEmergencyContact"
                            wire:loading.attr="disabled"
                            wire:target="addEmergencyContact"
                            class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90 disabled:opacity-50">Save</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="sheet-section" wire:key="hire-dependents-section">
        <h3 class="sheet-title">Dependents</h3>
        <div class="sheet-body space-y-3">
            <div class="overflow-x-auto rounded border border-slate-200">
                <table class="w-full table-compact text-sm">
                    <thead class="erp-thead border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Name</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Relationship</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Date of birth</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($dependents as $index => $row)
                            <tr class="border-t" wire:key="dependent-row-{{ $index }}">
                                <td class="px-3 py-2 text-gray-700">{{ $row['name'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $row['relationship'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ ($row['date_of_birth'] ?? '') !== '' ? $row['date_of_birth'] : '—' }}</td>
                                <td class="px-3 py-2 text-right">
                                    <x-action-icon-button variant="remove" label="Remove dependent" wire:click="removeDependent({{ $index }})" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-3 text-center text-sm text-gray-500">No dependents added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end">
                <button type="button" wire:click="openAddDependent"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:opacity-90"
                    title="Add dependent">+</button>
            </div>
            @if($relatedFormKind === 'dependent')
                <div class="rounded border border-slate-200 bg-slate-50 p-3" wire:key="hire-dependent-form">
                    <div class="sheet-grid">
                        <div class="sheet-field">
                            <label>Name <span class="text-red-500">*</span></label>
                            <input wire:model="relatedName" type="text" maxlength="150" class="{{ $input }} @error('relatedName') border-red-400 @enderror" />
                            @error('relatedName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Relationship <span class="text-red-500">*</span></label>
                            <select wire:model="relatedRelationship" class="{{ $input }} @error('relatedRelationship') border-red-400 @enderror">
                                <option value="">Select</option>
                                @foreach($relationships as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @error('relatedRelationship')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Date of birth</label>
                            <input wire:model="relatedDateOfBirth" type="date" class="{{ $input }} @error('relatedDateOfBirth') border-red-400 @enderror" />
                            @error('relatedDateOfBirth')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" wire:click="closeRelatedForm" class="rounded border px-3 py-1.5 text-sm text-gray-700 hover:bg-white">Cancel</button>
                        <button type="button" wire:click="addRelatedRow" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Save</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="sheet-section" wire:key="hire-qualifications-section">
        <h3 class="sheet-title">Qualifications</h3>
        <div class="sheet-body space-y-3">
            <div class="overflow-x-auto rounded border border-slate-200">
                <table class="w-full table-compact text-sm">
                    <thead class="erp-thead border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Type</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Institute</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Title</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Year</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($qualifications as $index => $row)
                            <tr class="border-t" wire:key="qualification-row-{{ $index }}">
                                <td class="px-3 py-2 text-gray-700">{{ $row['type'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $row['institute'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $row['title'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ ($row['year'] ?? '') !== '' ? $row['year'] : '—' }}</td>
                                <td class="px-3 py-2 text-right">
                                    <x-action-icon-button variant="remove" label="Remove qualification" wire:click="removeQualification({{ $index }})" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-3 text-center text-sm text-gray-500">No qualifications added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end">
                <button type="button" wire:click="openAddQualification"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:opacity-90"
                    title="Add qualification">+</button>
            </div>
            @if($relatedFormKind === 'qualification')
                <div class="rounded border border-slate-200 bg-slate-50 p-3" wire:key="hire-qualification-form">
                    <div class="sheet-grid">
                        <div class="sheet-field">
                            <label>Type <span class="text-red-500">*</span></label>
                            <input wire:model="relatedType" type="text" maxlength="50" class="{{ $input }} @error('relatedType') border-red-400 @enderror" />
                            @error('relatedType')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Institute <span class="text-red-500">*</span></label>
                            <input wire:model="relatedInstitute" type="text" maxlength="150" class="{{ $input }} @error('relatedInstitute') border-red-400 @enderror" />
                            @error('relatedInstitute')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Title <span class="text-red-500">*</span></label>
                            <input wire:model="relatedTitle" type="text" maxlength="150" class="{{ $input }} @error('relatedTitle') border-red-400 @enderror" />
                            @error('relatedTitle')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Year</label>
                            <input wire:model="relatedYear" type="number" min="1900" max="2100" class="{{ $input }} @error('relatedYear') border-red-400 @enderror" />
                            @error('relatedYear')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" wire:click="closeRelatedForm" class="rounded border px-3 py-1.5 text-sm text-gray-700 hover:bg-white">Cancel</button>
                        <button type="button" wire:click="addRelatedRow" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Save</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="sheet-section" wire:key="hire-experience-section">
        <h3 class="sheet-title">Experience</h3>
        <div class="sheet-body space-y-3">
            <div class="overflow-x-auto rounded border border-slate-200">
                <table class="w-full table-compact text-sm">
                    <thead class="erp-thead border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Employer</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Job title</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">From</th>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">To</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-600"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($experiences as $index => $row)
                            <tr class="border-t" wire:key="experience-row-{{ $index }}">
                                <td class="px-3 py-2 text-gray-700">{{ $row['employer'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $row['job_title'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ $row['from_date'] }}</td>
                                <td class="px-3 py-2 text-gray-700">{{ ($row['to_date'] ?? '') !== '' ? $row['to_date'] : 'Present' }}</td>
                                <td class="px-3 py-2 text-right">
                                    <x-action-icon-button variant="remove" label="Remove experience" wire:click="removeExperience({{ $index }})" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-3 text-center text-sm text-gray-500">No experience added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end">
                <button type="button" wire:click="openAddExperience"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:opacity-90"
                    title="Add experience">+</button>
            </div>
            @if($relatedFormKind === 'experience')
                <div class="rounded border border-slate-200 bg-slate-50 p-3" wire:key="hire-experience-form">
                    <div class="sheet-grid">
                        <div class="sheet-field">
                            <label>Employer <span class="text-red-500">*</span></label>
                            <input wire:model="relatedEmployer" type="text" maxlength="150" class="{{ $input }} @error('relatedEmployer') border-red-400 @enderror" />
                            @error('relatedEmployer')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Job title <span class="text-red-500">*</span></label>
                            <input wire:model="relatedJobTitle" type="text" maxlength="150" class="{{ $input }} @error('relatedJobTitle') border-red-400 @enderror" />
                            @error('relatedJobTitle')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>From <span class="text-red-500">*</span></label>
                            <input wire:model="relatedFromDate" type="date" class="{{ $input }} @error('relatedFromDate') border-red-400 @enderror" />
                            @error('relatedFromDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>To</label>
                            <input wire:model="relatedToDate" type="date" class="{{ $input }} @error('relatedToDate') border-red-400 @enderror" />
                            @error('relatedToDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" wire:click="closeRelatedForm" class="rounded border px-3 py-1.5 text-sm text-gray-700 hover:bg-white">Cancel</button>
                        <button type="button" wire:click="addRelatedRow" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Save</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-end gap-3 rounded border border-slate-200 bg-white px-4 py-3 shadow-sm">
        <a href="{{ route('employees.index') }}" class="rounded border px-4 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cancel</a>
        <button type="button" wire:click="goToReview" wire:loading.attr="disabled" wire:target="goToReview"
            @disabled($formLocked)
            class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">Review</button>
    </div>
    </fieldset>
    @else
    @php $reviewInput = $input.' bg-gray-100'; @endphp
    @foreach($review as $sectionTitle => $fields)
        <div class="sheet-section">
            <h3 class="sheet-title">{{ $sectionTitle }}</h3>
            <div class="sheet-body">
                <div class="sheet-grid">
                    @foreach($fields as $label => $value)
                        <div @class([
                            'sheet-field',
                            'sheet-span-2' => in_array($label, ['Permanent address', 'Emergency contacts', 'Dependents', 'Qualifications', 'Experience', 'Earnings', 'Deductions', 'Bank', 'Branch', 'Account number'], true),
                            'sheet-row-start' => $label === 'Bank',
                        ])>
                            <label>{{ $label }}</label>
                            <input type="text" value="{{ $value }}" readonly tabindex="-1" class="{{ $reviewInput }}" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded border border-slate-200 bg-white px-4 py-3 shadow-sm">
        <button type="button" wire:click="back" class="rounded border px-4 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Back</button>
        <div class="flex gap-2">
            <a href="{{ route('employees.index') }}" class="rounded border px-4 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cancel</a>
            <button type="button" wire:click="hire" wire:loading.attr="disabled" wire:target="hire"
                class="rounded bg-green-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50">Submit</button>
        </div>
    </div>
    @endif
</div>
