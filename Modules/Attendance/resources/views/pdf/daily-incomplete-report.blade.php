<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Incomplete attendance report — {{ $report['date'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; padding-bottom: 28px; }
        h1 { font-size: 15px; margin: 0 0 6px; text-align: center; letter-spacing: 0.5px; text-transform: uppercase; }
        .meta { margin: 0 0 14px; text-align: center; color: #475569; }
        .group { margin-bottom: 12px; }
        .group-head { width: 100%; border-collapse: collapse; margin: 0; }
        .group-head td {
            background: #e2e8f0;
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            font-weight: bold;
        }
        .group-head .stats { font-weight: normal; text-align: right; }
        table.data { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 0; }
        table.data th, table.data td { border: 1px solid #cbd5e1; padding: 3px 4px; vertical-align: middle; }
        table.data th { background: #f8fafc; font-weight: bold; text-align: left; }
        td.missing { background: #fef3c7; color: #92400e; }
        td.in { background: #dcfce7; color: #166534; }
        td.short { background: #ffedd5; color: #9a3412; }
        .footer { margin-top: 20px; page-break-inside: avoid; }
        .summary-box {
            border: 1px solid #94a3b8;
            background: #f8fafc;
            padding: 8px 10px;
            margin-bottom: 16px;
        }
        .summary-box .label { font-weight: bold; margin-bottom: 4px; }
        .summary-box .line { margin: 0; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .sign-table td {
            width: 33.33%;
            vertical-align: top;
            padding: 6px 8px;
            border: none;
        }
        .sign-table .role { font-weight: bold; }
        .sign-table .dots { letter-spacing: 1px; }
        .sign-table .date-row td { padding-top: 10px; }
    </style>
</head>
<body>
    <x-pdf-page-footer />
    <h1>Incomplete attendance report</h1>
    <p class="meta">Date: {{ $report['date'] }} · Missing first in or last out, Incomplete, or Super OT incomplete</p>

    @forelse ($report['groups'] as $group)
        <div class="group">
            <table class="group-head">
                <tr>
                    <td>{{ $group['name'] }}</td>
                    <td class="stats">
                        Full employees: {{ $group['full_count'] }}
                        &nbsp;|&nbsp; Incomplete: {{ $group['incomplete_count'] }}
                        &nbsp;|&nbsp; Incomplete rate: {{ $group['incomplete_rate'] }}%
                    </td>
                </tr>
            </table>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 5%;">No.</th>
                        <th style="width: 10%;">Emp no</th>
                        <th style="width: 18%;">Employee name</th>
                        <th style="width: 14%;">Status</th>
                        <th style="width: 9%;">First in</th>
                        <th style="width: 9%;">Last out</th>
                        <th style="width: 10%;">Super OT first</th>
                        <th style="width: 10%;">Super OT last</th>
                        <th style="width: 15%;">Remark</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['employees'] as $employee)
                        <tr>
                            <td>{{ $employee['no'] }}</td>
                            <td>{{ $employee['employee_no'] }}</td>
                            <td>{{ $employee['name'] }}</td>
                            <td @class([
                                'in' => $employee['status'] === 'In',
                                'short' => in_array($employee['status'], ['Incomplete', 'Super OT incomplete'], true),
                                'missing' => ! in_array($employee['status'], ['In', 'Incomplete', 'Super OT incomplete'], true),
                            ])>{{ $employee['status'] }}</td>
                            <td @class(['missing' => $employee['first_in'] === ''])>
                                {{ $employee['first_in'] !== '' ? $employee['first_in'] : '—' }}
                            </td>
                            <td @class(['missing' => $employee['last_out'] === ''])>
                                {{ $employee['last_out'] !== '' ? $employee['last_out'] : '—' }}
                            </td>
                            <td>{{ ($employee['super_ot_first'] ?? '') !== '' ? $employee['super_ot_first'] : '—' }}</td>
                            <td @class(['missing' => ($employee['status'] ?? '') === 'Super OT incomplete' && ($employee['super_ot_last'] ?? '') === ''])>
                                {{ ($employee['super_ot_last'] ?? '') !== '' ? $employee['super_ot_last'] : '—' }}
                            </td>
                            <td>
                                @if ($employee['status'] === 'Super OT incomplete')
                                    Super OT incomplete
                                @elseif ($employee['status'] === 'Incomplete')
                                    Incomplete
                                @elseif ($employee['first_in'] === '' && $employee['last_out'] === '')
                                    Missing first in and last out
                                @elseif ($employee['first_in'] === '')
                                    Missing first in
                                @else
                                    Missing last out
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p>No incomplete attendance for this report.</p>
    @endforelse

    <div class="footer">
        <div class="summary-box">
            <div class="label">Summary — {{ $report['scope_label'] }}</div>
            <p class="line">
                Total employees: {{ $report['totals']['full_count'] }}
                &nbsp;|&nbsp; Incomplete employees: {{ $report['totals']['incomplete_count'] }}
                &nbsp;|&nbsp; Incomplete rate: {{ $report['totals']['incomplete_rate'] }}%
            </p>
        </div>

        <table class="sign-table">
            <tr>
                <td class="role">Check by: <span class="dots">.......................</span></td>
                <td class="role">HR manager: <span class="dots">.......................</span></td>
                <td class="role">CEO approval: <span class="dots">.......................</span></td>
            </tr>
            <tr class="date-row">
                <td>Date: <span class="dots">.......................</span></td>
                <td>Date: <span class="dots">.......................</span></td>
                <td>Date: <span class="dots">.......................</span></td>
            </tr>
        </table>
    </div>
</body>
</html>
