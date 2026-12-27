<?php

namespace Modules\Attendance\Tests\Unit;

use Modules\Attendance\Support\OtHours;
use PHPUnit\Framework\TestCase;

class OtHoursTest extends TestCase
{
    public function test_minutes_display_as_hours_and_minutes(): void
    {
        $this->assertSame('0h 0m', OtHours::display(0));
        $this->assertSame('0h 30m', OtHours::display(30));
        $this->assertSame('1h 0m', OtHours::display(60));
        $this->assertSame('2h 30m', OtHours::display(150));
    }
}
