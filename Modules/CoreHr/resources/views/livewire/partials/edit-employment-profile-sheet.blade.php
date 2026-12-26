@php
    $ctrl = 'w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800 focus:border-[var(--color-erp-accent)] focus:outline-none focus:ring-1 focus:ring-[var(--color-erp-accent)] disabled:bg-slate-100 disabled:text-slate-500';
@endphp

<div class="profile-sheet space-y-3">
    @include('corehr::partials.action-feedback')

    <section class="profile-section">
        <h3 class="profile-section-title">Employment details</h3>
        <div class="profile-grid">
            <x-profile-field label="Employee no.">
                <input type="text" value="{{ $employment->employee_no }}" disabled class="{{ $ctrl }} cursor-not-allowed bg-slate-100 font-mono" />
            </x-profile-field>
            <x-profile-field label="Pay group">
                <select wire:model.live="payGroupId" class="{{ $ctrl }}">
                    <option value="">Use category pay group</option>
                    @foreach ($payGroups as $payGroup)
                        <option value="{{ $payGroup->id }}">{{ $payGroup->name }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="EPF no.">
                @if ($type === 'INTERN')
                    <input type="text" value="" disabled class="{{ $ctrl }} cursor-not-allowed bg-slate-100" placeholder="Not used for intern" />
                @elseif ($epfNoLocked)
                    <input type="text" value="{{ $epfNo }}" disabled class="{{ $ctrl }} cursor-not-allowed bg-slate-100 font-mono" />
                @else
                    <input type="text" wire:model.live="epfNo" maxlength="20" class="{{ $ctrl }} @error('epfNo') border-red-400 @enderror" />
                    @error('epfNo')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                @endif
            </x-profile-field>
            <x-profile-field label="Finger ID">
                @can('attendance.device.manage')
                    <input type="number" wire:model.blur="deviceUserId" min="1" class="{{ $ctrl }} @error('deviceUserId') border-red-400 @enderror" />
                    @error('deviceUserId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                @else
                    <input type="text" value="{{ $deviceUserId !== '' ? $deviceUserId : '' }}" readonly class="{{ $ctrl }} bg-slate-100" placeholder="—" />
                @endcan
            </x-profile-field>

            <x-profile-field label="Employment type">
                <select wire:model.live="type" class="{{ $ctrl }} @error('type') border-red-400 @enderror">
                    @foreach ($types as $employmentType)
                        <option value="{{ $employmentType->value }}">{{ ucfirst(strtolower($employmentType->value)) }}</option>
                    @endforeach
                </select>
                @error('type')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Employee category">
                <select wire:model.live="employeeCategoryId" class="{{ $ctrl }}">
                    <option value="">None</option>
                    @foreach ($employeeCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="Designation">
                <x-searchable-select
                    model="designationId"
                    :value="$designationId"
                    :options="$designations"
                    empty-label="— Select —"
                    aria-label="Designation"
                    search-placeholder="Search designation"
                    :input-class="$ctrl.($errors->has('designationId') ? ' border-red-400' : '')"
                />
                @error('designationId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>

            <x-profile-field label="Department" :required="true">
                <x-searchable-select
                    model="departmentId"
                    :value="$departmentId"
                    :options="$departments"
                    empty-label="— Select —"
                    aria-label="Department"
                    search-placeholder="Search department"
                    :input-class="$ctrl.($errors->has('departmentId') ? ' border-red-400' : '')"
                />
                @error('departmentId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Section" :required="count($sectionOptions) > 0">
                @if ($departmentId === null || $departmentId === '')
                    <select disabled class="{{ $ctrl }} bg-slate-100">
                        <option value="">Select a department first</option>
                    </select>
                @elseif (count($sectionOptions) === 0)
                    <input type="text" readonly value="No sections — using department" class="{{ $ctrl }} bg-slate-100" />
                    @error('orgUnitId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                @else
                    <x-searchable-select
                        model="sectionId"
                        :value="$sectionId"
                        :options="collect($sectionOptions)->map(fn ($unit) => ['id' => $unit['id'], 'label' => $unit['label']])->values()"
                        empty-label="— Select —"
                        aria-label="Section"
                        search-placeholder="Search section"
                        :input-class="$ctrl.($errors->has('sectionId') || $errors->has('orgUnitId') ? ' border-red-400' : '')"
                    />
                    @error('sectionId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                    @error('orgUnitId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                @endif
            </x-profile-field>
            <x-profile-field label="Subsection" :required="count($subsectionOptions) > 0">
                @if ($sectionId === null || $sectionId === '')
                    <select disabled class="{{ $ctrl }} bg-slate-100">
                        <option value="">Select a section first</option>
                    </select>
                @elseif (count($subsectionOptions) === 0)
                    <input type="text" readonly value="No subsections — using section" class="{{ $ctrl }} bg-slate-100" />
                @else
                    <x-searchable-select
                        model="subsectionId"
                        :value="$subsectionId"
                        :options="collect($subsectionOptions)->map(fn ($unit) => ['id' => $unit['id'], 'label' => $unit['label']])->values()"
                        empty-label="— Select —"
                        aria-label="Subsection"
                        search-placeholder="Search subsection"
                        :input-class="$ctrl.($errors->has('subsectionId') ? ' border-red-400' : '')"
                    />
                    @error('subsectionId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                @endif
            </x-profile-field>

            <x-profile-field label="Employment Regulations">
                <select wire:model.live="staffWorkCategoryId" class="{{ $ctrl }}">
                    <option value="">None</option>
                    @foreach ($staffWorkCategories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }} ({{ $category->code }})</option>
                    @endforeach
                </select>
            </x-profile-field>
            {{-- <x-profile-field label="Effective from" :required="true">
                <input type="date" wire:model="effectiveFrom" class="{{ $ctrl }} @error('effectiveFrom') border-red-400 @enderror" />
                @error('effectiveFrom')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field> --}}
        </div>
    </section>

    <section class="profile-section">
        <h3 class="profile-section-title">General details</h3>
        @if ($categoryTimeStatus !== '')
            <p class="px-3 pt-3 text-xs text-slate-600">{{ $categoryTimeStatus }}</p>
        @endif
        <div class="profile-grid">
            <x-profile-field label="Shift" :required="true">
                <select wire:model.live="shiftId" class="{{ $ctrl }} @error('shiftId') border-red-400 @enderror">
                    <option value="">— Select —</option>
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}">{{ $shift->code }} — {{ $shift->name }}</option>
                    @endforeach
                </select>
                @error('shiftId')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="OT mode" :required="true">
                <select wire:model.live="otMode" class="{{ $ctrl }} {{ $otModeClass }}">
                    @foreach ($otModes as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="Late" :required="true">
                <select wire:model.live="lateDeduction" class="{{ $ctrl }} {{ $lateDeductionClass }}">
                    <option value="YES">Yes</option>
                    <option value="NO">No</option>
                </select>
            </x-profile-field>

            <x-profile-field label="Early" :required="true">
                <select wire:model.live="eveningLate" class="{{ $ctrl }} {{ $eveningLateClass }}">
                    <option value="YES">Yes</option>
                    <option value="NO">No</option>
                </select>
            </x-profile-field>
            {{-- <x-profile-field label="Shift effective from" :required="true">
                <input type="date" wire:model.live="shiftEffectiveFrom" class="{{ $ctrl }} @error('shiftEffectiveFrom') border-red-400 @enderror" />
                @error('shiftEffectiveFrom')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field> --}}
        </div>
    </section>

    <section class="profile-section">
        <h3 class="profile-section-title">Module flags</h3>
        <div class="flex flex-wrap gap-4 bg-white px-3 py-3 text-sm text-slate-700">
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" wire:model.live="hrmisActive" class="rounded border" @disabled($employment->isResigned()) /> HRMIS active
            </label>
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" wire:model.live="attendanceActive" class="rounded border" @disabled($employment->isResigned()) /> Attendance active
            </label>
            <label class="inline-flex items-center gap-2">
                <input type="checkbox" wire:model.live="payrollActive" class="rounded border" /> Payroll active
            </label>
        </div>
        @if (! $attendanceActive && ! $employment->isResigned())
            <div class="profile-grid border-t border-slate-200 bg-white p-3">
                <x-profile-field label="Attendance off from" :required="true">
                    <input type="date" wire:model.blur="attendanceInactiveFrom" class="{{ $ctrl }}" />
                </x-profile-field>
            </div>
        @endif
    </section>
</div>
