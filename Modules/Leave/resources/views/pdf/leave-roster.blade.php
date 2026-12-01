<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Leave roster — {{ $roster['month_label'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; padding-bottom: 28px; }
        h1 { font-size: 14px; margin: 0 0 8px; }
        .group { margin-bottom: 14px; page-break-inside: avoid; }
        .group-title { background: #e2e8f0; font-weight: bold; padding: 4px 6px; border: 1px solid #cbd5e1; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 0; }
        th, td { border: 1px solid #cbd5e1; padding: 2px 3px; }
        th { background: #f8fafc; font-weight: bold; }
        th.holiday, td.holiday { background: #fef3c7; }
        td.count { text-align: right; font-weight: bold; }
        .legend { margin-bottom: 8px; color: #475569; }
    </style>
</head>
<body>
    <x-pdf-page-footer />
    <h1>Leave roster — {{ $roster['month_label'] }}</h1>
    <p class="legend">Shaded day columns are company holidays. Leave marks: F/D full day, H/D half day.</p>

    @forelse ($roster['groups'] as $group)
        <div class="group">
            <div class="group-title">{{ $group['name'] }}</div>
            <table>
                <thead>
                    <tr>
                        <th style="width: 70px;">Emp Code</th>
                        <th style="width: 120px;">Employee</th>
                        @for ($day = 1; $day <= $roster['days_in_month']; $day++)
                            @php($holidayName = $roster['holidays'][$day] ?? null)
                            <th @class(['holiday' => $holidayName !== null]) title="{{ $holidayName }}">{{ $day }}</th>
                        @endfor
                        <th style="width: 55px;">Leave Count</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['employees'] as $employee)
                        <tr>
                            <td>{{ $employee['employee_no'] }}</td>
                            <td>{{ $employee['name'] }}</td>
                            @for ($day = 1; $day <= $roster['days_in_month']; $day++)
                                @php($holidayName = $roster['holidays'][$day] ?? null)
                                <td @class(['holiday' => $holidayName !== null])>
                                    {{ implode(' ', $employee['days'][$day] ?? []) }}
                                </td>
                            @endfor
                            <td class="count">{{ $employee['leave_count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p>No employees for this roster.</p>
    @endforelse
</body>
</html>
