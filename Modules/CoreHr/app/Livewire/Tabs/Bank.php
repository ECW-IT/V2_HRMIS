<?php

namespace Modules\CoreHr\Livewire\Tabs;

use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\CoreHr\Livewire\Concerns\LoadsBankOptions;
use Modules\CoreHr\Livewire\Concerns\RejectsResignedMutations;
use Modules\CoreHr\Livewire\Concerns\SubmitsEmploymentRequests;
use Modules\CoreHr\Models\Bank as BankModel;
use Modules\CoreHr\Models\BankBranch;
use Modules\CoreHr\Models\EmployeeBankAccount;
use Modules\CoreHr\Models\Employment;
use Modules\CoreHr\Support\EditChangePreview;

class Bank extends Component
{
    use LoadsBankOptions;
    use RejectsResignedMutations;
    use SubmitsEmploymentRequests;

    public Employment $employment;

    public string $effectiveFrom = '';

    public string|int|null $bankId = null;

    public string|int|null $bankBranchId = null;

    public string $accountNo = '';

    public string $accountName = '';

    public function mount(Employment $employment): void
    {
        $this->employment = $employment;
        $this->flashOnParent = false;
        $this->fillFromCurrent();
    }

    public function placeholder(array $params = []): string
    {
        return <<<'HTML'
        <div data-edit-panel-loading class="py-3 text-sm text-slate-500">Loading bank details…</div>
        HTML;
    }

    #[On('collect-edit-preview')]
    public function collectEditPreview(): array
    {
        $this->skipRender();
        $rows = $this->buildEditPreviewRows();
        $this->dispatch('edit-preview-chunk', changes: $rows);

        return $rows;
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    public function previewEditChanges(): array
    {
        $this->skipRender();

        return $this->buildEditPreviewRows();
    }

    #[On('save-edit-form')]
    public function saveFromEditForm(string $reason = '', string $effectiveDate = ''): void
    {
        if (! auth()->user()?->can('employee.bank.manage')) {
            return;
        }

        if ($this->buildEditPreviewRows() === []) {
            return;
        }

        if (trim($effectiveDate) !== '') {
            $this->effectiveFrom = trim($effectiveDate);
        }

        $this->save();

        if ($this->errorMessage !== '') {
            $this->dispatch('edit-form-error', message: $this->errorMessage);

            return;
        }

        if ($this->message !== '') {
            $this->dispatch('employment-updated', message: $this->message);
            $this->message = '';
        }
    }

    /** @return list<array{field: string, label: string, old: string, new: string}> */
    private function buildEditPreviewRows(): array
    {
        if (! auth()->user()?->can('employee.bank.manage')) {
            return [];
        }

        $current = $this->currentAccount();
        $rows = [];
        $compare = function (string $field, mixed $old, mixed $new) use (&$rows): void {
            if (EditChangePreview::display($old) === EditChangePreview::display($new)) {
                return;
            }
            $rows[] = EditChangePreview::row($field, EditChangePreview::labelFor($field), $old, $new);
        };

        $compare('bank_id', $current?->bank?->name, $this->bankId ? BankModel::query()->whereKey((int) $this->bankId)->value('name') : null);
        $compare('bank_branch_id', $current?->branch?->name, $this->bankBranchId ? BankBranch::query()->whereKey((int) $this->bankBranchId)->value('name') : null);
        $compare('account_no', $current && ! $current->is_cash ? $current->account_no : null, trim($this->accountNo) !== '' ? trim($this->accountNo) : null);

        return $rows;
    }

    public function save(): void
    {
        $this->authorize('employee.bank.manage');
        $this->ensureNotResigned();

        if ($this->effectiveFrom === '') {
            $this->effectiveFrom = max(
                CarbonImmutable::now(config('app.timezone'))->toDateString(),
                $this->employment->hire_date->toDateString(),
            );
        }
        $this->accountName = (string) $this->employment->person->name_with_initials;

        $this->validate([
            'effectiveFrom' => ['required', 'date_format:Y-m-d'],
            'bankId' => ['required', 'integer'],
            'bankBranchId' => ['required', 'integer'],
            'accountNo' => ['required', 'string', 'max:30'],
            'accountName' => ['required', 'string', 'max:150'],
        ]);

        $this->submitRequest('SET_BANK', [
            'account' => [
                'effective_from' => $this->effectiveFrom,
                'is_cash' => false,
                'bank_id' => (int) $this->bankId,
                'bank_branch_id' => (int) $this->bankBranchId,
                'account_no' => $this->accountNo,
                'account_name' => $this->accountName,
            ],
        ]);
    }

    public function render(): View
    {
        $this->authorize('employee.bank.view');

        $current = $this->currentAccount();

        return view('corehr::livewire.tabs.bank', [
            ...$this->bankOptions(),
            'current' => $current,
        ]);
    }

    private function fillFromCurrent(): void
    {
        $current = $this->currentAccount();
        if ($current === null || $current->is_cash) {
            $this->bankId = null;
            $this->bankBranchId = null;
            $this->accountNo = '';
            $this->accountName = (string) $this->employment->person->name_with_initials;

            return;
        }

        $this->bankId = $current->bank_id;
        $this->bankBranchId = $current->bank_branch_id;
        $this->accountNo = (string) $current->account_no;
        $this->accountName = (string) ($current->account_name ?: $this->employment->person->name_with_initials);
    }

    private function currentAccount(): ?EmployeeBankAccount
    {
        $today = CarbonImmutable::now(config('app.timezone'))->toDateString();

        return EmployeeBankAccount::query()
            ->with(['bank', 'branch'])
            ->where('employment_id', $this->employment->id)
            ->whereDate('effective_from', '<=', $today)
            ->where(function ($query) use ($today) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $today);
            })
            ->orderByDesc('effective_from')
            ->first();
    }
}
