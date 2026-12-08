@php
    $cards = [
        ['key' => 'total_employees', 'label' => 'Total employees', 'icon' => 'users'],
        ['key' => 'today_present', 'label' => 'Today present', 'icon' => 'check'],
        ['key' => 'today_leave', 'label' => 'Today leave', 'icon' => 'calendar'],
        ['key' => 'today_absent', 'label' => 'Today absent', 'icon' => 'x-circle'],
        ['key' => 'today_late', 'label' => 'Today late', 'icon' => 'clock'],
        ['key' => 'today_birthdays', 'label' => 'Today birthdays', 'icon' => 'cake'],
        ['key' => 'tomorrow_birthdays', 'label' => 'Tomorrow birthdays', 'icon' => 'gift'],
        ['key' => 'three_month', 'label' => '3 months completed', 'icon' => 'flag'],
        ['key' => 'six_month', 'label' => '6 months confirmation due', 'icon' => 'badge'],
    ];
@endphp

<div class="kpi-board mb-10">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($cards as $card)
            @php $block = $metrics[$card['key']] ?? null; @endphp
            <button
                type="button"
                @if ($block !== null) wire:click="openDetails('{{ $card['key'] }}')" @endif
                @disabled($block === null)
                class="kpi-card p-4 text-left disabled:cursor-default disabled:opacity-60"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="kpi-card-label text-sm font-semibold text-slate-600">{{ $card['label'] }}</p>
                        <p class="kpi-card-value mt-2 text-xl font-bold leading-none text-slate-800">
                            {{ $block === null ? '—' : $block['count'] }}
                        </p>
                    </div>
                    @switch($card['icon'])
                        @case('users')
                            <span class="kpi-card-icon kpi-card-icon--users">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                </svg>
                            </span>
                            @break
                        @case('check')
                            <span class="kpi-card-icon kpi-card-icon--check">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                            @break
                        @case('calendar')
                            <span class="kpi-card-icon kpi-card-icon--calendar">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                                </svg>
                            </span>
                            @break
                        @case('x-circle')
                            <span class="kpi-card-icon kpi-card-icon--absent">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                            @break
                        @case('clock')
                            <span class="kpi-card-icon kpi-card-icon--clock">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </span>
                            @break
                        @case('cake')
                            <span class="kpi-card-icon kpi-card-icon--cake">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8.25v-1.5m0 1.5c-1.355 0-2.697.056-4.024.166C6.845 8.51 6 9.473 6 10.608v2.513m6-4.871c1.355 0 2.697.056 4.024.166C17.155 8.51 18 9.473 18 10.608v2.513M15 8.25v-1.5m-6 1.5v-1.5m12 9.75l-1.5.75a3.354 3.354 0 01-3 0 3.354 3.354 0 00-3 0 3.354 3.354 0 01-3 0 3.354 3.354 0 00-3 0 3.354 3.354 0 01-3 0L3 16.5m15-3.379a48.474 48.474 0 00-6-.371c-2.032 0-4.012.125-6 .371m12 0c.39.049.777.102 1.163.16 1.07.16 1.837 1.094 1.837 2.175v5.17c0 .62-.504 1.124-1.125 1.124H4.125A1.125 1.125 0 013 20.625v-5.17c0-1.08.768-2.014 1.837-2.174A47.78 47.78 0 016 13.121" />
                                </svg>
                            </span>
                            @break
                        @case('gift')
                            <span class="kpi-card-icon kpi-card-icon--gift">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H4.5a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 109.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1114.625 7.5H12m0 0V21m-8.625-9.75h18.75" />
                                </svg>
                            </span>
                            @break
                        @case('flag')
                            <span class="kpi-card-icon kpi-card-icon--flag">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v1.5M3 21v-6m0 0l2.77-.693a9 9 0 016.208.682l.108.054a9 9 0 006.086.71l3.114-.732a48.524 48.524 0 01-.005-10.499l-3.11.732a9 9 0 01-6.085-.711l-.108-.054a9 9 0 00-6.208-.682L3 4.5M3 15V4.5" />
                                </svg>
                            </span>
                            @break
                        @case('badge')
                            <span class="kpi-card-icon kpi-card-icon--badge">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" />
                                </svg>
                            </span>
                            @break
                    @endswitch
                </div>
            </button>
        @endforeach
    </div>

    @if ($showDetails)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeDetails">
            <div class="flex max-h-[80vh] w-full max-w-2xl flex-col rounded-lg bg-white shadow-xl">
                <div class="flex items-center justify-between gap-3 border-b px-4 py-3">
                    <h2 class="text-base font-semibold text-slate-800">{{ $detailTitle }}</h2>
                    <div class="flex items-center gap-2">
                        <x-action-icon-button variant="excel" wire:click="downloadExcel" />
                        <x-action-icon-button variant="pdf" wire:click="downloadPdf" />
                        <x-action-icon-button variant="close" wire:click="closeDetails" />
                    </div>
                </div>
                <div class="px-4 py-3">
                    @if (count($detailPeople) === 0)
                        <p class="text-sm text-slate-500">No employees.</p>
                    @else
                        <div class="overflow-y-auto" style="max-height: 22.5rem;">
                            <table class="min-w-full text-sm">
                                <thead class="erp-thead sticky top-0 z-10 bg-white text-left text-xs">
                                    <tr>
                                        <th class="px-2 py-2">Emp no.</th>
                                        <th class="px-2 py-2">Name</th>
                                        <th class="px-2 py-2">Department</th>
                                        @if ($detailKey === 'today_birthdays')
                                            <th class="px-2 py-2 text-right">Wish</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($detailPeople as $person)
                                        <tr class="border-t">
                                            <td class="px-2 py-2">{{ $person['employee_no'] }}</td>
                                            <td class="px-2 py-2">{{ $person['name'] }}</td>
                                            <td class="px-2 py-2">{{ $person['department'] !== '' ? $person['department'] : '—' }}</td>
                                            @if ($detailKey === 'today_birthdays')
                                                <td class="px-2 py-2 text-right">
                                                    <div class="inline-flex items-center gap-1">
                                                        @foreach ($birthdayTemplates as $templateKey => $template)
                                                            <x-action-icon-button
                                                                variant="gift"
                                                                label="Download {{ $template['label'] }} wish"
                                                                wire:click="downloadBirthdayWish({{ (int) $person['employment_id'] }}, '{{ $templateKey }}')"
                                                            />
                                                        @endforeach
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
