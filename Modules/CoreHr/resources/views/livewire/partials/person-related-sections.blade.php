    {{-- Emergency contacts --}}
    <section class="profile-section">
        <h3 class="profile-section-title">Emergency contact details</h3>
        <div class="overflow-x-auto bg-white">
            <table class="w-full table-compact text-sm">
                <thead>
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Name</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Relation</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Address</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Contact no</th>
                        @if($canEdit)<th class="px-3 py-2 text-right text-xs font-semibold text-white"></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($displayEmergencies as $contact)
                        <tr class="border-t border-slate-200">
                            <td class="px-3 py-2">{{ $contact->name }}</td>
                            <td class="px-3 py-2">{{ $contact->relationship }}</td>
                            <td class="px-3 py-2">{{ $contact->address ?: '—' }}</td>
                            <td class="px-3 py-2">{{ $contact->phone }}</td>
                            @if($canEdit)
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-action-icon-button variant="edit" wire:click="openEditEmergency({{ $contact->id }})" />
                                        <x-action-icon-button variant="remove" wire:click="removeChild('emergency', {{ $contact->id }})" wire:confirm="Remove this emergency contact?" />
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 5 : 4 }}" class="px-3 py-3 text-center text-sm text-slate-500">None recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canEdit)
            <div class="flex justify-end border-t border-slate-200 bg-white px-3 py-2">
                <button type="button" wire:click="openAddEmergency"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:bg-[var(--color-erp-cyan)]"
                    title="Add emergency contact">+</button>
            </div>
        @endif
        @if($canEdit && $showChildForm && $childKind === 'emergency')
            <div class="border-t border-slate-200 bg-slate-50 p-3">
                <div class="profile-grid">
                    <x-profile-field label="Name" :required="true">
                        <input wire:model="childName" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Relation" :required="true">
                        <select wire:model="childRelationship" class="{{ $ctrl }}">
                            <option value="">— Select —</option>
                            @foreach($relationships as $rel)
                                <option value="{{ $rel }}">{{ $rel }}</option>
                            @endforeach
                        </select>
                    </x-profile-field>
                    <x-profile-field label="Contact no" :required="true">
                        <input wire:model="childPhone" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Address" class="profile-field--span-2">
                        <input wire:model="childAddress" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                </div>
                <div class="mt-2 flex justify-end gap-2">
                    <button type="button" wire:click="closeChildForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveChild" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        @endif
    </section>

    {{-- Dependents --}}
    <section class="profile-section">
        <h3 class="profile-section-title">Dependents</h3>
        <div class="overflow-x-auto bg-white">
            <table class="w-full table-compact text-sm">
                <thead>
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Name</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Relation</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Date of birth</th>
                        @if($canEdit)<th class="px-3 py-2 text-right text-xs font-semibold text-white"></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($displayDependents as $dependent)
                        <tr class="border-t border-slate-200">
                            <td class="px-3 py-2">
                                {{ $dependent->name }}
                                @if(! empty($dependent->pending))
                                    <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">Pending save</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ $dependent->relationship }}</td>
                            <td class="px-3 py-2">{{ $dependent->date_of_birth?->format('Y-m-d') ?? '—' }}</td>
                            @if($canEdit)
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-action-icon-button variant="edit" wire:click="openEditDependent({{ $dependent->id }})" />
                                        <x-action-icon-button variant="remove" wire:click="removeChild('dependent', {{ $dependent->id }})" wire:confirm="Remove this dependent?" />
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 4 : 3 }}" class="px-3 py-3 text-center text-sm text-slate-500">None recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canEdit)
            <div class="flex justify-end border-t border-slate-200 bg-white px-3 py-2">
                <button type="button" wire:click="openAddDependent"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:bg-[var(--color-erp-cyan)]"
                    title="Add dependent">+</button>
            </div>
        @endif
        @if($canEdit && $showChildForm && $childKind === 'dependent')
            <div class="border-t border-slate-200 bg-slate-50 p-3">
                <div class="profile-grid">
                    <x-profile-field label="Name" :required="true">
                        <input wire:model="childName" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Relation" :required="true">
                        <select wire:model="childRelationship" class="{{ $ctrl }}">
                            <option value="">— Select —</option>
                            @foreach($relationships as $rel)
                                <option value="{{ $rel }}">{{ $rel }}</option>
                            @endforeach
                        </select>
                    </x-profile-field>
                    <x-profile-field label="Date of birth">
                        <input wire:model="childDateOfBirth" type="date" class="{{ $ctrl }}" />
                    </x-profile-field>
                </div>
                <div class="mt-2 flex justify-end gap-2">
                    <button type="button" wire:click="closeChildForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveChild" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        @endif
    </section>

    {{-- Qualifications --}}
    <section class="profile-section">
        <h3 class="profile-section-title">Qualifications</h3>
        <div class="overflow-x-auto bg-white">
            <table class="w-full table-compact text-sm">
                <thead>
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Type</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Institute</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Title</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Year</th>
                        @if($canEdit)<th class="px-3 py-2 text-right text-xs font-semibold text-white"></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($displayQualifications as $qualification)
                        <tr class="border-t border-slate-200">
                            <td class="px-3 py-2">
                                {{ $qualification->type }}
                                @if(! empty($qualification->pending))
                                    <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">Pending save</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ $qualification->institute }}</td>
                            <td class="px-3 py-2">{{ $qualification->title }}</td>
                            <td class="px-3 py-2">{{ $qualification->year ?? '—' }}</td>
                            @if($canEdit)
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-action-icon-button variant="edit" wire:click="openEditQualification({{ $qualification->id }})" />
                                        <x-action-icon-button variant="remove" wire:click="removeChild('qualification', {{ $qualification->id }})" wire:confirm="Remove this qualification?" />
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 5 : 4 }}" class="px-3 py-3 text-center text-sm text-slate-500">None recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canEdit)
            <div class="flex justify-end border-t border-slate-200 bg-white px-3 py-2">
                <button type="button" wire:click="openAddQualification"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:bg-[var(--color-erp-cyan)]"
                    title="Add qualification">+</button>
            </div>
        @endif
        @if($canEdit && $showChildForm && $childKind === 'qualification')
            <div class="border-t border-slate-200 bg-slate-50 p-3">
                <div class="profile-grid">
                    <x-profile-field label="Type" :required="true">
                        <input wire:model="childType" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Institute" :required="true">
                        <input wire:model="childInstitute" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Title" :required="true">
                        <input wire:model="childTitle" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Year">
                        <input wire:model="childYear" type="number" min="1900" max="2100" class="{{ $ctrl }}" />
                    </x-profile-field>
                </div>
                <div class="mt-2 flex justify-end gap-2">
                    <button type="button" wire:click="closeChildForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveChild" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        @endif
    </section>

    {{-- Experience --}}
    <section class="profile-section">
        <h3 class="profile-section-title">Experience</h3>
        <div class="overflow-x-auto bg-white">
            <table class="w-full table-compact text-sm">
                <thead>
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Employer</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">Job title</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">From</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-white">To</th>
                        @if($canEdit)<th class="px-3 py-2 text-right text-xs font-semibold text-white"></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($displayExperiences as $experience)
                        <tr class="border-t border-slate-200">
                            <td class="px-3 py-2">
                                {{ $experience->employer }}
                                @if(! empty($experience->pending))
                                    <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">Pending save</span>
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ $experience->job_title }}</td>
                            <td class="px-3 py-2">{{ $experience->from_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-3 py-2">{{ $experience->to_date?->format('Y-m-d') ?? 'Present' }}</td>
                            @if($canEdit)
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <x-action-icon-button variant="edit" wire:click="openEditExperience({{ $experience->id }})" />
                                        <x-action-icon-button variant="remove" wire:click="removeChild('experience', {{ $experience->id }})" wire:confirm="Remove this experience?" />
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 5 : 4 }}" class="px-3 py-3 text-center text-sm text-slate-500">None recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($canEdit)
            <div class="flex justify-end border-t border-slate-200 bg-white px-3 py-2">
                <button type="button" wire:click="openAddExperience"
                    class="inline-flex h-8 w-8 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:bg-[var(--color-erp-cyan)]"
                    title="Add experience">+</button>
            </div>
        @endif
        @if($canEdit && $showChildForm && $childKind === 'experience')
            <div class="border-t border-slate-200 bg-slate-50 p-3">
                <div class="profile-grid">
                    <x-profile-field label="Employer" :required="true">
                        <input wire:model="childEmployer" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="Job title" :required="true">
                        <input wire:model="childJobTitle" type="text" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="From" :required="true">
                        <input wire:model="childFromDate" type="date" class="{{ $ctrl }}" />
                    </x-profile-field>
                    <x-profile-field label="To">
                        <input wire:model="childToDate" type="date" class="{{ $ctrl }}" />
                    </x-profile-field>
                </div>
                <div class="mt-2 flex justify-end gap-2">
                    <button type="button" wire:click="closeChildForm" class="rounded border px-3 py-1.5 text-sm">Cancel</button>
                    <button type="button" wire:click="saveChild" class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm text-white">Save</button>
                </div>
            </div>
        @endif
    </section>

