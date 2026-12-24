<?php

namespace App\Livewire\Reports;

use App\Support\Reports\ReportsNav;
use Illuminate\View\View;
use Livewire\Component;

class ReportsHome extends Component
{
    public function mount(): void
    {
        $user = auth()->user();
        if ($user === null || (! $user->can('timecard.view') && ! $user->can('employee.view') && ! $user->can('payroll.view'))) {
            abort(403);
        }
    }

    public function render(): View
    {
        $user = auth()->user();
        $cards = [];

        if ($user?->can('timecard.view')) {
            $cards[] = [
                'icon' => '⏱️',
                'title' => 'Attendance reports',
                'route' => route('reports.attendance'),
            ];
        }

        if ($user?->can('employee.view')) {
            $cards[] = [
                'icon' => '👥',
                'title' => 'Employee reports',
                'route' => route('reports.employees'),
            ];
        }

        if ($user?->can('payroll.view')) {
            $cards[] = [
                'icon' => '💰',
                'title' => 'Payroll reports',
                'route' => route('reports.payroll'),
            ];
        }

        return view('livewire.reports.reports-home', [
            'cards' => $cards,
        ])->layout('components.layouts.module', [
            'moduleName' => 'Reports',
            'title' => 'Reports',
            'moduleNav' => ReportsNav::items('home'),
        ]);
    }
}
