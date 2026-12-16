<?php

namespace Modules\Attendance\Tests\Feature\Screens;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PeriodCloseScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_period_close_route_is_removed(): void
    {
        $this->assertFalse(Route::has('attendance.period-close'));
    }
}
