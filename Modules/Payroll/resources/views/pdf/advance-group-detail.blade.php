<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Advance group — {{ $group->code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 14px; margin: 0 0 4px; }
        .meta { color: #475569; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; }
        th { background: #f8fafc; text-align: left; font-size: 9px; text-transform: uppercase; }
        td.num { text-align: right; }
    </style>
</head>
<body>
    <x-pdf-page-footer />
    <h1>{{ $group->name }}</h1>
    <p class="meta">
        Code {{ $group->code }}
        · {{ $group->payPeriod?->year }}-{{ str_pad((string) $group->payPeriod?->month, 2, '0', STR_PAD_LEFT) }}
        · {{ $group->scheduled_date?->toDateString() }}
        · {{ $group->status->value }}
    </p>
    <table>
        <thead>
            <tr>
                <th>Emp no</th>
                <th>Emp name</th>
                <th>Request amount</th>
                <th>Net</th>
                <th>Gross</th>
                <th>Earning</th>
                <th>Suggest amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line['employee_no'] }}</td>
                    <td>{{ $line['employee_name'] }}</td>
                    <td class="num">{{ \App\Support\MoneyDisplay::format($line['amount']) }}</td>
                    <td class="num">{{ \App\Support\MoneyDisplay::format($line['net_salary'] ?? '—') }}</td>
                    <td class="num">{{ \App\Support\MoneyDisplay::format($line['last_month_gross'] ?? '—') }}</td>
                    <td class="num">{{ \App\Support\MoneyDisplay::format($line['now_earning'] ?? '—') }}</td>
                    <td class="num">{{ \App\Support\MoneyDisplay::format($line['suggest'] ?? '—') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
