<?php

namespace Modules\CoreHr\Livewire;

use Livewire\Attributes\Url;

class ResignedEmployeesIndex extends EmployeesIndex
{
    /** ACTIVE, SUSPENDED, EXITED or ALL. */
    #[Url(as: 'status', except: 'ALL')]
    public string $status = 'ALL';

    public static function listUrl(): string
    {
        $query = session('employees.list.resigned', []);

        return route('employees.resigned', is_array($query) ? $query : []);
    }

    protected function hrmisActiveFilter(): bool
    {
        return false;
    }

    protected function pageTitle(): string
    {
        return 'Resigned employees';
    }

    protected function navKey(): string
    {
        return 'resigned';
    }

    protected function emptyMessage(): string
    {
        return 'No resigned employees match these filters.';
    }

    protected function showHireButton(): bool
    {
        return false;
    }

    protected function showFingerprintActions(): bool
    {
        return false;
    }

    protected function showExportDataActions(): bool
    {
        return false;
    }

    protected function showModuleFlagActions(): bool
    {
        return true;
    }
}
