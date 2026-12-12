@php
    $input = 'w-full rounded border border-slate-300 bg-white px-2 py-1 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500';
@endphp

<style>
    .hire-sheet { font-size: 0.8125rem; color: #111; }
    .hire-sheet .sheet-section { margin: 0 0 0.65rem; border: 1px solid #c5d0dc; overflow: hidden; border-radius: 2px; background: #fff; }
    .hire-sheet .sheet-title { background: #2A527A; color: #fff; font-weight: 700; font-size: 0.75rem; padding: 0.4rem 0.55rem; margin: 0; }
    .hire-sheet .sheet-body { padding: 0.75rem; }
    .hire-sheet .sheet-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.65rem 0.75rem; }
    @media (max-width: 1024px) { .hire-sheet .sheet-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 640px) { .hire-sheet .sheet-grid { grid-template-columns: 1fr; } }
    .hire-sheet .sheet-field label { display: block; margin-bottom: 0.2rem; font-size: 0.7rem; font-weight: 700; color: #334155; }
    .hire-sheet .sheet-span-2 { grid-column: span 2; }
    .hire-sheet .sheet-span-4 { grid-column: 1 / -1; }
</style>

<div class="hire-sheet mx-auto max-w-[1280px]">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-semibold text-slate-800">{{ $step === 5 ? 'Review employee' : 'Add employee' }}</h2>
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
                    <label>NIC</label>
                    <input wire:model="nic" type="text" maxlength="20" class="{{ $input }} @error('nic') border-red-400 @enderror" />
                    @error('nic')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Passport no. (if no NIC)</label>
                    <input wire:model="passportNo" type="text" maxlength="20" class="{{ $input }} @error('passportNo') border-red-400 @enderror" />
                    @error('passportNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field flex items-end">
                    <button type="button" wire:click="lookupIdentity" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">
                        Look up
                    </button>
                </div>
            </div>

            @if($alreadyEmployedMessage !== '')
                <div class="mt-3 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    {{ $alreadyEmployedMessage }}
                    @if($alreadyEmployedId)
                        <a href="{{ route('employees.show', $alreadyEmployedId) }}" class="font-medium text-blue-700 underline">Open profile</a>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Personal details</h3>
        <div class="sheet-body">

            @if($mode === 'REJOIN')
                <p class="mb-3 rounded bg-blue-50 px-3 py-2 text-xs text-blue-800">This person worked here before. They will be rejoined with a new employee number.</p>
            @elseif($existingPersonId)
                <p class="mb-3 rounded bg-blue-50 px-3 py-2 text-xs text-blue-800">This person is already in the system. Their details are filled in below.</p>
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
                    <input wire:model.live.debounce.400ms="fullName" type="text" maxlength="150" class="{{ $input }} @error('fullName') border-red-400 @enderror" />
                    @error('fullName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Name with initials <span class="text-red-500">*</span></label>
                    <input wire:model="nameWithInitials" type="text" maxlength="150" class="{{ $input }} @error('nameWithInitials') border-red-400 @enderror" />
                    @error('nameWithInitials')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Calling name <span class="text-red-500">*</span></label>
                    <input wire:model="callingName" type="text" maxlength="100" class="{{ $input }} @error('callingName') border-red-400 @enderror" />
                    @error('callingName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Date of birth <span class="text-red-500">*</span></label>
                    <input wire:model.live="dateOfBirth" type="date" @readonly($identityLocked)
                        class="{{ $input }} {{ $identityLocked ? 'bg-gray-100' : '' }} @error('dateOfBirth') border-red-400 @enderror" />
                    @error('dateOfBirth')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Planned resign date</label>
                    <input type="text" value="{{ $plannedResignDate }}" readonly class="{{ $input }} bg-gray-100" />
                </div>
                <div class="sheet-field">
                    <label>Gender <span class="text-red-500">*</span></label>
                    <select wire:model="gender" @disabled($identityLocked) class="{{ $input }} {{ $identityLocked ? 'bg-gray-100' : '' }} @error('gender') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($genders as $option)
                            <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                        @endforeach
                    </select>
                    @error('gender')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Marital status <span class="text-red-500">*</span></label>
                    <select wire:model="maritalStatus" class="{{ $input }} @error('maritalStatus') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($maritalStatuses as $option)
                            <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                        @endforeach
                    </select>
                    @error('maritalStatus')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Nationality <span class="text-red-500">*</span></label>
                    <select wire:model="nationality" class="{{ $input }} @error('nationality') border-red-400 @enderror">
                        @foreach($nationalities as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('nationality')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Region <span class="text-red-500">*</span></label>
                    <select wire:model="region" class="{{ $input }} @error('region') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($regions as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('region')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Arrive from <span class="text-red-500">*</span></label>
                    <select wire:model="arriveWorkFrom" class="{{ $input }} @error('arriveWorkFrom') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($arriveWorkFromOptions as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    @error('arriveWorkFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Driving licence no.</label>
                    <input wire:model="drivingLicenceNo" type="text" maxlength="50" class="{{ $input }} @error('drivingLicenceNo') border-red-400 @enderror" />
                    @error('drivingLicenceNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Mobile <span class="text-red-500">*</span></label>
                    <input wire:model="mobile" type="text" maxlength="10" class="{{ $input }} @error('mobile') border-red-400 @enderror" />
                    @error('mobile')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Landline no.</label>
                    <input wire:model="landlineNo" type="text" maxlength="10" class="{{ $input }} @error('landlineNo') border-red-400 @enderror" />
                    @error('landlineNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Office no.</label>
                    <input wire:model="officeNo" type="text" maxlength="10" class="{{ $input }} @error('officeNo') border-red-400 @enderror" />
                    @error('officeNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Email</label>
                    <input wire:model="email" type="email" maxlength="150" class="{{ $input }} @error('email') border-red-400 @enderror" />
                    @error('email')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field sheet-span-2">
                    <label>Address <span class="text-red-500">*</span></label>
                    <input wire:model="addressLine1" type="text" maxlength="150" class="{{ $input }} @error('addressLine1') border-red-400 @enderror" />
                    @error('addressLine1')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>City <span class="text-red-500">*</span></label>
                    <input wire:model="city" type="text" maxlength="80" class="{{ $input }} @error('city') border-red-400 @enderror" />
                    @error('city')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Province <span class="text-red-500">*</span></label>
                    <select wire:model.live="province" class="{{ $input }} @error('province') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($provinces as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('province')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>District <span class="text-red-500">*</span></label>
                    <x-searchable-select
                        model="electorateDistrict"
                        :value="$electorateDistrict"
                        :options="collect($electorateDistricts)->map(fn ($name) => ['id' => $name, 'label' => $name])->values()"
                        empty-label="Select district"
                        search-placeholder="Search district"
                        aria-label="District"
                        :input-class="$input.($errors->has('electorateDistrict') ? ' border-red-400' : '')"
                    />
                    @error('electorateDistrict')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>GN division <span class="text-red-500">*</span></label>
                    <x-gn-division-picker
                        :suggestions="$gnDivisionSuggestions"
                        :value="$gnDivision"
                        :district="$electorateDistrict"
                        :input-class="$input.($errors->has('gnDivision') ? ' border-red-400' : '')"
                    />
                    @error('gnDivision')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Distance (km)</label>
                    <input wire:model="distanceKm" type="number" min="0" step="0.1" class="{{ $input }} @error('distanceKm') border-red-400 @enderror" />
                    @error('distanceKm')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Emergency contact details</h3>
        <div class="sheet-body">
            <div class="mb-2 flex items-center justify-between">
                <p class="text-xs text-slate-500">At least one contact is required.</p>
                <x-action-icon-button variant="add" label="Add emergency contact" wire:click="addEmergencyContact" />
            </div>
            @error('emergencyContacts')<p class="mb-2 text-xs text-red-500">{{ $message }}</p>@enderror
            <div class="space-y-3">
                @foreach($emergencyContacts as $index => $contact)
                    <div class="sheet-grid" wire:key="emergency-contact-{{ $index }}">
                        <div class="sheet-field">
                            <label>Name @if($index === 0)<span class="text-red-500">*</span>@endif</label>
                            <input wire:model="emergencyContacts.{{ $index }}.name" type="text" maxlength="150" class="{{ $input }} @error('emergencyContacts.'.$index.'.name') border-red-400 @enderror" />
                            @error('emergencyContacts.'.$index.'.name')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Relationship @if($index === 0)<span class="text-red-500">*</span>@endif</label>
                            <select wire:model="emergencyContacts.{{ $index }}.relationship" class="{{ $input }} @error('emergencyContacts.'.$index.'.relationship') border-red-400 @enderror">
                                <option value="">Select</option>
                                @foreach($relationships as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                            @error('emergencyContacts.'.$index.'.relationship')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field">
                            <label>Phone @if($index === 0)<span class="text-red-500">*</span>@endif</label>
                            <input wire:model="emergencyContacts.{{ $index }}.phone" type="text" maxlength="10" class="{{ $input }} @error('emergencyContacts.'.$index.'.phone') border-red-400 @enderror" />
                            @error('emergencyContacts.'.$index.'.phone')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sheet-field flex items-end">
                            @if(count($emergencyContacts) > 1)
                                <x-action-icon-button variant="remove" label="Remove emergency contact" wire:click="removeEmergencyContact({{ $index }})" />
                            @endif
                        </div>
                    </div>
                @endforeach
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
                    <label class="mb-1 block text-xs font-medium text-gray-600">Type <span class="text-red-500">*</span></label>
                    <select wire:model.live="type" class="{{ $input }} @error('type') border-red-400 @enderror">
                        <option value="">Select</option>
                        @foreach($types as $option)
                            <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                        @endforeach
                    </select>
                    @error('type')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Hire date <span class="text-red-500">*</span></label>
                    <input wire:model.live="hireDate" type="date" class="{{ $input }} @error('hireDate') border-red-400 @enderror" />
                    @error('hireDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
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
                        <p class="mt-1 text-xs text-gray-600">{{ $categoryTimeStatus }}</p>
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Office / shop category</label>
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
                    <label class="mb-1 block text-xs font-medium text-gray-600">Section / subsection <span class="text-red-500">*</span></label>
                    @if($departmentId === null || $departmentId === '')
                        <select disabled class="{{ $input }} bg-gray-100">
                            <option value="">Select a department first</option>
                        </select>
                    @elseif(count($sectionOptions) === 0)
                        <input type="text" readonly value="Department has no sections — using department" class="{{ $input }} bg-gray-100" />
                        @error('orgUnitId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @else
                        <x-searchable-select
                            model="orgUnitId"
                            :value="$orgUnitId"
                            :options="collect($sectionOptions)->map(fn ($unit) => ['id' => $unit['id'], 'label' => $unit['label']])->values()"
                            empty-label="Select"
                            aria-label="Section or subsection"
                            search-placeholder="Search section"
                            :input-class="$input.($errors->has('orgUnitId') ? ' border-red-400' : '')"
                        />
                        @error('orgUnitId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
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
                        <option value="DEFAULT">Default</option>
                        @foreach($otModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                        @endforeach
                    </select>
                    @error('otMode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @if ($categoryTimeStatus !== '')
                        <p class="mt-1 text-xs text-gray-600">{{ $categoryTimeStatus }}</p>
                    @endif
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Morning late</label>
                    <select wire:model="lateDeduction" class="{{ $input }} @error('lateDeduction') border-red-400 @enderror">
                        <option value="DEFAULT">Default</option>
                        <option value="YES">Yes</option>
                        <option value="NO">No</option>
                    </select>
                    @error('lateDeduction')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Evening late</label>
                    <select wire:model="eveningLate" class="{{ $input }} @error('eveningLate') border-red-400 @enderror">
                        <option value="DEFAULT">Default</option>
                        <option value="YES">Yes</option>
                        <option value="NO">No</option>
                    </select>
                    @error('eveningLate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Break available</label>
                    <select wire:model="breakAvailable" class="{{ $input }} @error('breakAvailable') border-red-400 @enderror">
                        <option value="DEFAULT">Default</option>
                        <option value="YES">Yes</option>
                        <option value="NO">No</option>
                    </select>
                    @error('breakAvailable')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="sheet-section">
        <h3 class="sheet-title">Salary details</h3>
        <div class="sheet-body">
            <div class="sheet-grid mb-4">
                <div class="sheet-field">
                    <label>Basic salary <span class="text-red-500">*</span></label>
                    <input wire:model.live="basicSalary" type="text" maxlength="25" inputmode="decimal" @readonly($type === 'INTERN')
                        class="{{ $input }} {{ $type === 'INTERN' ? 'bg-gray-100' : '' }} @error('basicSalary') border-red-400 @enderror" />
                    @if($type === 'INTERN')
                        <p class="mt-1 text-xs text-gray-500">Interns are hired at zero basic salary.</p>
                    @endif
                    @error('basicSalary')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>OT rate mode <span class="text-red-500">*</span></label>
                    <select wire:model.live="otRateMode" class="{{ $input }} @error('otRateMode') border-red-400 @enderror">
                        @foreach($otRateModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                        @endforeach
                    </select>
                    @error('otRateMode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                @if($otRateMode === 'FIXED')
                    <div class="sheet-field">
                        <label>Fixed OT rate <span class="text-red-500">*</span></label>
                        <input wire:model.live="otRate" type="text" maxlength="25" inputmode="decimal" class="{{ $input }} @error('otRate') border-red-400 @enderror" />
                        @error('otRate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                @endif
                <div class="sheet-field">
                    <label>Attendance tier</label>
                    <select wire:model.live="attendanceTierCode" class="{{ $input }} @error('attendanceTierCode') border-red-400 @enderror">
                        <option value="">None</option>
                        @foreach($attendanceTiers as $tier)
                            <option value="{{ $tier['code'] }}">{{ $tier['label'] }}</option>
                        @endforeach
                    </select>
                    @error('attendanceTierCode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
                <div class="sheet-field">
                    <label>Total salary</label>
                    <input type="text" value="{{ $totalSalaryPreview }}" readonly class="{{ $input }} bg-gray-100 font-mono" />
                </div>
            </div>

            <div class="mb-2 mt-2 flex items-center justify-between">
                <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Earnings</h4>
                <x-action-icon-button variant="add" label="Add earning" wire:click="addEarningComponent" />
            </div>
            <div class="mb-6 space-y-3">
                @foreach($earningComponents as $index => $row)
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2" wire:key="earning-component-{{ $index }}">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Earning</label>
                            <x-searchable-select
                                model="earningComponents.{{ $index }}.code"
                                :value="$row['code'] ?? ''"
                                :options="$attachableEarningComponents->map(fn ($c) => [
                                    'id' => $c->code,
                                    'label' => $c->name,
                                ])->values()"
                                empty-label="Select"
                                aria-label="Earning component"
                                search-placeholder="Search earning"
                                :input-class="$input.($errors->has('earningComponents.'.$index.'.code') ? ' border-red-400' : '')"
                            />
                            @error('earningComponents.'.$index.'.code')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex gap-2">
                            <div class="min-w-0 flex-1">
                                <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                                <input wire:model.live="earningComponents.{{ $index }}.amount" type="text" maxlength="25" inputmode="decimal" class="{{ $input }} @error('earningComponents.'.$index.'.amount') border-red-400 @enderror" />
                                @error('earningComponents.'.$index.'.amount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            @if(count($earningComponents) > 1)
                                <div class="flex items-end pb-0.5">
                                    <x-action-icon-button variant="remove" label="Remove earning" wire:click="removeEarningComponent({{ $index }})" />
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mb-2 mt-2 flex items-center justify-between">
                <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Deductions</h4>
                <x-action-icon-button variant="add" label="Add deduction" wire:click="addDeductionComponent" />
            </div>
            <div class="mb-6 space-y-3">
                @foreach($deductionComponents as $index => $row)
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2" wire:key="deduction-component-{{ $index }}">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Deduction</label>
                            <x-searchable-select
                                model="deductionComponents.{{ $index }}.code"
                                :value="$row['code'] ?? ''"
                                :options="$attachableDeductionComponents->map(fn ($c) => [
                                    'id' => $c->code,
                                    'label' => $c->code.' — '.$c->name,
                                ])->values()"
                                empty-label="Select"
                                aria-label="Deduction component"
                                search-placeholder="Search deduction"
                                :input-class="$input.($errors->has('deductionComponents.'.$index.'.code') ? ' border-red-400' : '')"
                            />
                            @error('deductionComponents.'.$index.'.code')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="flex gap-2">
                            <div class="min-w-0 flex-1">
                                <label class="mb-1 block text-xs font-medium text-gray-600">Amount</label>
                                <input wire:model.live="deductionComponents.{{ $index }}.amount" type="text" maxlength="25" inputmode="decimal" class="{{ $input }} @error('deductionComponents.'.$index.'.amount') border-red-400 @enderror" />
                                @error('deductionComponents.'.$index.'.amount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            @if(count($deductionComponents) > 1)
                                <div class="flex items-end pb-0.5">
                                    <x-action-icon-button variant="remove" label="Remove deduction" wire:click="removeDeductionComponent({{ $index }})" />
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Hostel and meals</h4> --}}
            <div class="mb-6 flex flex-wrap items-center gap-6">

                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input wire:model.live="hostelAvailable" type="checkbox" class="rounded border" />
                    Hostel available
                </label>
            
                @if($hostelAvailable)
                    <div class="flex items-center gap-2">
                        <label class="text-xs font-medium text-gray-600">
                            Hostel paid amount <span class="text-red-500">*</span>
                        </label>
                        <div>
                            <input wire:model.live="hostelPaidAmount"
                                   type="text"
                                   maxlength="25"
                                   inputmode="decimal"
                                   class="{{ $input }} @error('hostelPaidAmount') border-red-400 @enderror" />
                            @error('hostelPaidAmount')
                                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                @endif
            
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input wire:model="foodBreakfast" type="checkbox" class="rounded border" />
                    Breakfast
                </label>
            
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input wire:model="foodLunch" type="checkbox" class="rounded border" />
                    Lunch
                </label>
            
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input wire:model="foodDinner" type="checkbox" class="rounded border" />
                    Dinner
                </label>
            
            </div>

            <h4 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Bank details</h4>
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
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Account holder name <span class="text-red-500">*</span></label>
                        <input wire:model="accountName" type="text" maxlength="150" class="{{ $input }} @error('accountName') border-red-400 @enderror" />
                        @error('accountName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endunless

            @if($attendanceActive)
                <h4 class="mb-2 mt-6 text-xs font-semibold uppercase tracking-wide text-gray-500">Fingerprint device</h4>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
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
                        <label class="mb-1 block text-xs font-medium text-gray-600">Fingerprint ID <span class="text-red-500">*</span></label>
                        <input wire:model="deviceUserId" type="number" min="1" class="{{ $input }} @error('deviceUserId') border-red-400 @enderror" />
                        @error('deviceUserId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>
            @endif
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-end gap-3 rounded border border-slate-200 bg-white px-4 py-3 shadow-sm">
        <a href="{{ route('employees.index') }}" class="rounded border px-4 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Cancel</a>
        <button type="button" wire:click="goToReview" wire:loading.attr="disabled" wire:target="goToReview"
            class="rounded bg-blue-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50">Review</button>
    </div>
    @else
    <div class="sheet-section">
        <h3 class="sheet-title">Review</h3>
        <div class="sheet-body">
            <p class="mb-3 rounded bg-blue-50 px-3 py-2 text-xs text-blue-800">The employee number will be issued when you save.</p>
            <div class="sheet-grid">
                @foreach($review as $label => $value)
                    <div class="sheet-field">
                        <label>{{ $label }}</label>
                        <div class="rounded border border-slate-200 bg-slate-50 px-2 py-1 text-sm text-slate-800">{{ $value }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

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
