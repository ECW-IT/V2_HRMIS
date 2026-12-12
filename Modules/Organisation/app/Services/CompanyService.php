<?php

namespace Modules\Organisation\Services;

use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Organisation\Exceptions\CannotDeactivate;
use Modules\Organisation\Models\Company;

final class CompanyService
{
    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     address?: ?string,
     *     employee_no_prefix: string,
     *     employee_no_padding: int,
     *     epf_employer_no?: ?string,
     *     etf_employer_no?: ?string,
     *     tin?: ?string,
     *     is_active?: bool
     * }  $data
     */
    public function create(array $data): Company
    {
        return Company::query()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'employee_no_prefix' => $data['employee_no_prefix'],
            'employee_no_padding' => $data['employee_no_padding'],
            'next_employee_seq' => 1,
            'epf_employer_no' => $data['epf_employer_no'] ?? null,
            'etf_employer_no' => $data['etf_employer_no'] ?? null,
            'tin' => $data['tin'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     address?: ?string,
     *     employee_no_prefix: string,
     *     employee_no_padding: int,
     *     epf_employer_no?: ?string,
     *     etf_employer_no?: ?string,
     *     tin?: ?string,
     *     is_active?: bool
     * }  $data
     */
    public function update(Company $company, array $data): Company
    {
        $company->update([
            'code' => $data['code'],
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'employee_no_prefix' => $data['employee_no_prefix'],
            'employee_no_padding' => $data['employee_no_padding'],
            'epf_employer_no' => $data['epf_employer_no'] ?? null,
            'etf_employer_no' => $data['etf_employer_no'] ?? null,
            'tin' => $data['tin'] ?? null,
            'is_active' => $data['is_active'] ?? $company->is_active,
        ]);

        return $company->fresh();
    }

    public function deactivate(Company $company): void
    {
        $hasActiveEmployees = Employment::query()
            ->where('company_id', $company->id)
            ->where('status', EmploymentStatus::ACTIVE)
            ->exists();

        if ($hasActiveEmployees) {
            throw new CannotDeactivate('Cannot deactivate. Active employees are still assigned to this company.');
        }

        $company->update(['is_active' => false]);
    }

    public function activate(Company $company): void
    {
        $company->update(['is_active' => true]);
    }
}
