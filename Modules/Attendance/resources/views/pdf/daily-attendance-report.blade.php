<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Employee absent report — {{ $report['date'] }}</title>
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
        td.sig { height: 22px; }
        td.absent { background: #fee2e2; color: #991b1b; }
        td.leave { background: #dbeafe; color: #1e40af; }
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
    <h1>Employee absent report</h1>
    <p class="meta">Date: {{ $report['date'] }}</p>

    @forelse ($report['groups'] as $group)
        <div class="group">
            <table class="group-head">
                <tr>
                    <td>{{ $group['name'] }}</td>
                    <td class="stats">
                        Full employees: {{ $group['full_count'] }}
                        &nbsp;|&nbsp; Absent: {{ $group['absent_count'] }}
                        &nbsp;|&nbsp; Absent rate: {{ $group['absent_rate'] }}%
                    </td>
                </tr>
            </table>
            <table class="data">
                <thead>
                    <tr>
                        <th style="width: 6%;">No.</th>
                        <th style="width: 12%;">Emp no</th>
                        <th style="width: 22%;">Employee name</th>
                        <th style="width: 12%;">Absent / leave</th>
                        <th style="width: 14%;">HOD signature</th>
                        <th style="width: 14%;">HR signature</th>
                        <th style="width: 20%;">Remark</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['employees'] as $employee)
                        <tr>
                            <td>{{ $employee['no'] }}</td>
                            <td>{{ $employee['employee_no'] }}</td>
                            <td>{{ $employee['name'] }}</td>
                            <td @class([
                                'absent' => $employee['absent_leave'] === 'Absent',
                                'leave' => $employee['absent_leave'] === 'On leave',
                            ])>{{ $employee['absent_leave'] }}</td>
                            <td class="sig"></td>
                            <td class="sig"></td>
                            <td>{{ $employee['remark'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @empty
        <p>No absent or leave employees for this report.</p>
    @endforelse

    <div class="footer">
        <div class="summary-box">
            <div class="label">Summary — {{ $report['scope_label'] }}</div>
            <p class="line">
                Total employees: {{ $report['totals']['full_count'] }}
                &nbsp;|&nbsp; Absent employees: {{ $report['totals']['absent_count'] }}
                &nbsp;|&nbsp; Absent rate: {{ $report['totals']['absent_rate'] }}%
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
