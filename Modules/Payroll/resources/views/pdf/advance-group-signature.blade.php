<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Advance signature — {{ $group->code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 14px; margin: 0 0 4px; }
        .meta { color: #475569; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; }
        th { background: #f8fafc; text-align: left; font-size: 9px; text-transform: uppercase; }
        td.num { text-align: right; }
        td.sig { height: 36px; }
    </style>
</head>
<body>
    <x-pdf-page-footer />
    <h1>{{ $group->name }} — signature sheet</h1>
    <p class="meta">
        Code {{ $group->code }}
        · {{ $group->scheduled_date?->toDateString() }}
        · {{ $group->status->value }}
    </p>
    <table>
        <thead>
            <tr>
                <th>Emp no</th>
                <th>Emp name</th>
                <th>Amount</th>
                <th>Signature</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line['employee_no'] }}</td>
                    <td>{{ $line['employee_name'] }}</td>
                    <td class="num">{{ \App\Support\MoneyDisplay::format($line['payable_amount']) }}</td>
                    <td class="sig"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
