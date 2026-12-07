<?php

use App\Http\Controllers\Api\StudentAuthController;
use App\Http\Controllers\Api\StudentExamController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/student')->group(function () {
    Route::get('/app-version', [StudentAuthController::class, 'appVersion'])->middleware('throttle:student-app-version');
    Route::post('/login', [StudentAuthController::class, 'login'])->middleware('throttle:student-login');

    Route::middleware(['auth:sanctum', 'throttle:student-api'])->group(function () {
        Route::post('/logout', [StudentAuthController::class, 'logout']);
        Route::get('/exams', [StudentExamController::class, 'index']);
        Route::get('/exams/{exam}/review', [StudentExamController::class, 'review']);
        Route::post('/exams/{exam}/start', [StudentExamController::class, 'start']);
        Route::post('/attempts/{attempt}/sync', [StudentExamController::class, 'sync']);
        Route::post('/attempts/{attempt}/violation', [StudentExamController::class, 'violation']);
        Route::post('/attempts/{attempt}/submit', [StudentExamController::class, 'submit']);
    });
});
