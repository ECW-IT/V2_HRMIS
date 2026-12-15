<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Personal Information Sheet</title>
    <style>
        @page { margin: 4mm; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #111;
            margin: 0;
            padding: 0 0 18px;
            width: 100%;
        }
        .header { width: 100%; margin: 0 0 6px; table-layout: fixed; }
        .header td { vertical-align: middle; border: none; padding: 0; }
        .logo { height: 110px; width: auto; }
        .title {
            text-align: center;
            color: #2A527A;
            font-size: 16px;
            font-weight: bold;
            margin: 0 0 4px;
            white-space: nowrap;
        }
        .subtitle { text-align: center; font-size: 12px; margin: 0; font-weight: bold; }
        .meta { text-align: center; font-size: 11px; margin: 3px 0 0; }
        .photo { width: 110px; height: 110px; border: 1px solid #ffffff; }
        .photo-placeholder {
            width: 110px; height: 110px; border: 1px solid #333;
            text-align: center; line-height: 110px; color: #888; font-size: 10px;
        }
        .rule { border: none; border-top: 3px solid #2A527A; margin: 8px 0 6px; }
        .section { width: 100%; margin: 0 0 8px; page-break-inside: avoid; }
        .section-title {
            background: #2A527A; color: #fff; font-weight: bold; font-size: 11px;
            padding: 6px 10px; margin: 0;
        }
        table.grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grid td {
            border: 1px solid #c5d0dc;
            padding: 8px 10px;
            vertical-align: middle;
            word-wrap: break-word;
            font-size: 11px;
        }
        table.grid tr:nth-child(even) td { background: #f3f6f9; }
        .label { width: 24%; color: #2A527A; font-weight: bold; white-space: nowrap; }
        .value { width: 26%; color: #111; }
        table.emergency { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.emergency th {
            background: #2A527A; color: #fff; text-align: left;
            padding: 8px 10px; font-weight: bold; font-size: 11px;
        }
        table.emergency td {
            border: 1px solid #c5d0dc; padding: 8px 10px; font-size: 11px;
        }
        .signs { width: 100%; margin-top: 18px; }
        .signs td { width: 50%; text-align: center; border: none; padding-top: 20px; font-size: 11px; }
        .sign-line { border-top: 1px solid #333; width: 70%; margin: 0 auto 4px; }
        .docs { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .docs td { border: none; padding: 4px 6px; width: 33%; font-size: 11px; }
        .box {
            display: inline-block; width: 11px; height: 11px; border: 1px solid #333;
            margin-right: 4px; text-align: center; font-size: 9px; line-height: 11px;
        }
    </style>
</head>
<body>
    <x-pdf-page-footer :generated-at="$generatedAt ?? null" />
    <table class="header" width="100%">
        <tr>
            <td style="width: 22%;">
                @if($logoSrc)
                    <img class="logo" src="{{ $logoSrc }}" alt="Logo" height="110" />
                @endif
            </td>
            <td style="width: 56%; text-align: center;">
                <p class="title">PERSONAL INFORMATION SHEET</p>
                <p class="subtitle">{{ $nameWithInitials }}</p>
                <p class="meta">EMP NO : {{ $employeeNo }} | EPF NO : {{ $epfNo }}</p>
            </td>
            <td style="width: 22%; text-align: right;">
                @if($photoSrc)
                    <img class="photo" src="{{ $photoSrc }}" alt="Photo" width="110" height="110" />
                @else
                    <div class="photo-placeholder">No photo</div>
                @endif
            </td>
        </tr>
    </table>

    <hr class="rule" />

    <div class="section">
        <div class="section-title">Personal Details</div>
        <table class="grid" width="100%">
            <tr>
                <td class="label">Full Name</td><td class="value">{{ $fullName }}</td>
                <td class="label">Calling Name</td><td class="value">{{ $callingName }}</td>
            </tr>
            <tr>
                <td class="label">Gender</td><td class="value">{{ $gender }}</td>
                <td class="label">Date of Birth</td><td class="value">{{ $dateOfBirth }}</td>
            </tr>
            <tr>
                <td class="label">Join Date</td><td class="value">{{ $hireDate }}</td>
                <td class="label">Region</td><td class="value">{{ $region }}</td>
            </tr>
            <tr>
                <td class="label">Marital Status</td><td class="value">{{ $maritalStatus }}</td>
                <td class="label"></td><td class="value"></td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Identification Details</div>
        <table class="grid" width="100%">
            <tr>
                <td class="label">NIC No</td><td class="value">{{ $nic }}</td>
                <td class="label">Passport Number</td><td class="value">{{ $passportNo }}</td>
            </tr>
            <tr>
                <td class="label">Permanent Address</td><td class="value">{{ $permanentAddress }}</td>
                <td class="label">Temporary Address</td><td class="value">{{ $temporaryAddress }}</td>
            </tr>
            <tr>
                <td class="label">Mobile No</td><td class="value">{{ $mobileNo }}</td>
                <td class="label">Landline No</td><td class="value">{{ $landlineNo }}</td>
            </tr>
            <tr>
                <td class="label">District</td><td class="value">{{ $district }}</td>
                <td class="label">GN Division</td><td class="value">{{ $gnDivision }}</td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Employment Details</div>
        <table class="grid" width="100%">
            <tr>
                <td class="label">Employee Category</td><td class="value">{{ $employeeCategory }}</td>
                <td class="label">Department</td><td class="value">{{ $department }}</td>
            </tr>
            <tr>
                <td class="label">Designation</td><td class="value">{{ $designation }}</td>
                <td class="label">Section</td><td class="value">{{ $section }}</td>
            </tr>
            <tr>
                <td class="label">Sub section</td><td class="value">{{ $subsection }}</td>
                <td class="label">Employment Regulations</td><td class="value">{{ $staffWorkCategory }}</td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Emergency Contact Details</div>
        <table class="emergency" width="100%">
            <thead>
                <tr>
                    <th style="width: 22%;">Name</th>
                    <th style="width: 18%;">Relation</th>
                    <th style="width: 40%;">Address</th>
                    <th style="width: 20%;">Contact No</th>
                </tr>
            </thead>
            <tbody>
                @forelse($emergencyContacts as $contact)
                    <tr>
                        <td>{{ $contact['name'] }}</td>
                        <td>{{ $contact['relationship'] }}</td>
                        <td>{{ $contact['address'] }}</td>
                        <td>{{ $contact['phone'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">No emergency contacts recorded.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Salary Details</div>
        <table class="grid" width="100%">
            <tr>
                <td class="label">Basic Salary</td><td class="value">{{ $basicSalary }}</td>
                <td class="label">Bank Account</td><td class="value">{{ $bankAccount }}</td>
            </tr>
            <tr>
                <td class="label">Performance Allowance</td><td class="value">{{ $performanceAllowance ?? '—' }}</td>
                <td class="label">Travel Allowance</td><td class="value">{{ $travelAllowance ?? '—' }}</td>
            </tr>
        </table>
    </div>

    <table class="signs" width="100%">
        <tr>
            <td>
                <div class="sign-line"></div>
                Employee Signature
            </td>
            <td>
                <div class="sign-line"></div>
                HR Signature
            </td>
        </tr>
    </table>

    <div class="section" style="margin-top: 12px;">
        <div class="section-title">Document Availability</div>
        <table class="docs" width="100%">
            @foreach(array_chunk($documents, 3) as $row)
                <tr>
                    @foreach($row as $doc)
                        <td>
                            <span class="box">{{ $doc['held'] ? 'X' : '' }}</span>
                            {{ $doc['name'] }}
                        </td>
                    @endforeach
                    @for($i = count($row); $i < 3; $i++)
                        <td></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    </div>

</body>
</html>
