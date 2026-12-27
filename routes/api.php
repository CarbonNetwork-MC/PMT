<?php

use App\Http\Controllers\BacklogController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SprintController;
use App\Http\Controllers\TaskController;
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

    // ? Write to cards and tasks
    Route::middleware('abilities:cards:write')->group(function() {
        Route::post('/sprints/{uuid}/cards', [CardController::class, 'createCard'])->whereUuid('uuid');
        Route::patch('/cards/{id}', [CardController::class, 'updateCard'])->whereNumber('id');
        Route::post('/cards/{id}/move', [CardController::class, 'moveCard'])->whereNumber('id');
        Route::post('/cards/{id}/tasks', [CardController::class, 'addTasks'])->whereNumber('id');
        Route::put('/cards/{id}/assignees', [CardController::class, 'setAssignees'])->whereNumber('id');

        Route::patch('/tasks/{id}', [TaskController::class, 'updateTask'])->whereNumber('id');
        Route::put('/tasks/{id}/assignees', [TaskController::class, 'setAssignees'])->whereNumber('id');
    });

    // ? Write to backlogs
    Route::middleware('abilities:backlog:write')->group(function() {
        Route::post('/backlogs/{uuid}/cards', [BacklogController::class, 'createBacklogCard'])->whereUuid('uuid');
        Route::patch('/backlog-cards/{id}', [BacklogController::class, 'updateBacklogCard'])->whereNumber('id');
        Route::post('/backlog-cards/{id}/move', [BacklogController::class, 'moveBacklogCard'])->whereNumber('id');
    });

    // ? Manage sprints
    Route::middleware('abilities:sprints:manage')->group(function() {
        Route::post('/sprints', [SprintController::class, 'createSprint']);
        Route::patch('/sprints/{uuid}', [SprintController::class, 'updateSprint'])->whereUuid('uuid');
        Route::post('/sprints/{uuid}/start', [SprintController::class, 'startSprint'])->whereUuid('uuid');
        Route::post('/sprints/{uuid}/complete', [SprintController::class, 'completeSprint'])->whereUuid('uuid');
        Route::post('/sprints/{uuid}/archive', [SprintController::class, 'archiveSprint'])->whereUuid('uuid');
    });

    // ? Approve and delete, separate abilities so an agent does not approve or delete by default
    Route::patch('/cards/{id}/approval', [CardController::class, 'updateApproval'])->whereNumber('id')->middleware('abilities:cards:approve');
    Route::delete('/cards/{id}', [CardController::class, 'deleteCard'])->whereNumber('id')->middleware('abilities:cards:delete');
    Route::delete('/tasks/{id}', [TaskController::class, 'deleteTask'])->whereNumber('id')->middleware('abilities:cards:delete');
});
