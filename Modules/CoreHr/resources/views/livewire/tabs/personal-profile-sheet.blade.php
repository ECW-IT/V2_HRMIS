@php
    $ctrl = 'w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800 focus:border-[var(--color-erp-accent)] focus:outline-none focus:ring-1 focus:ring-[var(--color-erp-accent)] disabled:bg-slate-100 disabled:text-slate-500';
@endphp

<div class="profile-sheet space-y-3">
    @include('corehr::partials.action-feedback')

    {{-- Photo --}}
    <div class="flex flex-wrap items-center gap-4 rounded border border-slate-200 bg-white p-3">
        <div wire:key="person-photo-{{ $person->photo_path ?? 'none' }}-{{ $photo ? 'pending' : 'saved' }}">
            @if($photo)
                <img src="{{ $photo->temporaryUrl() }}" alt="Selected photo preview"
                    class="h-20 w-20 rounded-full object-cover ring-2 ring-slate-200" />
            @elseif($person->photo_path)
                <img src="{{ route('persons.photo', $person) }}?v={{ urlencode($person->photo_path) }}" alt="Employee photo"
                    class="h-20 w-20 rounded-full object-cover ring-2 ring-slate-200" />
            @else
                <div class="flex h-20 w-20 items-center justify-center rounded-full bg-slate-100 text-xs text-slate-500">No photo</div>
            @endif
        </div>
        @if($canEdit)
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                <input type="file" wire:model.live="photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                    class="block text-sm text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-slate-700" />
                <button type="button" wire:click="uploadPhoto" wire:loading.attr="disabled" wire:target="uploadPhoto,photo"
                    class="rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-xs font-medium text-white hover:bg-[var(--color-erp-cyan)] disabled:opacity-50">Upload photo</button>
                @if($person->photo_path)
                    <button type="button" wire:click="removePhoto" wire:confirm="Remove this photo?"
                        class="rounded border border-red-300 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">Remove</button>
                @endif
                @error('photo')<p class="w-full text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
        @endif
    </div>

    {{-- Personal details (order matches employee profile summary) --}}
    <section class="profile-section">
        <h3 class="profile-section-title">Personal details</h3>
        <div class="profile-grid">
            <x-profile-field label="Full name" :required="true">
                <input wire:model.live.debounce.400ms="fullName" type="text" maxlength="150" @disabled(! $canEdit)
                    class="{{ $ctrl }} @error('fullName') border-red-400 @enderror" />
                @error('fullName')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Calling name">
                <input wire:model.blur="callingName" type="text" maxlength="100" @disabled(! $canEdit) class="{{ $ctrl }}" />
            </x-profile-field>
            <x-profile-field label="Name with initials" :required="true">
                <input wire:model="nameWithInitials" type="text" maxlength="150" disabled
                    class="{{ $ctrl }} cursor-not-allowed bg-slate-100 @error('nameWithInitials') border-red-400 @enderror" />
                @error('nameWithInitials')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>

            <x-profile-field label="Gender" :required="true">
                <select wire:model.live="gender" @disabled(! $canEdit) class="{{ $ctrl }} @error('gender') border-red-400 @enderror">
                    <option value="">— Select —</option>
                    @foreach($genders as $option)
                        <option value="{{ $option->value }}">{{ ucfirst(strtolower($option->value)) }}</option>
                    @endforeach
                </select>
                @error('gender')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="NIC" :required="true">
                <input wire:model.live.debounce.400ms="nic" type="text" maxlength="12" @disabled(! $canEdit)
                    class="{{ $ctrl }} font-mono @error('nic') border-red-400 @enderror" />
                @error('nic')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Passport number">
                <input type="text" value="{{ $person->passport_no ?: '' }}" readonly class="{{ $ctrl }} bg-slate-100" placeholder="—" />
            </x-profile-field>

            <x-profile-field label="Date of birth" :required="true">
                <input wire:model.blur="dateOfBirth" type="date" @disabled(! $canEdit)
                    class="{{ $ctrl }} @error('dateOfBirth') border-red-400 @enderror" />
                @error('dateOfBirth')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Date of joining">
                <input type="text" value="{{ $employment->hire_date->format('Y-m-d') }}" readonly class="{{ $ctrl }} bg-slate-100" />
            </x-profile-field>
            <x-profile-field label="Date of appointment">
                <input type="text" value="{{ ($employment->appointment_date ?? $employment->hire_date)->format('Y-m-d') }}" readonly class="{{ $ctrl }} bg-slate-100" />
            </x-profile-field>

            <x-profile-field label="Marital status">
                <select wire:model.live="maritalStatus" @disabled(! $canEdit) class="{{ $ctrl }}">
                    <option value="">— Select —</option>
                    @foreach($maritalStatuses as $status)
                        <option value="{{ $status->value }}">{{ ucfirst(strtolower($status->value)) }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="Region">
                <select wire:model.live="region" @disabled(! $canEdit) class="{{ $ctrl }} @error('region') border-red-400 @enderror">
                    <option value="">— Select —</option>
                    @foreach($regions as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
                @error('region')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Nationality">
                <input wire:model.blur="nationality" type="text" maxlength="50" @disabled(! $canEdit) class="{{ $ctrl }}" />
            </x-profile-field>

            <x-profile-field label="Arrive work from">
                <select wire:model.live="arriveWorkFrom" @disabled(! $canEdit) class="{{ $ctrl }}">
                    <option value="">— Select —</option>
                    @foreach($arriveWorkFromOptions as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="Driving licence no.">
                <input wire:model.blur="drivingLicenceNo" type="text" maxlength="50" @disabled(! $canEdit) class="{{ $ctrl }}" />
            </x-profile-field>
            <x-profile-field label="Mobile">
                <input wire:model.blur="mobile" type="text" maxlength="10" inputmode="tel" placeholder="07XXXXXXXX" @disabled(! $canEdit)
                    class="{{ $ctrl }} @error('mobile') border-red-400 @enderror" />
                @error('mobile')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>

            <x-profile-field label="Landline no.">
                <input wire:model.blur="landlineNo" type="text" maxlength="20" @disabled(! $canEdit) class="{{ $ctrl }}" />
            </x-profile-field>
            <x-profile-field label="Office no.">
                <input wire:model.blur="officeNo" type="text" maxlength="20" @disabled(! $canEdit) class="{{ $ctrl }}" />
            </x-profile-field>
            <x-profile-field label="Email">
                <input type="text" value="{{ collect($displayContacts)->first(fn ($c) => $c->type->value === 'EMAIL')?->value ?? '' }}" readonly class="{{ $ctrl }} bg-slate-100" placeholder="—" />
            </x-profile-field>

            <x-profile-field label="Province">
                <select wire:model.live="province" @disabled(! $canEdit) class="{{ $ctrl }}">
                    <option value="">— Select —</option>
                    @foreach($provinces as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="District">
                <x-searchable-select
                    model="electorateDistrict"
                    :value="$electorateDistrict"
                    :options="collect($electorateDistricts)->map(fn ($name) => ['id' => $name, 'label' => $name])->values()"
                    :disabled="! $canEdit"
                    empty-label="Select district"
                    search-placeholder="Search district"
                    aria-label="District"
                />
            </x-profile-field>
            <x-profile-field label="GN division">
                <x-gn-division-picker
                    :suggestions="$gnDivisionSuggestions"
                    :value="$gnDivision"
                    :district="$electorateDistrict"
                    :disabled="! $canEdit"
                />
            </x-profile-field>

            <x-profile-field label="Distance (km)" :required="true">
                <input wire:model.blur="distanceKm" type="number" min="0" step="0.1" @disabled(! $canEdit)
                    class="{{ $ctrl }} @error('distanceKm') border-red-400 @enderror" />
                @error('distanceKm')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
            <x-profile-field label="Permanent address" class="profile-field--span-2">
                <div class="flex flex-col gap-1 sm:flex-row">
                    <input wire:model.blur="addresses.PERMANENT.line1" type="text" maxlength="150" placeholder="Address line 1" @disabled(! $canEdit)
                        class="{{ $ctrl }} @error('addresses.PERMANENT.line1') border-red-400 @enderror" />
                    <input wire:model.blur="addresses.PERMANENT.city" type="text" maxlength="80" placeholder="City" @disabled(! $canEdit)
                        class="{{ $ctrl }} sm:max-w-[10rem] @error('addresses.PERMANENT.city') border-red-400 @enderror" />
                </div>
                @error('addresses.PERMANENT.line1')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
                @error('addresses.PERMANENT.city')<p class="mt-0.5 text-xs text-red-500">{{ $message }}</p>@enderror
            </x-profile-field>
        </div>
    </section>

    @if($relatedSectionsAtEnd)
        @teleport('#employee-related-sections')
            <div class="space-y-3">
                @include('corehr::livewire.partials.person-related-sections')
            </div>
        @endteleport
    @else
        @include('corehr::livewire.partials.person-related-sections')
    @endif
</div>
