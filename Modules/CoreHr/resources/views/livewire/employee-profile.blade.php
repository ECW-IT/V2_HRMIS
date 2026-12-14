<div class="w-full px-4 py-4">
    @if(session('success'))
        <div class="mb-4 rounded bg-green-100 px-4 py-2 text-sm text-green-700">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded bg-red-100 px-4 py-2 text-sm text-red-700">{{ session('error') }}</div>
    @endif
    @if($flash !== '')
        <div class="mb-4 rounded bg-green-100 px-4 py-2 text-sm text-green-700">{{ $flash }}</div>
    @endif

    <div class="mb-2 flex items-center gap-3 p-2">
        <a href="{{ route('employees.index') }}" class="flex items-center gap-1 text-sm text-blue-600 hover:underline">&larr; Employees</a>
    </div>

    @if($pendingCount > 0)
        <div class="mb-4 rounded border border-yellow-300 bg-yellow-50 px-4 py-2 text-sm text-yellow-800">
            @if($pendingCount === 1)
                1 change is waiting for approval.
            @else
                {{ $pendingCount }} changes are waiting for approval.
            @endif
            @can('approval.act')
                <a href="{{ route('approvals.index') }}" class="ml-2 font-medium underline">View requests</a>
            @endcan
        </div>
    @endif

    {{-- Header --}}
    <div class="mb-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start gap-4">
            @if($employment->person->photo_path)
                <img src="{{ route('persons.photo', $employment->person) }}" alt="{{ $employment->person->name_with_initials }}"
                    class="h-16 w-16 shrink-0 rounded-full object-cover ring-1 ring-slate-200" />
            @else
                <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-[var(--color-erp-accent-soft)] text-xl font-semibold text-[var(--color-erp-accent)]">
                    {{ mb_strtoupper(mb_substr($employment->person->first_name, 0, 1).mb_substr($employment->person->last_name, 0, 1)) }}
                </div>
            @endif

            <div class="min-w-0 flex-1">
                <p class="mt-1 text-sm text-slate-600">
                    {{ $employment->person->calling_name ?: '—' }}
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-semibold text-slate-800">{{ $employment->person->name_with_initials }}</h1>
                    @include('corehr::partials.type-badge', ['type' => $employment->type])
                    @include('corehr::partials.status-badge', ['status' => $employment->status])
                </div>
                {{-- <p class="mt-1.5 text-sm text-slate-600">
                    {{ $assignment?->designation?->name ?? '—' }}
                    <span class="text-slate-300">|</span>
                    {{ $assignment?->orgUnit?->name ?? '—' }}
                </p> --}}
                
                <p class="mt-1 text-sm text-slate-600">
                    EMP No. <span class="font-mono text-xs font-medium text-slate-800">{{ $employment->employee_no }}</span>
                    <span class="text-slate-300">|</span>
                    {{-- Join date {{ $employment->hire_date->format('Y-m-d') }} --}}
                    @if($employment->epf_liable && $employment->epf_no)
                       
                        EPF NO <span class="font-mono text-xs">{{ $employment->epf_no }}</span>
                    @endif
                    {{-- <span class="text-slate-300">|</span>
                    {{ $employment->company->name }} --}}
                </p>
                {{-- <p class="mt-1 text-xs text-slate-500">
                    Hired {{ $employment->hire_date->format('Y-m-d') }} · Service Period {{ $service }}
                    @if($employment->exit_date)
                        · Left {{ $employment->exit_date->format('Y-m-d') }}
                    @endif
                </p> --}}
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @can('employee.update')
                    @unless($employment->isResigned())
                        <a href="{{ route('employees.edit', $employment) }}"
                            class="rounded border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                            Edit
                        </a>
                    @endunless
                @endcan
                <a href="{{ route('employees.personal-sheet', $employment) }}"
                    class="inline-flex items-center gap-1.5 rounded bg-[var(--color-erp-accent)] px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download personal sheet
                </a>
            </div>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="mb-4 flex flex-wrap gap-1 border-b border-slate-200">
        @foreach($tabs as $key => $label)
            <button type="button" wire:click="selectTab('{{ $key }}')"
                @class([
                    'border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                    'border-[var(--color-erp-accent)] text-[var(--color-erp-accent)]' => $tab === $key,
                    'border-transparent text-slate-600 hover:text-slate-800' => $tab !== $key,
                ])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div>
        @switch($tab)
            @case('summary')
                <livewire:corehr.tabs.summary :employment="$employment" :key="'summary-'.$employment->id" />
                @break
            @case('history')
                <livewire:corehr.tabs.employment-history :employment="$employment" :key="'history-'.$employment->id" />
                @break
            {{-- @case('leave')
                <livewire:leave.employee-leave :employment="$employment" :key="'leave-'.$employment->id" />
                @break --}}
            @case('time')
                <livewire:attendance.tabs.time-profile :employment="$employment" :key="'time-'.$employment->id" />
                @break
            {{-- @case('readiness')
                <livewire:corehr.tabs.readiness :employment="$employment" :key="'readiness-'.$employment->id" />
                @break
            @case('audit')
                <livewire:corehr.tabs.audit :employment="$employment" :key="'audit-'.$employment->id" />
                @break --}}
        @endswitch
    </div>

    {{-- Action dialog --}}
    @if($action !== null)
        <div class="fixed inset-0 z-[60] flex items-start justify-center overflow-y-auto bg-black/40 p-6" wire:key="action-dialog">
            <div class="popup mt-10 w-full max-w-2xl bg-white p-5 shadow-xl">
                @switch($action)
                    @case('change-assignment')
                        <livewire:corehr.actions.change-assignment :employment="$employment" :key="'act-change-'.$employment->id" />
                        @break
                    @case('confirm')
                        <livewire:corehr.actions.confirm-employment :employment="$employment" :key="'act-confirm-'.$employment->id" />
                        @break
                    @case('suspend')
                        <livewire:corehr.actions.suspend :employment="$employment" :key="'act-suspend-'.$employment->id" />
                        @break
                    @case('reinstate')
                        <livewire:corehr.actions.reinstate :employment="$employment" :key="'act-reinstate-'.$employment->id" />
                        @break
                    @case('sister-transfer')
                        <livewire:corehr.actions.sister-transfer :employment="$employment" :key="'act-transfer-'.$employment->id" />
                        @break
                    @case('exit')
                        <livewire:corehr.actions.exit-employment :employment="$employment" :key="'act-exit-'.$employment->id" />
                        @break
                @endswitch
            </div>
        </div>
    @endif
</div>
