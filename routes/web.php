<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ToolController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', [PipelineController::class, 'index'])->name('pipelines.index');
    Route::get('/pipelines/create', [PipelineController::class, 'create'])->name('pipelines.create');
    Route::post('/pipelines', [PipelineController::class, 'store'])->name('pipelines.store');
    Route::get('/pipelines/{pipeline}', [PipelineController::class, 'show'])->name('pipelines.show');
    Route::post('/pipelines/{pipeline}/branches', [PipelineController::class, 'branch'])->name('branches.store');
    Route::post('/branches/{branch}/run', [PipelineController::class, 'run'])->name('branches.run');
    Route::post('/runs/{run}/cancel', [PipelineController::class, 'cancel'])->name('runs.cancel');
    Route::get('/outputs/{output}/download', [PipelineController::class, 'output'])->name('outputs.download');
    Route::get('/files/{file}/download', [PipelineController::class, 'file'])->name('files.download');
    Route::get('/settings/tools', [ToolController::class, 'index'])->name('tools.index');
    Route::put('/settings/tools/{tool}', [ToolController::class, 'update'])->name('tools.update');
    Route::post('/settings/tools/{tool}/check', [ToolController::class, 'check'])->name('tools.check');
});
