<?php

use App\Http\Controllers\Admin\ManualDecisionTreeController;
use Illuminate\Support\Facades\Route;

// Require this file from routes/web.php so sessions, CSRF, and validation work.
Route::middleware(['auth', 'can:use-manual-decision-tree'])
    ->prefix('admin/manual-decision-tree')->name('admin.manual-decision-tree.')
    ->group(function () {
        Route::get('/', [ManualDecisionTreeController::class, 'index'])->name('index');
        Route::get('/sample', [ManualDecisionTreeController::class, 'sample'])->name('sample');
        Route::post('/evaluate', [ManualDecisionTreeController::class, 'evaluate'])
            ->middleware('throttle:5,1')->name('evaluate');
    });
