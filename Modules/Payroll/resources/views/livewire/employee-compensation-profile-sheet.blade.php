@php
    $ctrl = 'w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800 focus:border-[var(--color-erp-accent)] focus:outline-none focus:ring-1 focus:ring-[var(--color-erp-accent)] disabled:bg-slate-100 disabled:text-slate-500';
    $fmt = static fn ($value): string => $value === null || $value === ''
        ? '—'
        : number_format((float) $value, 2, '.', ',');
@endphp

<section class="profile-section">
    <h3 class="profile-section-title">Salary details</h3>

    @if ($notice)
        <div class="mx-3 mt-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if ($formError)
        <div class="mx-3 mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $formError }}</div>
    @endif

    <div class="space-y-3 bg-[#f3f6f9] p-3">
        <div class="profile-grid !bg-transparent !p-0">
            <x-profile-field label="Basic salary">
                <input type="text" wire:model.live.debounce.300ms="basic_salary" inputmode="decimal"
                    class="{{ $ctrl }}" @disabled(! $canManage) />
            </x-profile-field>
            <x-profile-field label="OT rate mode">
                <select wire:model.live="ot_rate_mode" class="{{ $ctrl }}" @disabled(! $canManage)>
                    @foreach ($modes as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="Fixed OT rate">
                <input type="text" wire:model.live.debounce.300ms="ot_rate" inputmode="decimal"
                    class="{{ $ctrl }}" @disabled(! $canManage || $ot_rate_mode !== 'FIXED') />
            </x-profile-field>
            <x-profile-field label="Super OT Rate">
                <input type="text" wire:model.live.debounce.300ms="super_ot_rate" inputmode="decimal"
                    class="{{ $ctrl }}" @disabled(! $canManage) />
            </x-profile-field>

            <x-profile-field label="Attendance Allowance">
                <select wire:model.live="attendance_tier_code" class="{{ $ctrl }}" @disabled(! $canManage)>
                    <option value="">None</option>
                    @foreach ($tiers as $tier)
                        <option value="{{ $tier['code'] }}">{{ $tier['label'] }}</option>
                    @endforeach
                </select>
            </x-profile-field>
            <x-profile-field label="Performance allowance">
                <input type="text" wire:model.live.debounce.300ms="performanceAmount" inputmode="decimal"
                    class="{{ $ctrl }}" @disabled(! $canManage) />
            </x-profile-field>
            <x-profile-field label="Travel allowance">
                <input type="text" wire:model.live.debounce.300ms="travelAmount" inputmode="decimal"
                    class="{{ $ctrl }}" @disabled(! $canManage) />
            </x-profile-field>

            <x-profile-field label="Allowance / deduction">
                @if ($editingOpenComponentId)
                    <input type="text" value="{{ $editingOpenComponentName }}" readonly class="{{ $ctrl }} bg-slate-100" />
                @else
                    <x-searchable-select
                        model="component_code"
                        :value="$component_code"
                        :options="$attachableAll"
                        :disabled="! $canManage"
                        empty-label="Select"
                        aria-label="Allowance or deduction"
                        search-placeholder="Search component"
                        :input-class="$ctrl"
                    />
                @endif
            </x-profile-field>
            <x-profile-field label="Amount">
                <div class="flex items-center gap-2">
                    <input type="text" wire:model.blur="component_amount" inputmode="decimal"
                        class="{{ $ctrl }}" @disabled(! $canManage) />
                    @if ($canManage)
                        <button type="button" wire:click="addDraftComponent"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded bg-[var(--color-erp-accent)] text-lg font-bold text-white hover:bg-[var(--color-erp-cyan)]"
                            title="{{ $editingOpenComponentId ? 'Apply amount change' : 'Add to salary list' }}">+</button>
                        @if ($editingOpenComponentId)
                            <button type="button" wire:click="cancelEditOpenComponent"
                                class="rounded border px-2 py-1 text-xs text-slate-600 hover:bg-slate-50">Cancel</button>
                        @endif
                    @endif
                </div>
            </x-profile-field>
        </div>

        {{-- Footer summary table --}}
        <div class="grid gap-0 overflow-hidden rounded border border-slate-300 bg-white md:grid-cols-2">
            <div class="border-b border-slate-200 p-3 md:border-b-0 md:border-r">
                <dl class="space-y-1.5 text-sm text-slate-800">
                    <div class="flex justify-between gap-3">
                        <dt>Basic salary</dt>
                        <dd class="font-medium tabular-nums">{{ $fmt($basic_salary) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>OT rate</dt>
                        <dd class="font-medium tabular-nums">{{ $fmt($footerOtRate) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Super OT Rate</dt>
                        <dd class="font-medium tabular-nums">{{ $fmt($super_ot_rate) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Attendance allowance</dt>
                        <dd class="font-medium tabular-nums">{{ $footerAttendanceLabel ?: '—' }}</dd>
                    </div>
                    @php
                        $performanceChange = collect($draftComponentChanges)->firstWhere('code', 'PERF');
                        $performanceDraft = collect($draftComponents)->firstWhere('code', 'PERF');
                        $performanceDisplay = $performanceChange['amount'] ?? ($performanceDraft['amount'] ?? $performanceAmount);
                        $travelChange = collect($draftComponentChanges)->firstWhere('code', 'TRAVEL');
                        $travelDraft = collect($draftComponents)->firstWhere('code', 'TRAVEL');
                        $travelDisplay = $travelChange['amount'] ?? ($travelDraft['amount'] ?? $travelAmount);
                    @endphp
                    <div class="flex justify-between gap-3 {{ ($performanceChange || $performanceDraft) ? 'text-[var(--color-erp-accent)]' : '' }}">
                        <dt>
                            Performance allowance
                            @if ($performanceChange || $performanceDraft)
                                <span class="text-[10px] uppercase text-amber-700">(pending)</span>
                            @endif
                        </dt>
                        <dd class="font-medium tabular-nums">{{ $fmt($performanceDisplay) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 {{ ($travelChange || $travelDraft) ? 'text-[var(--color-erp-accent)]' : '' }}">
                        <dt>
                            Travel allowance
                            @if ($travelChange || $travelDraft)
                                <span class="text-[10px] uppercase text-amber-700">(pending)</span>
                            @endif
                        </dt>
                        <dd class="font-medium tabular-nums">{{ $fmt($travelDisplay) }}</dd>
                    </div>

                    @foreach ($earningComponents->concat($deductionComponents) as $row)
                        @php
                            $code = $row->payComponent?->code;
                            if (in_array($code, ['PERF', 'TRAVEL'], true)) {
                                continue;
                            }
                            if ($code === 'MEALS' && ($foodBreakfast || $foodLunch || $foodDinner)) {
                                continue;
                            }
                            $pendingChange = collect($draftComponentChanges)->firstWhere('employee_component_id', $row->id);
                            $displayAmount = $pendingChange['amount'] ?? $row->amount;
                        @endphp
                        <div class="flex justify-between gap-3 {{ $pendingChange ? 'text-[var(--color-erp-accent)]' : '' }}">
                            <dt>
                                {{ $row->payComponent?->name }}
                                @if ($pendingChange)
                                    <span class="text-[10px] uppercase text-amber-700">(pending)</span>
                                @endif
                            </dt>
                            <dd class="inline-flex items-center gap-2 font-medium tabular-nums">
                                {{ $fmt($displayAmount) }}
                                @if ($canManage && $row->effective_to === null)
                                    <button type="button" wire:click="startEditOpenComponent({{ $row->id }})"
                                        class="text-xs text-[var(--color-erp-accent)] hover:underline">Edit</button>
                                @endif
                            </dd>
                        </div>
                    @endforeach

                    @foreach ($draftComponents as $index => $draft)
                        @if (in_array($draft['code'] ?? '', ['PERF', 'TRAVEL'], true))
                            @continue
                        @endif
                        <div class="flex justify-between gap-3 text-[var(--color-erp-accent)]">
                            <dt>
                                {{ $draft['name'] }}
                                <span class="text-[10px] uppercase text-amber-700">(pending)</span>
                            </dt>
                            <dd class="inline-flex items-center gap-2 font-medium tabular-nums">
                                {{ $fmt($draft['amount']) }}
                                @if ($canManage)
                                    <button type="button" wire:click="removeDraftComponent({{ $index }})"
                                        class="text-xs text-red-600 hover:underline">Remove</button>
                                @endif
                            </dd>
                        </div>
                    @endforeach

                    @if ($foodBreakfast || $foodLunch || $foodDinner)
                        <div class="flex justify-between gap-3">
                            <dt>Meals</dt>
                            <dd class="font-medium tabular-nums">{{ $mealsAmount !== '' ? \App\Support\MoneyDisplay::format($mealsAmount) : 'No rate set' }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <div class="p-3">
                <div class="space-y-2 text-sm text-slate-700">
                    <label class="flex flex-wrap items-center gap-2">
                        <input type="checkbox" wire:model.live="hostelAvailable" class="rounded border" @disabled(! $canManage) />
                        <span class="w-20">Hostel</span>
                        @if ($hostelAvailable)
                            <span class="font-mono text-slate-800">{{ $hostelPaidAmount !== '' ? \App\Support\MoneyDisplay::format($hostelPaidAmount) : 'No rate set' }}</span>
                        @endif
                    </label>
                    <label class="flex flex-wrap items-center gap-2">
                        <input type="checkbox" wire:model.live="foodBreakfast" class="rounded border" @disabled(! $canManage) />
                        <span class="w-20">Breakfast</span>
                        @if ($foodBreakfast)
                            <span class="font-mono text-slate-800">{{ $breakfastAmount !== '' ? \App\Support\MoneyDisplay::format($breakfastAmount) : 'No rate set' }}</span>
                        @endif
                    </label>
                    <label class="flex flex-wrap items-center gap-2">
                        <input type="checkbox" wire:model.live="foodLunch" class="rounded border" @disabled(! $canManage) />
                        <span class="w-20">Lunch</span>
                        @if ($foodLunch)
                            <span class="font-mono text-slate-800">{{ $lunchAmount !== '' ? \App\Support\MoneyDisplay::format($lunchAmount) : 'No rate set' }}</span>
                        @endif
                    </label>
                    <label class="flex flex-wrap items-center gap-2">
                        <input type="checkbox" wire:model.live="foodDinner" class="rounded border" @disabled(! $canManage) />
                        <span class="w-20">Dinner</span>
                        @if ($foodDinner)
                            <span class="font-mono text-slate-800">{{ $dinnerAmount !== '' ? \App\Support\MoneyDisplay::format($dinnerAmount) : 'No rate set' }}</span>
                        @endif
                    </label>
                    @if ($foodBreakfast || $foodLunch || $foodDinner)
                        <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-2 font-semibold">
                            <span class="w-20">Meals</span>
                            <span class="font-mono text-slate-800">{{ $mealsAmount !== '' ? \App\Support\MoneyDisplay::format($mealsAmount) : 'No rate set' }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
