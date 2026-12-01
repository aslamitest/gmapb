<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\AudioController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\GroupController as AdminGroupController;
use App\Http\Controllers\Admin\MemberController as AdminMemberController;
use App\Http\Controllers\Admin\PasswordController as AdminPasswordController;

Route::get('/', [GroupController::class, 'home'])->name('home');
Route::get('/download/gmap.apk', [DownloadController::class, 'apk'])->name('apk.download');

Route::get('/groups/create', [GroupController::class, 'showCreate'])->name('groups.create.form');
Route::post('/groups/create', [GroupController::class, 'create'])->name('groups.create');

Route::get('/login', [GroupController::class, 'showLogin'])->name('login.form');
Route::post('/login', [GroupController::class, 'login'])->name('login');

Route::get('/group/{group}', [MapController::class, 'show'])->name('map');
Route::post('/group/{group}/sync', [MapController::class, 'sync'])->name('group.sync');
Route::post('/group/{group}/audio', [AudioController::class, 'upload'])->name('group.audio.upload');
Route::get('/group/{group}/audio', [AudioController::class, 'index'])->name('group.audio.index');
Route::get('/group/{group}/audio/all', [AudioController::class, 'all'])->name('group.audio.all');
Route::get('/group/{group}/audio/{audio}', [AudioController::class, 'serve'])->name('group.audio.serve');
Route::delete('/group/{group}/audio/{audio}', [AudioController::class, 'destroy'])->name('group.audio.destroy');

Route::post('/group/{group}/route', [RouteController::class, 'store'])->name('group.route.store');
Route::get('/group/{group}/route/geometry', [RouteController::class, 'geometry'])->name('group.route.geometry');
Route::get('/group/{group}/route/streets', [RouteController::class, 'streets'])->name('group.route.streets');
Route::delete('/group/{group}/route', [RouteController::class, 'clear'])->name('group.route.clear');

Route::post('/exit', [GroupController::class, 'exit'])->name('exit');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');

    Route::middleware('admin')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        Route::get('/', [AdminGroupController::class, 'index'])->name('groups');
        Route::put('/groups/{group}', [AdminGroupController::class, 'update'])->name('groups.update');
        Route::delete('/groups/{group}', [AdminGroupController::class, 'destroy'])->name('groups.destroy');
        Route::get('/groups/{group}/audios', [AdminGroupController::class, 'audios'])->name('groups.audios');
        Route::delete('/groups/{group}/audios', [AdminGroupController::class, 'destroyAllAudios'])->name('groups.audios.destroy-all');
        Route::delete('/groups/{group}/audios/{audio}', [AdminGroupController::class, 'destroyAudio'])->name('groups.audios.destroy');

        Route::get('/members', [AdminMemberController::class, 'index'])->name('members');
        Route::put('/members/{member}', [AdminMemberController::class, 'update'])->name('members.update');
        Route::delete('/members/{member}', [AdminMemberController::class, 'destroy'])->name('members.destroy');

        Route::get('/password', [AdminPasswordController::class, 'show'])->name('password');
        Route::put('/password', [AdminPasswordController::class, 'update'])->name('password.update');
    });
});
