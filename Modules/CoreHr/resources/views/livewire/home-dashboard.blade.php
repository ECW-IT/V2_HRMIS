@php
    $allCards = [
        ['key' => 'total_employees', 'label' => 'Total Employee', 'tone' => 'blue', 'icon' => 'bi-people-fill'],
        ['key' => 'today_present', 'label' => 'Today Attendance', 'tone' => 'green', 'icon' => 'bi-check-circle-fill'],
        ['key' => 'today_late', 'label' => 'Today Late Attendance', 'tone' => 'amber', 'icon' => 'bi-clock-fill'],
        ['key' => 'today_absent', 'label' => 'Today Absent', 'tone' => 'red', 'icon' => 'bi-x-circle-fill'],
        ['key' => 'today_birthdays', 'label' => 'Today Birthday', 'tone' => 'teal', 'icon' => 'bi-cake2-fill'],
        ['key' => 'tomorrow_birthdays', 'label' => 'Tomorrow Birthday', 'tone' => 'violet', 'icon' => 'bi-gift-fill'],
        ['key' => 'three_month', 'label' => '3 Months Completed', 'tone' => 'sky', 'icon' => 'bi-flag-fill'],
        ['key' => 'six_month', 'label' => '6 Months Completed', 'tone' => 'indigo', 'icon' => 'bi-award-fill'],
    ];
    $total = (int) ($metrics['total_employees']['count'] ?? 0);
    $deptMax = max(1, ...(array_column($overviewDepts, 'count') ?: [1]));
@endphp

<div>
    <div class="dash-kpis">
        @foreach ($allCards as $card)
            @php $block = $metrics[$card['key']] ?? null; @endphp
            <button
                type="button"
                class="dash-kpi dash-kpi--{{ $card['tone'] }} {{ ($detailKey === $card['key'] || ($card['key'] === 'total_employees' && $detailKey === '')) ? 'is-on' : '' }}"
                @if ($block !== null) wire:click="openDetails('{{ $card['key'] }}')" @endif
                @disabled($block === null)
            >
                <p class="dash-kpi-label">{{ $card['label'] }}</p>
                <p class="dash-kpi-value">{{ $block === null ? '—' : $block['count'] }}</p>
                <span class="dash-kpi-more">View More <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></span>
                <span class="dash-kpi-ico dash-kpi-ico--{{ $card['tone'] }}">
                    <i class="bi {{ $card['icon'] }}" aria-hidden="true"></i>
                </span>
            </button>
        @endforeach
    </div>

    @if ($detailKey === '' || $detailKey === 'total_employees')
        <div class="att-trend" style="margin-top:0.55rem;">
            <div class="att-trend-head">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <span style="display:inline-flex;height:1.6rem;width:1.6rem;align-items:center;justify-content:center;border-radius:0.4rem;background:rgb(255 255 255 / 0.12);font-size:0.75rem;">👥</span>
                    <h2>Total Employees — Department Wise</h2>
                </div>
                <span class="att-trend-badge">{{ $total }} total</span>
            </div>
            <div class="att-trend-body att-trend-body--dept">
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
            </div>
        </div>
    @endif

    @if ($showDetails && $detailKey !== 'total_employees')
        <div class="dash-card" style="margin-top:0.55rem;">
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
