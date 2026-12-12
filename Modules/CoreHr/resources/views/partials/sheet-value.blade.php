@if($value === 'Yes')
    <span class="inline-flex items-center text-green-600" title="Yes" aria-label="Yes">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
        </svg>
    </span>
@elseif($value === 'No')
    <span class="inline-flex items-center text-red-500" title="No" aria-label="No">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
        </svg>
    </span>
@else
    {{ $value }}
@endif
