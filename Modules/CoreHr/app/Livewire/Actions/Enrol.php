<?php

namespace Modules\CoreHr\Livewire\Actions;

use Carbon\CarbonImmutable;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Attendance\Models\Device;
use Modules\CoreHr\Livewire\Concerns\SubmitsEmploymentRequests;
use Modules\CoreHr\Models\Employment;

class Enrol extends Component
{
    use SubmitsEmploymentRequests;

    public Employment $employment;

    public string $deviceGroup = '';

    public string|int|null $deviceUserId = null;

    public string $from = '';

    public function mount(Employment $employment): void
    {
        $this->employment = $employment;
        $this->from = max(
            CarbonImmutable::now(config('app.timezone'))->toDateString(),
            $employment->hire_date->toDateString(),
        );
    }

    public function save(): void
    {
        $this->authorize('attendance.device.manage');

        $this->validate([
            'deviceGroup' => ['required', 'string', 'max:20'],
            'deviceUserId' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'],
        ]);

        $this->submitRequest('ENROL_BIOMETRIC', [
            'device_group' => trim($this->deviceGroup),
            'device_user_id' => (int) $this->deviceUserId,
            'from' => $this->from,
        ]);
    }

    public function render(): View
    {
        return view('corehr::livewire.actions.enrol', [
            'deviceGroups' => Device::query()->whereNotNull('device_group')->distinct()->orderBy('device_group')->pluck('device_group'),
        ]);
    }
}
