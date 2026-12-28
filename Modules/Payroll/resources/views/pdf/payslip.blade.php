<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Pay sheet</title>
    <style>
        @page {
            margin-top: 4mm;
            margin-bottom: 10mm;
            margin-left: 1mm;
            margin-right: 1mm;
        }
        body {
            font-family: aptosnarrow, arial, DejaVu Sans, sans-serif;
            font-size: 9px;
            font-weight: bold;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0 0 16px;
            width: 100%;
        }
        .slip {
            width: 96%;
            margin: 0 auto;
            padding: 2px 1mm;
            box-sizing: border-box;
        }
        .top-line {
            border: 0;
            border-top: 1px solid #000;
            margin: 0 0 6px;
            padding: 0;
            height: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .logo { width: 52px; height: auto; }
        .company-name { font-size: 8px; text-align: right; line-height: 1.15; }
        .company-meta { font-size: 7px; text-align: right; font-weight: bold; line-height: 1.1; }
        hr {
            border: 0;
            border-top: 1px solid #000;
            margin: 3px 0;
        }
        .title {
            text-align: center;
            font-size: 11px;
            margin: 4px 0 3px;
            text-transform: uppercase;
        }
        .days-box {
            width: 100%;
            border: 1px solid #000;
            border-collapse: collapse;
            text-align: center;
            margin: 3px 0;
            font-size: 9px;
        }
        .days-box td {
            border: 1px solid #000;
            padding: 2px 3px;
            width: 25%;
            vertical-align: middle;
        }
        .emp { margin: 3px 0 4px; }
        .emp td { padding: 1px 0; font-size: 9px; }
        .emp .lbl { width: 34%; text-transform: uppercase; }
        .box {
            width: 100%;
            border: 1px solid #000;
            border-collapse: collapse;
            margin: 4px 0;
        }
        .box th, .box td {
            border: 1px solid #000;
            padding: 2px 3px;
            vertical-align: top;
        }
        .box th {
            text-align: left;
            font-size: 9px;
            text-transform: uppercase;
        }
        .box .num { width: 18px; }
        .box .amt { text-align: right; white-space: nowrap; width: 28%; }
        .box .total-label { text-align: right; }
        .si {
            font-family: abhayabold, abhaya, sans-serif;
            font-weight: bold;
            font-size: 13px;
            line-height: 1.25;
            color: #000;
        }
        .footer {
            margin-top: 8px;
            font-size: 7px;
            font-weight: bold;
            line-height: 1.25;
        }
        .footer-meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }
        .footer-meta td {
            border: none;
            padding: 0;
            font-size: 7px;
            font-weight: bold;
            color: #334155;
            vertical-align: middle;
        }
        .footer-meta .right { text-align: right; }
        .footer-thanks {
            text-align: center;
            margin-top: 2px;
        }
    </style>
</head>
<body>
@php
    $generatedAt = filled($generatedAt ?? null)
        ? $generatedAt
        : now(config('app.timezone'))->format('Y-m-d H:i');
@endphp
@foreach ($payslips as $p)
@php
    $logoPath = public_path('images/logo-icon.png');
    $logoSrc = is_file($logoPath)
        ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
        : null;
    $rowNum = 0;
    $nextNum = function () use (&$rowNum): string {
        $rowNum++;

        return str_pad((string) $rowNum, 2, '0', STR_PAD_LEFT);
    };
    $fmt = function (?string $amount): string {
        if ($amount === null || $amount === '') {
            return '0.00';
        }

        return number_format((float) $amount, 2, '.', ',');
    };
    $days = (string) ($p['credited_days'] ?? '0');
    $daysDisplay = rtrim(rtrim($days, '0'), '.');
    if ($daysDisplay === '') {
        $daysDisplay = '0';
    }
    $lateMinutes = (int) ($p['late_minutes_chargeable'] ?? 0);
    $otHoursDisplay = (string) ($p['ot_hours'] ?? '0.00');
    if ($otHoursDisplay === '') {
        $otHoursDisplay = '0.00';
    }
@endphp
<div class="slip">
    <hr class="top-line">
    <table>
        <tr>
            <td style="width: 28%; vertical-align: middle;">
                @if ($logoSrc)
                    <img class="logo" src="{{ $logoSrc }}" alt="ECW">
                @endif
            </td>
            <td style="width: 72%; vertical-align: middle;">
                <div class="company-name">{{ strtoupper((string) ($p['company_name'] ?? 'EDIRISINGHA CUSHION WORKS (PVT) LTD')) }}</div>
                <div class="company-meta">{{ $p['company_address'] ?: 'NO 06, KANDY ROAD, NAWAGAMUWA, NITTAMBUWA' }}</div>
                <div class="company-meta">GENERAL LINE - {{ $p['company_phone'] ?: '033 2286729' }}</div>
            </td>
        </tr>
    </table>

    <hr>

    <div class="title">PAY SHEET - {{ $p['period_month_label'] }}</div>

    <table class="days-box">
        <tr>
            <td>Working Days</td>
            <td>Late Minutes</td>
            <td>OT Hours</td>
            <td>Super OT Hours</td>
        </tr>
        {{-- <tr>
            <td><span class="si" lang="si">වැඩ කළ දින ගණන</span></td>
            <td><span class="si" lang="si">ප්‍රමාද මිනිත්තු ගණන</span></td>
            <td><span class="si" lang="si">අතිකාල පැය ගණන</span></td>
        </tr> --}}
        <tr>
            <td>{{ $daysDisplay }}</td>
            <td>{{ $lateMinutes }}</td>
            <td>{{ $otHoursDisplay }}</td>
            <td>{{ filled($p['super_ot_hours'] ?? null) ? $p['super_ot_hours'] : '0.00' }}</td>
        </tr>
    </table>

    <table class="emp">
        <tr>
            <td class="lbl">Employee Name</td>
            <td>: {{ $p['name'] }}</td>
        </tr>
        <tr>
            <td class="lbl">Employee No.</td>
            <td>: {{ $p['employee_no'] }}</td>
        </tr>
        <tr>
            <td class="lbl">Designation</td>
            <td>: {{ $p['job'] ?: '—' }}</td>
        </tr>
    </table>

    <table class="box">
        <tbody>
        @foreach ($p['earnings'] as $line)
            <tr>
                <td class="num">{{ $nextNum() }}</td>
                <td>
                    {{ strtoupper((string) $line['name']) }}
                    @if (! empty($line['name_si']))
                        (<span class="si" lang="si">{{ $line['name_si'] }}</span>)
                    @endif
                </td>
                <td class="amt">{{ $fmt(($line['code'] ?? '') === 'BASIC' ? ($p['basic_salary'] ?? $line['amount']) : $line['amount']) }}</td>
            </tr>
            @if (($line['code'] ?? '') === 'BASIC' && bccomp((string) ($p['epf_base'] ?? '0'), '0.00', 2) > 0)
                <tr>
                    <td class="num"></td>
                    <td>SALARY FOR EPF (<span class="si" lang="si">EPF සඳහා වැටුප</span>)</td>
                    <td class="amt">{{ $fmt($p['epf_base']) }}</td>
                </tr>
            @endif
            @if (($line['code'] ?? '') === 'OT' && filled($line['quantity'] ?? null))
                {{-- <tr>
                    <td class="num"></td>
                    <td>OVER TIME HOURS (<span class="si" lang="si">අතිකාල පැය ගණන</span>)</td>
                    <td class="amt">{{ $line['quantity'] }}</td>
                </tr> --}}
            @endif
        @endforeach
            <tr>
                <td colspan="2" class="total-label">GROSS SALARY (<span class="si" lang="si">දළ වැටුප</span>)</td>
                <td class="amt">{{ $fmt($p['gross']) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="box">
        <thead>
            <tr>
                <th colspan="3">DEDUCTIONS</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($p['deductions'] as $line)
            <tr>
                <td class="num">{{ $nextNum() }}</td>
                <td>
                    {{ strtoupper((string) $line['name']) }}
                    @if (! empty($line['name_si']))
                        (<span class="si" lang="si">{{ $line['name_si'] }}</span>)
                    @endif
                </td>
                <td class="amt">{{ $fmt($line['amount']) }}</td>
            </tr>
            @if (($line['code'] ?? '') === 'LATE')
                {{-- <tr>
                    <td class="num"></td>
                    <td>LATE MINUTES (<span class="si" lang="si">ප්‍රමාද මිනිත්තු ගණන</span>)</td>
                    <td class="amt">{{ $lateMinutes }}</td>
                </tr> --}}
            @endif
        @empty
            <tr>
                <td colspan="3">No deductions</td>
            </tr>
        @endforelse
            <tr>
                <td colspan="2" class="total-label">TOTAL DEDUCTIONS (<span class="si" lang="si">මුළු අඩු කිරීම්</span>)</td>
                <td class="amt">{{ $fmt($p['total_deductions']) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="box">
        <thead>
            <tr>
                <th colspan="3">SALARY SUMMARY</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="num">{{ $nextNum() }}</td>
                <td>GROSS SALARY (<span class="si" lang="si">දළ වැටුප</span>)</td>
                <td class="amt">{{ $fmt($p['gross']) }}</td>
            </tr>
            <tr>
                <td class="num">{{ $nextNum() }}</td>
                <td>TOTAL DEDUCTIONS (<span class="si" lang="si">මුළු අඩු කිරීම්</span>)</td>
                <td class="amt">{{ $fmt($p['total_deductions']) }}</td>
            </tr>
            <tr>
                <td class="num">{{ $nextNum() }}</td>
                <td>NET SALARY (<span class="si" lang="si">ශුද්ධ වැටුප</span>)</td>
                <td class="amt">{{ $fmt($p['net_pay']) }}</td>
            </tr>
        </tbody>
    </table>

    @if (bccomp((string) ($p['carried_forward_out'] ?? '0'), '0.00', 2) > 0)
        <p style="margin: 3px 0 0; font-size: 8px;">Carried forward: {{ $fmt($p['carried_forward_out']) }}</p>
    @endif

    <div class="footer">
        <table class="footer-meta">
            <tr>
                <td>ECW software</td>
                <td class="right">Generated: {{ $generatedAt }}</td>
            </tr>
        </table>
        <div class="footer-thanks">
            THANK YOU FOR BEING A VALUABLE MEMBER OF THE EDIRISINGHA CUSHION WORKS (PVT) LTD
        </div>
    </div>
</div>
@endforeach
</body>
</html>
