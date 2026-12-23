<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmployeeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware('validate.input')->group(function () {
    // Health check (versioned API endpoint)
    Route::get('/health', function () {
        return response()->json(['status' => 'ok']);
    })->name('health');

    // Public authentication routes
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');

    // Protected routes (require a valid JWT)
    Route::middleware('auth:api')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');

        Route::apiResource('employees', EmployeeController::class)->except(['destroy']);
        Route::patch('/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])
            ->name('employees.deactivate');
        Route::patch('/employees/{employee}/reactivate', [EmployeeController::class, 'reactivate'])
            ->withTrashed()
            ->name('employees.reactivate');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])
            ->withTrashed()
            ->name('employees.destroy');
    });
});
