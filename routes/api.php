<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmployeeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware(['global.error', 'validate.input'])->group(function () {
    // Health check (versioned API endpoint)
    Route::get('/health', function () {
        return response()->json(['status' => 'ok']);
    })->name('health');

    // Public authentication routes
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');

    // Protected routes (verify JWT & attach user via authenticateToken middleware)
    Route::middleware('authenticate.token')->group(function () {
        // Accessible by any authenticated role
        Route::middleware('authorize.roles:ADMIN,HR,EMPLOYEE')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
            Route::get('/me', [AuthController::class, 'me'])->name('me');

            Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');

            Route::post('/attendances/clock-in', [AttendanceController::class, 'clockIn'])->name('attendances.clock-in');
            Route::post('/attendances/clock-out', [AttendanceController::class, 'clockOut'])->name('attendances.clock-out');
            Route::get('/attendances', [AttendanceController::class, 'index'])->name('attendances.index');
            Route::get('/attendances/summary/daily', [AttendanceController::class, 'dailySummary'])->name('attendances.summary.daily');
            Route::get('/attendances/summary/monthly', [AttendanceController::class, 'monthlySummary'])->name('attendances.summary.monthly');
            Route::get('/attendances/{attendance}', [AttendanceController::class, 'show'])->name('attendances.show');
        });

        // Accessible by ADMIN and HR only
        Route::middleware('authorize.roles:ADMIN,HR')->group(function () {
            Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
            Route::match(['put', 'patch'], '/employees/{employee}', [EmployeeController::class, 'update'])
                ->name('employees.update');
            Route::patch('/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])
                ->name('employees.deactivate');
            Route::patch('/employees/{employee}/reactivate', [EmployeeController::class, 'reactivate'])
                ->withTrashed()
                ->name('employees.reactivate');

            Route::post('/attendances/manual', [AttendanceController::class, 'manualEntry'])->name('attendances.manual');
        });

        // Accessible by ADMIN only
        Route::middleware('authorize.roles:ADMIN')->group(function () {
            Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])
                ->withTrashed()
                ->name('employees.destroy');
        });
    });
});
