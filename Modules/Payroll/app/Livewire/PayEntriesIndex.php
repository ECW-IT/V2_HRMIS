<?php

namespace Modules\Payroll\Livewire;

use App\Exceptions\Domain\DomainException;
use App\Support\Company\CompanyContext;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AccessControl\Support\PageAccess;
use Modules\Calendar\Models\PayPeriod;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Enums\PayEntryStatus;
use Modules\Payroll\Exports\PayEntriesTemplateExport;
use Modules\Payroll\Imports\PayEntriesSimpleImport;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayEntry;
use Modules\Payroll\Services\PayEntryService;
use Modules\Payroll\Support\PayrollNav;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayEntriesIndex extends Component
{
    use WithFileUploads;

    public bool $showForm = false;

    public ?int $editingEntryId = null;

    public string $payPeriodId = '';

    public string $employmentId = '';

    public string $component_code = '';

    public string $quantity = '';

    public string $amount = '';

    public string $reference = '';

    public string $note = '';

    public ?string $formError = null;

    public bool $showUpload = false;

    public $uploadFile = null;

    public string $uploadPeriodId = '';

    public string $uploadComponentCode = '';

    public string $importMessage = '';

    /** @var list<string> */
    public array $importErrors = [];

    /** @var list<array{employee_no: string, name: ?string, amount: ?string}> */
    public array $uploadPreview = [];

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function openCreate(): void
    {
        $this->authorize('pay-entry.manage');
        $this->resetEntryForm();
        $this->editingEntryId = null;
        $this->formError = null;
        $this->showForm = true;
        $this->showUpload = false;
    }

    public function openEdit(int $entryId): void
    {
        $this->authorize('pay-entry.manage');

        $entry = PayEntry::query()->with('payComponent')->findOrFail($entryId);
        if ($entry->status !== PayEntryStatus::ACTIVE) {
            $this->formError = 'Only an active pay entry can be edited.';

            return;
        }

        $this->editingEntryId = $entry->id;
        $this->payPeriodId = (string) $entry->pay_period_id;
        $this->employmentId = (string) $entry->employment_id;
        $this->component_code = (string) ($entry->payComponent?->code ?? '');
        $this->quantity = $entry->quantity !== null ? (string) $entry->quantity : '';
        $this->amount = $entry->amount !== null ? (string) $entry->amount : '';
        $this->reference = $entry->reference ?? '';
        $this->note = $entry->note ?? '';
        $this->formError = null;
        $this->showForm = true;
        $this->showUpload = false;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingEntryId = null;
        $this->formError = null;
        $this->resetEntryForm();
    }

    public function save(PayEntryService $entries): void
    {
        $this->authorize('pay-entry.manage');
        $this->formError = null;

        $rules = [
            'quantity' => ['nullable', 'string'],
            'amount' => ['nullable', 'string'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->editingEntryId === null) {
            $rules = array_merge([
                'payPeriodId' => ['required', 'integer'],
                'employmentId' => ['required', 'integer'],
                'component_code' => ['required', 'string'],
            ], $rules);
        }

        $this->validate($rules);

        $payload = [
            'quantity' => $this->quantity !== '' ? $this->quantity : null,
            'amount' => $this->amount !== '' ? $this->amount : null,
            'reference' => $this->reference !== '' ? $this->reference : null,
            'note' => $this->note !== '' ? $this->note : null,
        ];

        try {
            if ($this->editingEntryId !== null) {
                $entries->update(
                    PayEntry::query()->findOrFail($this->editingEntryId),
                    $payload,
                    auth()->user(),
                );
            } else {
                $entries->add(
                    Employment::query()->findOrFail((int) $this->employmentId),
                    PayPeriod::query()->findOrFail((int) $this->payPeriodId),
                    array_merge($payload, ['component_code' => $this->component_code]),
                    auth()->user(),
                );
            }
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();

            return;
        }

        $this->closeForm();
    }

    public function cancel(int $entryId, PayEntryService $entries): void
    {
        $this->authorize('pay-entry.manage');
        $this->formError = null;

        try {
            $entries->cancel(PayEntry::query()->findOrFail($entryId), auth()->user());
        } catch (DomainException $e) {
            $this->formError = $e->getMessage();
        }
    }

    private function resetEntryForm(): void
    {
        $this->employmentId = '';
        $this->component_code = '';
        $this->quantity = '';
        $this->amount = '';
        $this->reference = '';
        $this->note = '';
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        PageAccess::authorizeAny(['payroll.view', 'pay-entry.manage']);

        if (CompanyContext::id() === null) {
            abort(403, 'Select a company in the header first.');
        }

        return Excel::download(
            new PayEntriesTemplateExport,
            'pay_entries_template.xlsx'
        );
    }

    public function openUpload(): void
    {
        $this->authorize('pay-entry.manage');
        $this->showUpload = true;
        $this->uploadFile = null;
        $this->uploadPeriodId = $this->payPeriodId;
        $this->uploadComponentCode = '';
        $this->importMessage = '';
        $this->importErrors = [];
        $this->uploadPreview = [];
        $this->resetValidation();
    }

    public function closeUpload(): void
    {
        $this->showUpload = false;
        $this->uploadFile = null;
        $this->importMessage = '';
        $this->importErrors = [];
        $this->uploadPreview = [];
        $this->resetValidation();
    }

    public function updatedUploadFile(): void
    {
        $this->uploadPreview = [];
        $this->importMessage = '';
        $this->importErrors = [];

        if ($this->uploadFile === null) {
            return;
        }

        $this->validate([
            'uploadFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        try {
            $import = new PayEntriesSimpleImport;
            Excel::import($import, $this->uploadFile->getRealPath());
            $this->uploadPreview = collect($import->rows)
                ->filter(fn (array $row): bool => $row['amount'] !== null && $row['amount'] !== '')
                ->map(fn (array $row): array => [
                    'employee_no' => $row['employee_no'],
                    'name' => $row['name'],
                    'amount' => $row['amount'],
                ])
                ->values()
                ->all();
        } catch (\Throwable) {
            $this->uploadPreview = [];
            $this->importErrors = ['Could not read the Excel file. Use the template columns Emp no, Name and Amount.'];
        }
    }

    public function submitUpload(PayEntryService $entries): void
    {
        $this->authorize('pay-entry.manage');
        $this->importMessage = '';
        $this->importErrors = [];

        if (CompanyContext::id() === null) {
            $this->importErrors = ['Select a company in the header first.'];

            return;
        }

        $this->validate([
            'uploadPeriodId' => ['required', 'integer'],
            'uploadComponentCode' => ['required', 'string'],
            'uploadFile' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        try {
            $result = $entries->importAmounts(
                PayPeriod::query()->findOrFail((int) $this->uploadPeriodId),
                $this->uploadComponentCode,
                $this->uploadFile->getRealPath(),
                auth()->user(),
            );
        } catch (DomainException $e) {
            $this->importErrors = [$e->getMessage()];

            return;
        }

        if ($result['errors'] !== []) {
            $this->importErrors = collect($result['errors'])
                ->map(fn (string $message, int $row) => "Row {$row}: {$message}")
                ->values()
                ->all();
            $this->importMessage = '';

            return;
        }

        $this->importMessage = 'Upload completed. Added: '.$result['added'].'.';
        $this->uploadFile = null;
        $this->uploadPreview = [];
        $this->payPeriodId = $this->uploadPeriodId;
    }

    public function render(): View
    {
        PageAccess::authorizeAny(['payroll.view', 'pay-entry.manage']);

        $rows = PayEntry::query()->with(['employment.person', 'payComponent'])->orderByDesc('id');
        if ($this->payPeriodId !== '') {
            $rows->where('pay_period_id', (int) $this->payPeriodId);
        }

        $employments = Employment::query()->with('person')->orderBy('employee_no')->get();
        $components = PayComponent::query()->where('is_active', true)->orderBy('code')->get();

        return view('payroll::livewire.pay-entries-index', [
            'entries' => $rows->get(),
            'employments' => $employments,
            'employeeOptions' => $employments->map(fn (Employment $employment) => [
                'id' => (string) $employment->id,
                'label' => $employment->employee_no.' — '.($employment->person?->displayCallingName() ?? ''),
            ])->all(),
            'periods' => PayPeriod::query()->orderByDesc('start_date')->get(),
            'components' => $components,
            'componentOptions' => $components->map(fn (PayComponent $component) => [
                'id' => $component->code,
                'label' => $component->code.' — '.$component->name,
            ])->all(),
            'active' => PayEntryStatus::ACTIVE,
            'canManage' => auth()->user()?->can('pay-entry.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'Pay entries',
            'moduleNav' => PayrollNav::items('pay-entries'),
        ]);
    }
}
