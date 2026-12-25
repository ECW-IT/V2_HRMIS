<?php

namespace Modules\CoreHr\Exports;

use App\Models\User;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Modules\CoreHr\Services\EmployeeFieldExportService;
use Modules\Organisation\Models\Company;

final class EmployeeFieldTemplateExport implements FromArray, WithHeadings
{
    /** @param  list<string>  $fieldKeys */
    public function __construct(
        private readonly Company $company,
        private readonly array $fieldKeys,
        private readonly User $user,
    ) {}

    /** @return list<string> */
    public function headings(): array
    {
        return app(EmployeeFieldExportService::class)->headings($this->fieldKeys, $this->user);
    }

    /** @return list<list<string>> */
    public function array(): array
    {
        return app(EmployeeFieldExportService::class)->rows($this->company, $this->fieldKeys, $this->user);
    }
}
