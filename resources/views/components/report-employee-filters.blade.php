@props([
    'departments' => [],
    'departmentId' => '',
    'employeeOptions' => [],
    'employmentId' => '',
    'employeeEmptyLabel' => 'All',
    'employeeRequired' => false,
    'showCallingName' => true,
    'searchPlaceholder' => 'Search employee no or name',
])

<div>
    <label class="mb-1 block text-xs font-medium text-gray-600">
        Emp name @if ($employeeRequired) <span class="text-red-500">*</span> @endif
    </label>
    <x-searchable-select
        model="employmentId"
        :value="$employmentId"
        :options="$employeeOptions"
        :empty-label="$employeeEmptyLabel"
        aria-label="Emp name"
        :search-placeholder="$searchPlaceholder"
    />
</div>
@if ($showCallingName)
<div>
    <label class="mb-1 block text-xs font-medium text-gray-600" for="callingName">Calling name</label>
    <input id="callingName" type="text" wire:model="callingName" placeholder="Calling name"
        class="w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500" />
</div>
@endif
<div>
    <label class="mb-1 block text-xs font-medium text-gray-600" for="departmentId">Department</label>
    <select id="departmentId" wire:model.live="departmentId"
        class="w-full rounded border px-3 py-1.5 text-sm focus:outline-none focus:ring-1 focus:ring-blue-500">
        <option value="">All</option>
        @foreach ($departments as $department)
            <option value="{{ $department['id'] }}">{{ $department['label'] }}</option>
        @endforeach
    </select>
</div>
