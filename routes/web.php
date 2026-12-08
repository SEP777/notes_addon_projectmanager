<?php

use Addons\Projektmanagement\Http\Controller;
use Illuminate\Support\Facades\Route;

// Läuft schon hinter web, auth, verified und addon:projektmanagement.

Route::prefix('projektmanagement')->name('projektmanagement.')->group(function () {
    Route::get('/', [Controller::class, 'index'])->name('index');
    Route::get('aufgaben', [Controller::class, 'tasks'])->name('tasks');
    Route::get('meilensteine', [Controller::class, 'milestones'])->name('milestones');
    Route::get('aktivitaet', [Controller::class, 'activityPage'])->name('activity');
    Route::get('vorlagen', [Controller::class, 'templates'])->name('templates');
    Route::get('projekte/{project}', [Controller::class, 'show'])->whereNumber('project')->name('show');
    Route::get('notizsuche', [Controller::class, 'search'])->middleware('throttle:120,1,projektmanagement-search')->name('search');

    // Rate-Limit mit eigenem Schlüssel (Drag & Drop schickt viele Anfragen).
    Route::middleware('throttle:120,1,projektmanagement')->group(function () {
        Route::post('projekte', [Controller::class, 'storeProject'])->name('projects.store');
        Route::post('projekte/{project}/aufgaben', [Controller::class, 'storeTask'])->whereNumber('project')->name('tasks.store');
        Route::patch('aufgaben/{task}', [Controller::class, 'updateTask'])->whereNumber('task')->name('tasks.update');
        Route::delete('aufgaben/{task}/projekt', [Controller::class, 'detachTask'])->whereNumber('task')->name('tasks.detach');
        Route::post('aufgaben/{task}/abhaengigkeiten', [Controller::class, 'storeDependency'])->whereNumber('task')->name('dependencies.store');
        Route::delete('abhaengigkeiten/{dependency}', [Controller::class, 'destroyDependency'])->whereNumber('dependency')->name('dependencies.destroy');
        Route::post('projekte/{project}/meilensteine', [Controller::class, 'storeMilestone'])->whereNumber('project')->name('milestones.store');
        Route::patch('meilensteine/{milestone}', [Controller::class, 'updateMilestone'])->whereNumber('milestone')->name('milestones.update');
        Route::delete('meilensteine/{milestone}', [Controller::class, 'destroyMilestone'])->whereNumber('milestone')->name('milestones.destroy');
        Route::post('projekte/{project}/notizen', [Controller::class, 'storeLink'])->whereNumber('project')->name('links.store');
        Route::delete('notizen/{link}', [Controller::class, 'destroyLink'])->whereNumber('link')->name('links.destroy');
        Route::post('vorlagen', [Controller::class, 'storeTemplate'])->name('templates.store');
        Route::delete('vorlagen/{template}', [Controller::class, 'destroyTemplate'])->whereNumber('template')->name('templates.destroy');
    });
});
