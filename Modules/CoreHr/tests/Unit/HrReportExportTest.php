<?php

namespace Modules\CoreHr\Tests\Unit;

use Modules\CoreHr\Exports\HrReportExport;
use PHPUnit\Framework\TestCase;

class HrReportExportTest extends TestCase
{
    public function test_converts_formatted_amounts_to_numbers(): void
    {
        $export = new HrReportExport(
            'Active Employees',
            ['Employee no.', 'Basic salary', 'Performance allowance', 'NIC'],
            [
                ['ECW 002', '50,000.00', '20,000.00', '851234567V'],
                ['ECW 003', '40,000.00', null, '199012345678'],
            ],
        );

        $rows = $export->array();

        $this->assertSame('ECW 002', $rows[0][0]);
        $this->assertSame(50000.0, $rows[0][1]);
        $this->assertSame(20000.0, $rows[0][2]);
        $this->assertSame('851234567V', $rows[0][3]);
        $this->assertSame(40000.0, $rows[1][1]);
        $this->assertNull($rows[1][2]);
        $this->assertSame('199012345678', $rows[1][3]);

        $this->assertArrayHasKey('B', $export->columnFormats());
        $this->assertArrayHasKey('C', $export->columnFormats());
        $this->assertArrayNotHasKey('A', $export->columnFormats());
        $this->assertArrayNotHasKey('D', $export->columnFormats());
    }
}
