@php
    $generatedAt = filled($generatedAt ?? null)
        ? $generatedAt
        : now(config('app.timezone'))->format('Y-m-d H:i');
@endphp
<style>
    .pdf-page-footer {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        width: 100%;
        font-family: DejaVu Sans, sans-serif;
        font-size: 8px;
        color: #64748b;
        border-top: 1px solid #cbd5e1;
        padding-top: 4px;
    }
    .pdf-page-footer table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .pdf-page-footer td { border: none !important; padding: 0; vertical-align: middle; background: transparent; }
    .pdf-page-footer .right { text-align: right; }
</style>
<div class="pdf-page-footer">
    <table>
        <tr>
            <td>ECW software</td>
            <td class="right">Generated: {{ $generatedAt }}</td>
        </tr>
    </table>
</div>
