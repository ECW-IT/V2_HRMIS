<?php

namespace Modules\Leave\Livewire;

use App\Support\Company\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Attendance\Support\AttendanceNav;
use Modules\CoreHr\Enums\EmploymentStatus;
use Modules\CoreHr\Models\Employment;
use Modules\Leave\Exports\LeaveRosterExport;
use Modules\Leave\Services\LeaveRosterService;
use Modules\Organisation\Enums\OrgUnitType;
use Modules\Organisation\Models\OrgUnit;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveRoster extends Component
{
    public string $month = '';

    public string $orgUnitId = '';

    public string $employmentId = '';

    public function mount(): void
    {
        $this->authorize('leave.view');
        CompanyContext::ensureSoleSelected();
        $this->month = now(config('app.timezone'))->format('Y-m');
    }

    public function previousMonth(): void
    {
        $this->month = Carbon::createFromFormat('Y-m', $this->month)->subMonthNoOverflow()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $this->month = Carbon::createFromFormat('Y-m', $this->month)->addMonthNoOverflow()->format('Y-m');
    }

    public function downloadExcel(LeaveRosterService $roster): BinaryFileResponse
    {
        $this->authorize('leave.view');
        $data = $this->rosterData($roster);
        $filename = 'leave-roster-'.$this->month.'.xlsx';

        return Excel::download(new LeaveRosterExport($data), $filename);
    }

    public function downloadPdf(LeaveRosterService $roster): StreamedResponse
    {
        $this->authorize('leave.view');
        $data = $this->rosterData($roster);
        $pdf = Pdf::loadView('leave::pdf.leave-roster', [
            'roster' => $data,
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'leave-roster-'.$this->month.'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function render(LeaveRosterService $roster): View
    {
        $this->authorize('leave.view');
        CompanyContext::ensureSoleSelected();

        return view('leave::livewire.leave-roster', [
            'roster' => $this->rosterData($roster),
            'sectionOptions' => $this->sectionOptions(),
            'employeeOptions' => $this->employeeOptions(),
            'monthLabel' => Carbon::createFromFormat('Y-m', $this->month)->format('F Y'),
        ])->layout('components.layouts.module', [
            'moduleName' => 'Time & Leave',
            'title' => 'Leave roster',
            'moduleNav' => AttendanceNav::items('leave-roster'),
        ]);
    }

    /** @return array<string, mixed> */
    private function rosterData(LeaveRosterService $roster): array
    {
        return $roster->build(
            $this->month,
            CompanyContext::id(),
            $this->orgUnitId !== '' ? (int) $this->orgUnitId : null,
            $this->employmentId !== '' ? (int) $this->employmentId : null,
        );
    }

    /** @return list<array{id: string, label: string}> */
    private function sectionOptions(): array
    {
        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null
            ? [$companyId]
            : CompanyContext::permittedIds();

        if ($companyIds === []) {
            return [];
        }

        return OrgUnit::withoutGlobalScopes()
            ->whereIn('company_id', $companyIds)
            ->whereIn('type', [OrgUnitType::SECTION, OrgUnitType::DEPARTMENT])
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (OrgUnit $unit) => [
                'id' => (string) $unit->id,
                'label' => $unit->name.' ('.$unit->type->value.')',
            ])
            ->values()
            ->all();
    }

    /** @return list<array{id: string, label: string}> */
    private function employeeOptions(): array
    {
        $companyId = CompanyContext::id();
        $companyIds = $companyId !== null
            ? [$companyId]
            : CompanyContext::permittedIds();

        if ($companyIds === []) {
            return [];
        }

        return Employment::withoutGlobalScopes()
            ->with('person')
            ->whereIn('company_id', $companyIds)
            ->where('status', EmploymentStatus::ACTIVE)
            ->where('hrmis_active', true)
            ->orderBy('employee_no')
            ->get()
            ->map(fn (Employment $employment) => [
                'id' => (string) $employment->id,
                'label' => trim($employment->employee_no.' · '.($employment->person?->name_with_initials ?? '')),
            ])
            ->values()
            ->all();
    }
}
