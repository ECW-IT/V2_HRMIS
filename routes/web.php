<?php

use App\Livewire\ChangePassword;
use App\Livewire\Login;
use App\Livewire\Reports\ReportsHome;
use Illuminate\Support\Facades\Route;
use Modules\Attendance\Livewire\AttendanceReportsIndex;
use Modules\CoreHr\Livewire\HrReportsIndex;
use Modules\Payroll\Livewire\PayrollReportsIndex;

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::post('/logout', function () {
    auth()->logout();

    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth')->name('logout');

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::view('/', 'dashboard')->name('home');

    Route::get('/reports', ReportsHome::class)->name('reports.index');
    Route::middleware('can:timecard.view')
        ->get('/reports/attendance', AttendanceReportsIndex::class)
        ->name('reports.attendance');
    Route::middleware('can:employee.view')
        ->get('/reports/employees', HrReportsIndex::class)
        ->name('reports.employees');
    Route::middleware('can:payroll.view')
        ->get('/reports/payroll', PayrollReportsIndex::class)
        ->name('reports.payroll');
});

Route::get('/password/change', ChangePassword::class)
    ->middleware('auth')
    ->name('password.change');
