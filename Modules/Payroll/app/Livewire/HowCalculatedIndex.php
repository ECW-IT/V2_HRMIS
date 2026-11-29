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
        $payload = $guide->build($company, $this->asOf);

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
}
