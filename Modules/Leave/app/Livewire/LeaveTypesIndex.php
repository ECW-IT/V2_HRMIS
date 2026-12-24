<?php

namespace Modules\Leave\Livewire;

use App\Support\UniqueCode;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Support\LeaveNav;

class LeaveTypesIndex extends Component
{
    public string $code = '';

    public string $name = '';

    public bool $countsAsCredited = false;

    public bool $deductsBalance = false;

    public bool $allowsHalfDay = true;

    public bool $enforceBalance = true;

    public bool $requiresDocument = false;

    public bool $isActive = true;

    public ?int $editingId = null;

    public bool $showForm = false;

    public function mount(): void
    {
        $this->authorize('leave.view');
    }

    public function openCreate(): void
    {
        $this->authorize('leave.manage');
        $this->resetForm();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('leave.manage');

        if ($this->editingId === null && trim($this->code) === '') {
            $this->code = UniqueCode::fromName(
                $this->name,
                fn (string $code): bool => LeaveType::query()->where('code', $code)->exists(),
                10,
                'LEAVE',
            );
        }

        $data = $this->validate([
            'code' => [
                'required',
                'string',
                'max:10',
                Rule::unique('leave_types', 'code')->ignore($this->editingId),
            ],
            'name' => 'required|string|max:100',
            'countsAsCredited' => 'boolean',
            'deductsBalance' => 'boolean',
            'allowsHalfDay' => 'boolean',
            'enforceBalance' => 'boolean',
            'requiresDocument' => 'boolean',
            'isActive' => 'boolean',
        ]);

        $payload = [
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'counts_as_credited' => $data['countsAsCredited'],
            'deducts_balance' => $data['deductsBalance'],
            'allows_half_day' => $data['allowsHalfDay'],
            'enforce_balance' => $data['enforceBalance'],
            'requires_document' => $data['requiresDocument'],
            'is_active' => $data['isActive'],
        ];

        if ($this->editingId) {
            LeaveType::query()->whereKey($this->editingId)->update([
                'name' => $payload['name'],
            ]);
        } else {
            LeaveType::query()->create($payload);
        }

        $this->resetForm();
        $this->showForm = false;
    }

    public function edit(int $id): void
    {
        $this->authorize('leave.manage');
        $type = LeaveType::query()->findOrFail($id);
        $this->editingId = $type->id;
        $this->code = $type->code;
        $this->name = $type->name;
        $this->countsAsCredited = $type->counts_as_credited;
        $this->deductsBalance = $type->deducts_balance;
        $this->allowsHalfDay = $type->allows_half_day;
        $this->enforceBalance = $type->enforce_balance;
        $this->requiresDocument = $type->requires_document;
        $this->isActive = $type->is_active;
        $this->showForm = true;
    }

    public function deactivate(int $id): void
    {
        $this->authorize('leave.manage');
        LeaveType::query()->whereKey($id)->update(['is_active' => false]);
    }

    public function activate(int $id): void
    {
        $this->authorize('leave.manage');
        LeaveType::query()->whereKey($id)->update(['is_active' => true]);
    }

    public function resetForm(): void
    {
        $this->editingId = null;
        $this->code = '';
        $this->name = '';
        $this->countsAsCredited = false;
        $this->deductsBalance = false;
        $this->allowsHalfDay = true;
        $this->enforceBalance = true;
        $this->requiresDocument = false;
        $this->isActive = true;
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('leave::livewire.leave-types-index', [
            'types' => LeaveType::query()->orderBy('code')->get(),
            'canManage' => auth()->user()?->can('leave.manage') ?? false,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Leave',
            'title' => 'Leave types',
            'moduleNav' => LeaveNav::items('leave-types'),
        ]);
    }
}
