@php
    $allCards = [
        ['key' => 'total_employees', 'label' => 'Total Employee', 'tone' => 'blue', 'icon' => 'bi-people-fill'],
        ['key' => 'today_present', 'label' => 'Today Attendance', 'tone' => 'green', 'icon' => 'bi-person-check-fill'],
        ['key' => 'today_late', 'label' => 'Today Late Attendance', 'tone' => 'orange', 'icon' => 'bi-clock-fill'],
        ['key' => 'today_absent', 'label' => 'Today Absent', 'tone' => 'red', 'icon' => 'bi-person-x-fill'],
        ['key' => 'today_birthdays', 'label' => 'Today Birthday', 'tone' => 'pink', 'icon' => 'bi-cake2-fill'],
        ['key' => 'tomorrow_birthdays', 'label' => 'Tomorrow Birthday', 'tone' => 'violet', 'icon' => 'bi-gift-fill'],
        ['key' => 'three_month', 'label' => '3 Months Completed (This Month)', 'tone' => 'sky', 'icon' => 'bi-flag-fill'],
        ['key' => 'six_month', 'label' => '6 Months Completed (This Month)', 'tone' => 'indigo', 'icon' => 'bi-award-fill'],
    ];
    $total = (int) ($metrics['total_employees']['count'] ?? 0);
    $deptMax = max(1, ...(array_column($overviewDepts, 'count') ?: [1]));
    $absentBreakdown = $detailKey === 'today_absent' ? $deptCounts : [];
    $absentTotal = (int) ($metrics['today_absent']['count'] ?? 0);
    $presentTotal = (int) ($metrics['today_present']['count'] ?? 0);
@endphp

<div class="home-dash">
    <section class="home-hello" style="--shell-bg-image: url('{{ asset('images/shell2.jpg') }}')">
        <div class="home-hello-copy">
            <h1>{{ $greeting }} {{ $userName }}</h1>
            {{-- <p>
                @if ($metrics['today_present'] !== null)
                    Today {{ $presentTotal }} present, {{ $absentTotal }} absent.
                @endif
                {{ $total }} employees on the roster. Have a good day at work.
            </p>
            @if ($canOpenEmployees)
                <a href="{{ route('employees.index') }}" class="home-hello-btn" wire:navigate>View employees</a>
            @endif --}}
            <p> Welcome to the dashboard. Have a good day at work. </p>
        </div>
        <div class="home-hello-art" aria-hidden="true">
            <img src="{{ asset('images/dashboard-hello.png') }}" alt="">
        </div>
    </section>

    <div class="dash-kpis">
        @foreach ($allCards as $card)
            @php $block = $metrics[$card['key']] ?? null; @endphp
            <button
                type="button"
                class="dash-kpi dash-kpi--{{ $card['tone'] }} {{ $detailKey === $card['key'] ? 'is-on' : '' }}"
                @if ($block !== null) wire:click="openDetails('{{ $card['key'] }}')" @endif
                @disabled($block === null)
            >
                <span class="dash-kpi-top">
                    <span class="dash-kpi-ico" aria-hidden="true">
                        <i class="bi {{ $card['icon'] }}"></i>
                    </span>
                    <span class="dash-kpi-more">View More <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                </span>
                <span class="dash-kpi-copy">
                    <p class="dash-kpi-label">{{ $card['label'] }}</p>
                    <p class="dash-kpi-value">{{ $block === null ? '—' : $block['count'] }}</p>
                </span>
            </button>
        @endforeach
    </div>

    @if ($detailKey === '' || $detailKey === 'total_employees')
        <div class="home-chart-card">
            <h2>Total Employees — Department Wise</h2>
            @if (count($overviewDepts) === 0)
                <p class="sub">No department data.</p>
            @else
                <div class="dash-dept-chart">
                    @foreach ($overviewDepts as $row)
                        @php $pct = max(4, round(($row['count'] / $deptMax) * 100)); @endphp
                        <div class="dash-dept-col">
                            <div class="dash-dept-n">{{ $row['count'] }}</div>
                            <div class="dash-dept-plot">
                                <span class="dash-dept-bar" style="height: {{ $pct }}%;" title="{{ $row['label'] }}: {{ $row['count'] }}"></span>
                            </div>
                            <div class="dash-dept-m" title="{{ $row['label'] }}">{{ $row['label'] }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
            <p class="home-chart-total">{{ $total }} total</p>
        </div>
    @endif

    @if ($detailKey === 'today_absent' && $showDetails)
        <div class="att-trend" style="margin-top:0.85rem;">
            <div class="att-trend-head" style="background:linear-gradient(90deg,#dc2626,#f97316);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <span style="display:inline-flex;height:1.6rem;width:1.6rem;align-items:center;justify-content:center;border-radius:0.4rem;background:rgb(255 255 255 / 0.12);font-size:0.75rem;">🚫</span>
                    <h2>Today Absent — All Subsections</h2>
                </div>
                <div style="display:flex;align-items:center;gap:0.35rem;">
                    <span class="att-trend-badge">{{ $presentTotal }} present</span>
                    <span class="att-trend-badge">{{ $absentTotal }} absent</span>
                    <x-action-icon-button variant="excel" wire:click="downloadExcel" />
                    <x-action-icon-button variant="pdf" wire:click="downloadPdf" />
                    <x-action-icon-button variant="close" wire:click="closeDetails" />
                </div>
            </div>
            <div class="att-trend-body att-trend-body--dept">
                @if (count($absentBreakdown) === 0)
                    <p class="sub">No subsections found.</p>
                @else
                    <div class="dash-absent-table">
                        <table class="min-w-full text-sm">
                            <thead class="erp-thead sticky top-0 z-10 bg-white text-left text-xs">
                                <tr>
                                    <th class="px-2 py-2">Department</th>
                                    <th class="px-2 py-2">Section</th>
                                    <th class="px-2 py-2">Subsection</th>
                                    <th class="px-2 py-2 text-right">Present</th>
                                    <th class="px-2 py-2 text-right">Absent</th>
                                    <th class="px-2 py-2 text-right">Absent %</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($absentBreakdown as $row)
                                    @php
                                        $present = (int) ($row['present'] ?? 0);
                                        $absent = (int) ($row['absent'] ?? 0);
                                        $rate = (float) ($row['rate'] ?? round(($absent / max(1, $present + $absent)) * 100, 1));
                                        $fullAbsent = $absent > 0 && $present === 0;
                                    @endphp
                                    <tr class="border-t {{ $fullAbsent ? 'bg-red-50' : '' }}">
                                        <td class="px-2 py-2 {{ $fullAbsent ? 'font-semibold text-red-800' : '' }}">{{ $row['department'] !== '' ? $row['department'] : '—' }}</td>
                                        <td class="px-2 py-2 {{ $fullAbsent ? 'font-semibold text-red-800' : '' }}">{{ $row['section'] !== '' ? $row['section'] : '—' }}</td>
                                        <td class="px-2 py-2 {{ $fullAbsent ? 'font-semibold text-red-800' : '' }}">{{ $row['subsection'] !== '' ? $row['subsection'] : '—' }}</td>
                                        <td class="px-2 py-2 text-right font-semibold text-emerald-600">{{ $present }}</td>
                                        <td class="px-2 py-2 text-right font-semibold text-red-600">
                                            @if ($absent > 0)
                                                <button
                                                    type="button"
                                                    wire:click="openAbsentPeople(@js($row['department']), @js($row['section']), @js($row['subsection']))"
                                                    class="text-red-600 underline decoration-red-300 hover:text-red-700"
                                                >
                                                    {{ $absent }}
                                                </button>
                                            @else
                                                {{ $absent }}
                                            @endif
                                        </td>
                                        <td class="px-2 py-2 text-right font-semibold {{ $fullAbsent ? 'rounded bg-red-600 px-2 py-1 text-white' : 'text-slate-700' }}">
                                            {{ $rate }}%
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        @if ($showAbsentModal)
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:click.self="closeAbsentModal">
                <div class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-lg bg-white p-4 shadow-xl">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-base font-semibold text-slate-800">{{ $absentModalTitle }}</h2>
                        <x-action-icon-button variant="close" wire:click="closeAbsentModal" />
                    </div>
                    <div class="mt-3 overflow-y-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="erp-thead text-xs uppercase">
                                <tr>
                                    <th class="px-3 py-2">Employee no.</th>
                                    <th class="px-3 py-2">Calling name</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($absentModalPeople as $person)
                                    <tr class="border-t" wire:key="absent-emp-{{ $person['employment_id'] }}">
                                        <td class="px-3 py-2 font-mono text-xs">
                                            <a href="{{ route('employees.show', $person['employment_id']) }}" class="text-blue-600 hover:underline">
                                                {{ $person['employee_no'] }}
                                            </a>
                                        </td>
                                        <td class="px-3 py-2">
                                            <a href="{{ route('employees.show', $person['employment_id']) }}" class="text-slate-800 hover:underline">
                                                {{ $person['name'] !== '' ? $person['name'] : '—' }}
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="2" class="px-3 py-6 text-center text-slate-500">No absent employees.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    @endif

    @if ($showDetails && $detailKey !== 'total_employees' && $detailKey !== 'today_absent')
        <div class="dash-card" style="margin-top:0.85rem;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;margin-bottom:0.5rem;">
                <h2>{{ $detailTitle }}</h2>
                <div style="display:flex;gap:0.35rem;align-items:center;">
                    <x-action-icon-button variant="excel" wire:click="downloadExcel" />
                    <x-action-icon-button variant="pdf" wire:click="downloadPdf" />
                    <x-action-icon-button variant="close" wire:click="closeDetails" />
                </div>
            </div>
            @if (count($detailPeople) === 0)
                <p class="sub">No employees.</p>
            @elseif (in_array($detailKey, ['today_birthdays', 'tomorrow_birthdays'], true))
                <div class="dash-bday-grid">
                    @foreach ($detailPeople as $person)
                        <div class="dash-bday-card">
                            @if (! empty($person['photo_path']) && ! empty($person['person_id']))
                                <img
                                    class="dash-bday-photo"
                                    src="{{ route('persons.photo', $person['person_id']) }}?v={{ urlencode((string) $person['photo_path']) }}"
                                    alt="{{ $person['name'] }}"
                                />
                            @else
                                <div class="dash-bday-photo dash-bday-photo--empty" aria-hidden="true">
                                    <i class="bi bi-person-fill"></i>
                                </div>
                            @endif
                            <div class="dash-bday-meta">
                                <p class="dash-bday-name">{{ $person['name'] !== '' ? $person['name'] : '—' }}</p>
                                <p class="dash-bday-line">{{ $person['employee_no'] }}</p>
                                <p class="dash-bday-line">{{ $person['department'] !== '' ? $person['department'] : '—' }}</p>
                                <p class="dash-bday-line">{{ $person['section'] !== '' ? $person['section'] : '—' }}</p>
                                <p class="dash-bday-line">{{ $person['subsection'] !== '' ? $person['subsection'] : '—' }}</p>
                                @if ($detailKey === 'today_birthdays')
                                    <div class="dash-bday-wish">
                                        @foreach ($birthdayTemplates as $templateKey => $template)
                                            <x-action-icon-button
                                                variant="gift"
                                                label="Download {{ $template['label'] }} wish"
                                                wire:click="downloadBirthdayWish({{ (int) $person['employment_id'] }}, '{{ $templateKey }}')"
                                            />
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div style="max-height:16rem;overflow:auto;">
                    <table class="min-w-full text-sm">
                        <thead class="erp-thead sticky top-0 z-10 bg-white text-left text-xs">
                            <tr>
                                <th class="px-2 py-2">Emp no.</th>
                                <th class="px-2 py-2">Name</th>
                                <th class="px-2 py-2">Department</th>
                                <th class="px-2 py-2">Section</th>
                                <th class="px-2 py-2">Subsection</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($detailPeople as $person)
                                <tr class="border-t">
                                    <td class="px-2 py-2">{{ $person['employee_no'] }}</td>
                                    <td class="px-2 py-2">{{ $person['name'] }}</td>
                                    <td class="px-2 py-2">{{ $person['department'] !== '' ? $person['department'] : '—' }}</td>
                                    <td class="px-2 py-2">{{ ($person['section'] ?? '') !== '' ? $person['section'] : '—' }}</td>
                                    <td class="px-2 py-2">{{ ($person['subsection'] ?? '') !== '' ? $person['subsection'] : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
