<?php

use App\Http\Controllers\BacklogController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SprintController;
use Illuminate\Support\Facades\Route;

// ? The project is determined by the token, so there is no project uuid in the urls
Route::prefix('/v1')->middleware(['auth:sanctum', 'project-token', 'abilities:project:read'])->group(function() {
    // ? Project
    Route::get('/project', [ProjectController::class, 'getProject']);
    Route::get('/context', [ProjectController::class, 'getContext']);
    Route::get('/activity', [ProjectController::class, 'getActivity']);

    // ? Sprints
    Route::get('/sprints', [SprintController::class, 'getSprints']);
    Route::get('/sprints/{uuid}/board', [SprintController::class, 'getBoard'])->whereUuid('uuid');

    // ? Cards
    Route::get('/cards', [CardController::class, 'getCards']);
    Route::get('/cards/{id}', [CardController::class, 'getCard'])->whereNumber('id');

    // ? Backlogs
    Route::get('/backlogs', [BacklogController::class, 'getBacklogs']);
    Route::get('/backlogs/{uuid}/cards', [BacklogController::class, 'getBacklogCards'])->whereUuid('uuid');
    Route::get('/backlog-cards/{id}', [BacklogController::class, 'getBacklogCard'])->whereNumber('id');
});
