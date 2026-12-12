<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; padding-bottom: 28px; }
        h1 { font-size: 16px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border-bottom: 1px solid #ddd; padding: 4px 6px; text-align: left; }
        th { font-size: 10px; text-transform: uppercase; color: #555; }
    </style>
</head>
<body>
    <x-pdf-page-footer />
    <h1>{{ $title }}</h1>
    <p>{{ count($people) }} employee(s)</p>
    <table>
        <thead>
            <tr>
                <th>Emp no.</th>
                <th>Name</th>
                <th>Department</th>
                <th>Section</th>
                <th>Subsection</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($people as $person)
                <tr>
                    <td>{{ $person['employee_no'] }}</td>
                    <td>{{ $person['name'] }}</td>
                    <td>{{ $person['department'] !== '' ? $person['department'] : '—' }}</td>
                    <td>{{ ($person['section'] ?? '') !== '' ? $person['section'] : '—' }}</td>
                    <td>{{ ($person['subsection'] ?? '') !== '' ? $person['subsection'] : '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No employees.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
