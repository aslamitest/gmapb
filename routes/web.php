<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\MapController;

Route::get('/', [GroupController::class, 'home'])->name('home');

Route::get('/groups/create', [GroupController::class, 'showCreate'])->name('groups.create.form');
Route::post('/groups/create', [GroupController::class, 'create'])->name('groups.create');

Route::get('/login', [GroupController::class, 'showLogin'])->name('login.form');
Route::post('/login', [GroupController::class, 'login'])->name('login');

Route::get('/group/{group}', [MapController::class, 'show'])->name('map');
Route::post('/group/{group}/sync', [MapController::class, 'sync'])->name('group.sync');

Route::post('/exit', [GroupController::class, 'exit'])->name('exit');
