<?php

namespace Modules\Organisation\Livewire;

use App\Exceptions\Domain\DomainException;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Organisation\Livewire\Concerns\ShowsOrgEmployees;
use Modules\Organisation\Models\Designation;
use Modules\Organisation\Services\DesignationService;
use Modules\Organisation\Support\OrganisationNav;

class DesignationsIndex extends Component
{
    use ShowsOrgEmployees;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public function openCreate(): void
    {
        $this->authorize('org.manage');
        $this->editingId = null;
        $this->code = '';
        $this->name = '';
        $this->showForm = true;
    }

    public function openEdit(int $designationId): void
    {
        $this->authorize('org.manage');
        $designation = Designation::query()->findOrFail($designationId);
        $this->editingId = $designation->id;
        $this->code = $designation->code;
        $this->name = $designation->name;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->code = '';
        $this->name = '';
    }

    public function save(DesignationService $designations): void
    {
        $this->authorize('org.manage');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        try {
            if ($this->editingId === null) {
                $designations->create([
                    'code' => $this->code !== ''
                        ? $this->code
                        : $this->uniqueCodeFromName($validated['name']),
                    'name' => $validated['name'],
                ]);
            } else {
                $designation = Designation::query()->findOrFail($this->editingId);
                $designations->update($designation, [
                    'code' => $designation->code,
                    'name' => $validated['name'],
                ]);
            }
        } catch (DomainException $e) {
            $this->addError('name', $e->getMessage());

            return;
        }

        $this->closeForm();
    }

    private function uniqueCodeFromName(string $name): string
    {
        $base = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $name));
        $base = substr($base !== '' ? $base : 'DESIG', 0, 16);

        $code = $base;
        $n = 2;
        while (Designation::query()->where('code', $code)->exists()) {
            $suffix = (string) $n;
            $code = substr($base, 0, max(1, 20 - strlen($suffix))).$suffix;
            $n++;
            if ($n > 9999) {
                break;
            }
        }

        return $code;
    }

    public function dismissError(string $key = 'deactivate'): void
    {
        $this->resetErrorBag($key);
    }

    public function toggleActive(int $designationId, DesignationService $designations): void
    {
        $this->authorize('org.manage');
        $this->resetErrorBag('deactivate');
        $designation = Designation::query()->findOrFail($designationId);

        try {
            if ($designation->is_active) {
                $designations->deactivate($designation);
            } else {
                $designation->update(['is_active' => true]);
            }
        } catch (DomainException $e) {
            $this->addError('deactivate', $e->getMessage());
        }
    }

    public function openEmployees(int $designationId): void
    {
        $this->authorize('org.view');
        $designation = Designation::query()->findOrFail($designationId);
        $employments = $this->constrainCurrentAssignment(
            $this->nonExitedEmploymentsQuery(),
            'designation_id',
            $designation->id,
        )->get();

        $this->presentEmployees('Employees — '.$designation->name, $employments);
    }

    public function render(): View
    {
        $this->authorize('org.view');

        $rows = Designation::query()
            ->where('is_active', true)
            ->withCount([
                'assignments as employees_count' => $this->currentAssignmentEmployeesCountConstraint(),
            ])
            ->when($this->search !== '', function ($query) {
                $query->where(function ($inner) {
                    $inner->where('code', 'like', '%'.$this->search.'%')
                        ->orWhere('name', 'like', '%'.$this->search.'%');
                });
            })
            ->orderBy('name')
            ->get();

        return view('organisation::livewire.designations-index', [
            'designations' => $rows,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Organisation',
            'title' => 'Designations',
            'moduleNav' => OrganisationNav::items('designations'),
        ]);
    }
}
