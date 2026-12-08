<?php

namespace Modules\Payroll\Services;

use Illuminate\Support\Facades\Auth;
use Modules\CoreHr\Models\Employment;
use Modules\Payroll\Exceptions\InvalidPayRunAction;
use Modules\Payroll\Models\PayRun;
use Modules\Payroll\Models\PayRunEmployee;
use Modules\Payroll\Reports\PayslipData;
use Modules\Payroll\Reports\ReportAccess;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Language\LanguageToFont;
use Mpdf\Mpdf;

final class PayslipService
{
    /** XPrinter 80mm thermal roll width. */
    private const WIDTH_MM = 80.0;

    private const MARGIN_LEFT_MM = 1.0;

    private const MARGIN_RIGHT_MM = 1.0;

    private const MAX_HEIGHT_MM = 400.0;

    private const MIN_HEIGHT_MM = 60.0;

    private const BOTTOM_PADDING_MM = 8.0;

    public function __construct(
        private readonly PayslipData $data,
        private readonly ReportAccess $access,
    ) {}

    /** Raw PDF binary for one employee (80mm width, height fitted to content). */
    public function pdf(PayRunEmployee $e): string
    {
        $user = Auth::user();
        $this->access->assertCanExport($e->payRun, $user);
        $this->assertPayrollActive($e);

        return $this->renderFitted([
            $this->data->for($e),
        ]);
    }

    /** One PDF with a fitted page per employee, in employee-number order. */
    public function pdfForRun(PayRun $run, ?int $orgUnitId = null): string
    {
        $user = Auth::user();
        $this->access->assertCanExport($run, $user);
        $this->access->assertDraftable($run);

        return $this->renderEmployees(
            $this->access->okEmployees($run, $orgUnitId)->all(),
        );
    }

    /**
     * One PDF for the selected pay-run employees (employee-number order).
     *
     * @param  list<int|string>  $payRunEmployeeIds
     */
    public function pdfForSelected(PayRun $run, array $payRunEmployeeIds): string
    {
        $user = Auth::user();
        $this->access->assertCanExport($run, $user);
        $this->access->assertDraftable($run);

        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => (int) $id,
            $payRunEmployeeIds,
        ), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            throw new InvalidPayRunAction('Select at least one employee.');
        }

        $selected = $this->access->okEmployees($run)
            ->whereIn('id', $ids)
            ->values()
            ->all();

        return $this->renderEmployees($selected);
    }

    /** @param  list<PayRunEmployee>  $employees */
    private function renderEmployees(array $employees): string
    {
        $payslips = [];
        foreach ($employees as $employee) {
            $employment = Employment::query()->find($employee->employment_id);
            if ($employment === null || ! $employment->payroll_active) {
                continue;
            }
            $payslips[] = $this->data->for($employee);
        }

        if ($payslips === []) {
            throw new InvalidPayRunAction('No payslips to print.');
        }

        $slips = [];
        foreach ($payslips as $payload) {
            $slips[] = $this->renderFitted([$payload]);
        }

        return count($slips) === 1 ? $slips[0] : $this->mergeSlips($slips);
    }

    /** @param  list<array<string, mixed>>  $payslips */
    private function renderFitted(array $payslips): string
    {
        $html = view('payroll::pdf.payslip', [
            'payslips' => $payslips,
            'generatedAt' => now(config('app.timezone'))->format('Y-m-d H:i'),
            'pdfEngine' => 'mpdf',
        ])->render();

        $tempDir = $this->ensureTempDir();
        $fontConfig = $this->fontConfig();

        $probe = $this->makeMpdf(self::MAX_HEIGHT_MM, $tempDir, $fontConfig);
        $probe->SetAutoPageBreak(false);
        $probe->WriteHTML($html);
        $measuredHeight = (float) $probe->y + self::BOTTOM_PADDING_MM;
        unset($probe);

        $heightMm = min(
            self::MAX_HEIGHT_MM,
            max(self::MIN_HEIGHT_MM, round($measuredHeight, 2)),
        );

        $final = $this->makeMpdf($heightMm, $tempDir, $fontConfig);
        $final->SetAutoPageBreak(false);
        $final->WriteHTML($html);
        $output = $final->Output('', 'S');
        unset($final);

        if ($output === '' || $output === false || ! str_starts_with((string) $output, '%PDF')) {
            throw new \RuntimeException('Payslip PDF output is empty or invalid.');
        }

        return (string) $output;
    }

    /** @param  list<string>  $slipPdfs */
    private function mergeSlips(array $slipPdfs): string
    {
        $tempDir = $this->ensureTempDir();
        $fontConfig = $this->fontConfig();
        $tempFiles = [];

        try {
            foreach ($slipPdfs as $slipPdf) {
                $path = $tempDir.DIRECTORY_SEPARATOR.'slip_'.str_replace('.', '', uniqid('', true)).'.pdf';
                if (file_put_contents($path, $slipPdf) === false) {
                    throw new \RuntimeException('Unable to write temporary payslip PDF.');
                }
                $tempFiles[] = $path;
            }

            $merged = $this->makeMpdf(self::MIN_HEIGHT_MM, $tempDir, $fontConfig);

            foreach ($tempFiles as $path) {
                $pageCount = $merged->setSourceFile($path);
                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $tplId = $merged->importPage($pageNo);
                    $size = $merged->getTemplateSize($tplId);
                    $pageWidth = (float) ($size['width'] ?? self::WIDTH_MM);
                    $pageHeight = (float) ($size['height'] ?? self::MIN_HEIGHT_MM);
                    $merged->AddPageByArray([
                        'orientation' => $size['orientation'] ?? 'P',
                        'newformat' => [$pageWidth, $pageHeight],
                    ]);
                    $merged->useTemplate($tplId);
                }
            }

            $output = $merged->Output('', 'S');
            unset($merged);

            if ($output === '' || $output === false) {
                throw new \RuntimeException('Merged payslip PDF output is empty.');
            }

            return (string) $output;
        } finally {
            foreach ($tempFiles as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /** @param  array{fontDir: list<string>, fontdata: array<string, mixed>}  $fontConfig */
    private function makeMpdf(float $heightMm, string $tempDir, array $fontConfig): Mpdf
    {
        return new Mpdf([
            'mode' => 'utf-8',
            'format' => [self::WIDTH_MM, $heightMm],
            'margin_left' => self::MARGIN_LEFT_MM,
            'margin_right' => self::MARGIN_RIGHT_MM,
            'margin_top' => 4.0,
            'margin_bottom' => 0,
            'tempDir' => $tempDir,
            'fontDir' => $fontConfig['fontDir'],
            'fontdata' => $fontConfig['fontdata'],
            'default_font' => 'aptosnarrow',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'languageToFont' => new class extends LanguageToFont
            {
                public function getLanguageOptions($llcc, $adobeCJK)
                {
                    $tags = explode('-', strtolower((string) $llcc));
                    $lang = $tags[0] ?? '';
                    if ($lang === 'si' || $lang === 'sin') {
                        return [false, 'abhaya'];
                    }

                    return parent::getLanguageOptions($llcc, $adobeCJK);
                }
            },
        ]);
    }

    /** @return array{fontDir: list<string>, fontdata: array<string, mixed>} */
    private function fontConfig(): array
    {
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontDirs[] = public_path('fonts/abhaya-libre');
        $fontDirs[] = public_path('fonts/aptos-narrow');
        $fontDirs[] = public_path('fonts/arial');

        $fontdata = (new FontVariables)->getDefaults()['fontdata'];
        $fontdata['aptosnarrow'] = [
            'R' => 'Aptos-Narrow.ttf',
            'B' => 'Aptos-Narrow-Bold.ttf',
        ];
        // useOTL is required so Sinhala vowel signs (ේ, ී, …) combine correctly.
        $fontdata['abhaya'] = [
            'R' => 'AbhayaLibre-Regular.ttf',
            'B' => 'AbhayaLibre-Bold.ttf',
            'useOTL' => 0xFF,
        ];
        $fontdata['abhayabold'] = [
            'R' => 'AbhayaLibre-Bold.ttf',
            'useOTL' => 0xFF,
        ];
        $fontdata['arial'] = [
            'R' => 'arial.ttf',
            'B' => 'arialbd.ttf',
        ];

        return [
            'fontDir' => array_values($fontDirs),
            'fontdata' => $fontdata,
        ];
    }

    private function ensureTempDir(): string
    {
        $dir = storage_path('app/mpdf');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Unable to create mPDF temp directory.');
        }

        // Drop stale Abhaya caches so useOTL Sinhala shaping is picked up.
        foreach (glob($dir.DIRECTORY_SEPARATOR.'ttfontdata'.DIRECTORY_SEPARATOR.'abhaya*') ?: [] as $cached) {
            @unlink($cached);
        }

        return $dir;
    }

    private function assertPayrollActive(PayRunEmployee $e): void
    {
        $employment = Employment::query()->find($e->employment_id);
        if ($employment === null || ! $employment->payroll_active) {
            throw new InvalidPayRunAction('Payroll is not active for this employee.');
        }
    }
}
