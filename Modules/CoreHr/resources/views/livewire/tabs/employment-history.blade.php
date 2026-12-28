<div class="overflow-x-auto rounded bg-white shadow">
    <div class="border-b px-5 py-3">
        <h3 class="text-sm font-semibold text-gray-700">History log</h3>
    </div>
    <table class="w-full table-compact text-sm">
        <thead class="erp-thead border-b">
            <tr>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Effective date</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Change</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Field</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">Old value</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">New value</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600">By</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            @forelse($changes as $row)
                <tr class="hover:bg-gray-50">
                    <td class="px-3 py-1.5 font-mono text-xs text-gray-600">{{ $row['effective_date'] }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['change'] }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-700">{{ $row['field'] }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-500">{{ \App\Support\MoneyDisplay::field($row['field'], $row['old_value']) }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-800">{{ \App\Support\MoneyDisplay::field($row['field'], $row['new_value']) }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-500">{{ $row['who'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-3 py-6 text-center text-sm text-gray-500">Nothing has happened yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
