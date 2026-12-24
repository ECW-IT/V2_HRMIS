<?php

namespace Modules\Payroll\Tests\Feature\Screens;

use App\Models\User;
use App\Support\Company\CompanyContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Calendar\Models\PayPeriod;
use Modules\Payroll\Enums\CalcMethod;
use Modules\Payroll\Exports\PayEntriesTemplateExport;
use Modules\Payroll\Livewire\PayEntriesIndex;
use Modules\Payroll\Models\PayComponent;
use Modules\Payroll\Models\PayEntry;
use Tests\Support\HrFixtures;
use Tests\TestCase;

class PayEntriesScreenTest extends TestCase
{
    use HrFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_screen_needs_its_permission_and_saves_a_row(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $guest = User::factory()->forCompanies([$company])->create(['must_change_password' => false]);
        $this->actingAs($guest);
        $this->get(route('payroll.pay-entries'))->assertForbidden();

        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);
        $employment = $this->hired('2026-01-01', $company);
        $period = PayPeriod::factory()->create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 11,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);
        PayComponent::factory()->create([
            'code' => 'BONUSX',
            'name' => 'Bonus entry',
            'method' => CalcMethod::ENTRY,
        ]);

        Livewire::test(PayEntriesIndex::class)
            ->call('openCreate')
            ->assertSee('BONUSX')
            ->assertSee('Bonus entry')
            ->set('payPeriodId', (string) $period->id)
            ->set('employmentId', (string) $employment->id)
            ->set('component_code', 'BONUSX')
            ->set('amount', '1500.00')
            ->set('note', 'Festival bonus')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('Bonus entry')
            ->assertSee('1500.00')
            ->assertSee('Festival bonus');

        $entry = PayEntry::query()->where('employment_id', $employment->id)->where('amount', '1500.00')->sole();

        Livewire::test(PayEntriesIndex::class)
            ->call('openEdit', $entry->id)
            ->assertSet('editingEntryId', $entry->id)
            ->set('amount', '1750.00')
            ->set('note', 'Adjusted bonus')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('1750.00')
            ->assertSee('Adjusted bonus');

        $this->assertTrue(
            PayEntry::query()
                ->where('id', $entry->id)
                ->where('amount', '1750.00')
                ->where('note', 'Adjusted bonus')
                ->exists()
        );
    }

    /** @param  list<array{0: string, 1: ?string, 2: ?string}>  $rows */
    private function makeAmountsUpload(array $rows): UploadedFile
    {
        $export = new class($rows) implements FromArray, WithHeadings
        {
            /** @param list<array{0: string, 1: ?string, 2: ?string}> $rows */
            public function __construct(private array $rows) {}

            public function headings(): array
            {
                return ['Emp no', 'Name', 'Amount'];
            }

            public function array(): array
            {
                return $this->rows;
            }
        };

        $relative = 'testing/pay-entries-screen-'.uniqid('', true).'.xlsx';
        Excel::store($export, $relative, 'local');
        $path = Storage::disk('local')->path($relative);

        return UploadedFile::fake()->createWithContent('pay_entries.xlsx', file_get_contents($path));
    }

    public function test_download_template_for_payroll_officer(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $employment = $this->paid('2026-01-01', $company);
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        Excel::fake();

        Livewire::test(PayEntriesIndex::class)
            ->call('downloadTemplate');

        Excel::assertDownloaded('pay_entries_template.xlsx', function (PayEntriesTemplateExport $export) use ($employment) {
            $rows = $export->array();

            return $export->headings() === ['Emp no', 'Name', 'Amount']
                && collect($rows)->contains(
                    fn (array $row): bool => ($row[0] ?? null) === $employment->employee_no
                        && ($row[1] ?? null) === $employment->person->name_with_initials
                        && ($row[2] ?? null) === ''
                );
        });
    }

    public function test_upload_excel_creates_entries(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        $employment = $this->paid('2026-01-01', $company);
        $period = PayPeriod::factory()->create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 11,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);
        PayComponent::factory()->create([
            'code' => 'BONUSX',
            'name' => 'Bonus entry',
            'method' => CalcMethod::ENTRY,
        ]);

        $upload = $this->makeAmountsUpload([
            [$employment->employee_no, 'Optional Name', '2500.00'],
        ]);

        Livewire::test(PayEntriesIndex::class)
            ->call('openUpload')
            ->set('uploadPeriodId', (string) $period->id)
            ->set('uploadComponentCode', 'BONUSX')
            ->set('uploadFile', $upload)
            ->call('submitUpload')
            ->assertHasNoErrors()
            ->assertSet('importErrors', [])
            ->assertSee('Added: 1');

        $this->assertTrue(
            PayEntry::query()
                ->where('employment_id', $employment->id)
                ->where('amount', '2500.00')
                ->whereHas('payComponent', fn ($q) => $q->where('code', 'BONUSX'))
                ->exists()
        );
    }

    public function test_upload_requires_period_component_and_file(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = $this->company();
        $this->loginAs('payroll-officer', $company);
        CompanyContext::set($company->id);

        Livewire::test(PayEntriesIndex::class)
            ->call('openUpload')
            ->call('submitUpload')
            ->assertHasErrors(['uploadPeriodId', 'uploadComponentCode', 'uploadFile']);
    }
}
