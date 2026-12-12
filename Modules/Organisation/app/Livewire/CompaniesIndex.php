<?php

namespace Modules\Organisation\Livewire;

use App\Exceptions\Domain\DomainException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Organisation\Livewire\Concerns\ShowsOrgEmployees;
use Modules\Organisation\Models\Company;
use Modules\Organisation\Services\CompanyService;
use Modules\Organisation\Support\OrganisationNav;

class CompaniesIndex extends Component
{
    use ShowsOrgEmployees;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $formCode = '';

    public string $formName = '';

    public string $formAddress = '';

    public string $formPrefix = '';

    public int $formPadding = 3;

    public string $formEpf = '';

    public string $formEtf = '';

    public string $formTin = '';

    public bool $formIsActive = true;

    public ?int $formNextSeq = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('super-admin'), 403);
        $this->authorize('org.view');
    }

    public function openCreate(): void
    {
        $this->authorize('org.manage');
        $this->editingId = null;
        $this->resetForm();
        $this->formCode = $this->nextCompanyCode();
        $this->showForm = true;
    }

    private function nextCompanyCode(): string
    {
        $max = 0;

        foreach (Company::query()->pluck('code') as $code) {
            if (preg_match('/^CO(\d+)$/i', (string) $code, $matches) === 1) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return 'CO'.($max + 1);
    }

    public function openEdit(int $companyId): void
    {
        $this->authorize('org.manage');
        $company = Company::query()->findOrFail($companyId);
        $this->editingId = $company->id;
        $this->formCode = $company->code;
        $this->formName = $company->name;
        $this->formAddress = (string) ($company->address ?? '');
        $this->formPrefix = $company->employee_no_prefix;
        $this->formPadding = (int) $company->employee_no_padding;
        $this->formEpf = (string) ($company->epf_employer_no ?? '');
        $this->formEtf = (string) ($company->etf_employer_no ?? '');
        $this->formTin = (string) ($company->tin ?? '');
        $this->formIsActive = (bool) $company->is_active;
        $this->formNextSeq = (int) $company->next_employee_seq;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->formCode = '';
        $this->formName = '';
        $this->formAddress = '';
        $this->formPrefix = '';
        $this->formPadding = 3;
        $this->formEpf = '';
        $this->formEtf = '';
        $this->formTin = '';
        $this->formIsActive = true;
        $this->formNextSeq = null;
    }

    public function save(CompanyService $companies): void
    {
        $this->authorize('org.manage');

        $validated = $this->validate([
            'formCode' => ['required', 'string', 'max:10', Rule::unique('companies', 'code')->ignore($this->editingId)],
            'formName' => ['required', 'string', 'max:150'],
            'formAddress' => ['nullable', 'string', 'max:255'],
            'formPrefix' => ['required', 'string', 'max:10', Rule::unique('companies', 'employee_no_prefix')->ignore($this->editingId)],
            'formEpf' => ['nullable', 'string', 'max:30'],
        ]);
        $address = trim((string) ($validated['formAddress'] ?? ''));
        $epf = trim((string) ($validated['formEpf'] ?? ''));

        try {
            if ($this->editingId === null) {
                $companies->create([
                    'code' => $validated['formCode'],
                    'name' => $validated['formName'],
                    'address' => $address !== '' ? $address : null,
                    'employee_no_prefix' => $validated['formPrefix'],
                    'employee_no_padding' => $this->formPadding > 0 ? $this->formPadding : 3,
                    'epf_employer_no' => $epf !== '' ? $epf : null,
                    'etf_employer_no' => null,
                    'tin' => null,
                    'is_active' => true,
                ]);
            } else {
                $company = Company::query()->findOrFail($this->editingId);
                $companies->update($company, [
                    'code' => $validated['formCode'],
                    'name' => $validated['formName'],
                    'address' => $address !== '' ? $address : null,
                    'employee_no_prefix' => $validated['formPrefix'],
                    'employee_no_padding' => (int) $company->employee_no_padding,
                    'epf_employer_no' => $epf !== '' ? $epf : null,
                    'etf_employer_no' => $company->etf_employer_no,
                    'tin' => $company->tin,
                    'is_active' => (bool) $company->is_active,
                ]);
            }
        } catch (DomainException $e) {
            $this->addError('formPrefix', $e->getMessage());

            return;
        }

        $this->closeForm();
    }

    public function dismissError(string $key = 'deactivate'): void
    {
        $this->resetErrorBag($key);
    }

    public function toggleActive(int $companyId, CompanyService $companies): void
    {
        $this->authorize('org.manage');
        $this->resetErrorBag('deactivate');
        $company = Company::query()->findOrFail($companyId);

        try {
            if ($company->is_active) {
                $companies->deactivate($company);
            } else {
                $companies->activate($company);
            }
        } catch (DomainException $e) {
            $this->addError('deactivate', $e->getMessage());
        }
    }

    public function openEmployees(int $companyId): void
    {
        $this->authorize('org.view');
        $company = Company::query()->findOrFail($companyId);
        $employments = $this->nonExitedEmploymentsQuery()
            ->where('company_id', $company->id)
            ->get();

        $this->presentEmployees('Employees — '.$company->name, $employments);
    }

    public function render(): View
    {
        $rows = Company::query()
            ->withCount([
                'employments as employees_count' => $this->nonExitedEmploymentsCountConstraint(),
            ])
            ->when($this->search !== '', function ($query) {
                $query->where(function ($inner) {
                    $inner->where('code', 'like', '%'.$this->search.'%')
                        ->orWhere('name', 'like', '%'.$this->search.'%')
                        ->orWhere('address', 'like', '%'.$this->search.'%')
                        ->orWhere('employee_no_prefix', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('code')
            ->get();

        return view('organisation::livewire.companies-index', [
            'companies' => $rows,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Organisation',
            'title' => 'Companies',
            'moduleNav' => OrganisationNav::items('companies'),
        ]);
    }
}
