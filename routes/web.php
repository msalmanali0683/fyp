<?php

use App\Http\Controllers\ProjectFileController;
use Illuminate\Support\Facades\Route;

// Private project documents: checked against the signed-in user's access.
Route::get('/files/project-phases/{projectPhase}', [ProjectFileController::class, 'phaseAttachment'])
    ->name('files.project-phase');

Route::get('/{any?}', function () {
    return view('app');
})->where('any', '^(?!api|sanctum|up|files/).*$');
