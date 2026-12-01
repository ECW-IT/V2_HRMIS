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
        if ($user === null || (! $user->can('timecard.view') && ! $user->can('employee.view'))) {
            abort(403);
        }
    }

    public function render(): View
    {
        $user = auth()->user();
        $cards = [];

        if ($user?->can('timecard.view')) {
            $cards[] = [
                'title' => 'Attendance reports',
                'description' => 'Present, absent, invalid, OT, individual summary, and corrections.',
                'route' => route('reports.attendance'),
            ];
        }

        if ($user?->can('employee.view')) {
            $cards[] = [
                'title' => 'Employee reports',
                'description' => 'Company-scoped employee and leave reports.',
                'route' => route('reports.employees'),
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
