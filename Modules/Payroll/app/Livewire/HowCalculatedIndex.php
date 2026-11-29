<?php

namespace Modules\Payroll\Livewire;

use App\Support\Company\CompanyContext;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Organisation\Models\Company;
use Modules\Payroll\Services\HowCalculatedGuideService;
use Modules\Payroll\Support\PayrollNav;
use RuntimeException;

class HowCalculatedIndex extends Component
{
    public string $asOf = '';

    public string $basicSalary = '45000.00';

    public string $workingDays = '24.00';

    public string $expectedDays = '25.0';

    public string $otHours = '10.00';

    public string $lateMinutes = '30';

    public string $extraDays = '1.00';

    public function boot(): void
    {
        CompanyContext::ensureSoleSelected();
    }

    public function mount(): void
    {
        $this->authorize('payroll.view');
        $this->asOf = now(config('app.timezone'))->toDateString();
    }

    public function render(HowCalculatedGuideService $guide): View
    {
        $this->authorize('payroll.view');

        $companyId = CompanyContext::id();
        if ($companyId === null) {
            throw new RuntimeException('Select a company.');
        }

        $company = Company::query()->findOrFail($companyId);
        $payload = $guide->build($company, $this->asOf, $this->examples());

        return view('payroll::livewire.how-calculated-index', [
            'common' => $payload['common'],
            'categories' => $payload['categories'],
            'missing' => $payload['missing'],
            'asOfDisplay' => $payload['as_of'],
        ])->layout('components.layouts.module', [
            'moduleName' => 'Payroll',
            'title' => 'How calculated',
            'moduleNav' => PayrollNav::items('how-calculated'),
        ]);
    }

    /**
     * @return array{
     *   basic: string,
     *   working_days: string,
     *   expected_days: string,
     *   ot_hours: string,
     *   late_minutes: int,
     *   extra_days: string
     * }
     */
    private function examples(): array
    {
        return [
            'basic' => $this->positiveDecimal($this->basicSalary, '45000.00'),
            'working_days' => $this->positiveDecimal($this->workingDays, '24.00'),
            'expected_days' => $this->positiveDecimal($this->expectedDays, '25.0', allowZero: false),
            'ot_hours' => $this->positiveDecimal($this->otHours, '10.00'),
            'late_minutes' => max(0, (int) $this->lateMinutes),
            'extra_days' => $this->positiveDecimal($this->extraDays, '1.00'),
        ];
    }

    private function positiveDecimal(string $value, string $fallback, bool $allowZero = true): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || ! is_numeric($trimmed)) {
            return $fallback;
        }

        $number = (float) $trimmed;
        if ($number < 0 || (! $allowZero && $number <= 0)) {
            return $fallback;
        }

        return $trimmed;
    }
}
